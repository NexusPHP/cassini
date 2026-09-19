<?php

declare(strict_types=1);

/**
 * This file is part of Cassini.
 *
 * (c) 2026 John Paul E. Balandan, CPA <paulbalandan@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Nexus\Cassini\Tests\Assertion;

use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\AttributeStatement;
use Nexus\Cassini\Assertion\AudienceRestriction;
use Nexus\Cassini\Assertion\AuthnContext;
use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Assertion\AuthnStatement;
use Nexus\Cassini\Assertion\AuthzDecisionStatement;
use Nexus\Cassini\Assertion\Conditions;
use Nexus\Cassini\Assertion\Decision;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Assertion::class)]
final class AssertionTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_assertion-1" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
          <saml:Issuer>https://idp.example.com</saml:Issuer>
          <saml:Subject>
            <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:transient">_opaque</saml:NameID>
          </saml:Subject>
          <saml:Conditions>
            <saml:AudienceRestriction>
              <saml:Audience>https://sp.example.com</saml:Audience>
            </saml:AudienceRestriction>
          </saml:Conditions>
          <saml:AuthnStatement AuthnInstant="2026-09-15T11:59:30Z">
            <saml:AuthnContext>
              <saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef>
            </saml:AuthnContext>
          </saml:AuthnStatement>
          <saml:AttributeStatement>
            <saml:Attribute Name="mail">
              <saml:AttributeValue>scott@example.org</saml:AttributeValue>
            </saml:Attribute>
          </saml:AttributeStatement>
        </saml:Assertion>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::FULL);
        $assertion = Assertion::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($assertion->toXml(new \DOMDocument())));
        self::assertSame('_assertion-1', $assertion->id);
        self::assertSame('2026-09-15T12:00:00+00:00', $assertion->issueInstant->format(\DATE_ATOM));
        self::assertSame('https://idp.example.com', $assertion->issuer->value);
        self::assertCount(1, $assertion->authnStatements);
        self::assertCount(1, $assertion->attributeStatements);
    }

    public function testToXml(): void
    {
        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::FULL),
            $samples->serialize($this->fullAssertion()->toXml(new \DOMDocument())),
        );
    }

    public function testMinimalAssertionRoundTrips(): void
    {
        $samples = new Samples();
        $assertion = new Assertion('_a', new \DateTimeImmutable('2026-09-15T12:00:00Z'), new NameId('https://idp.example.com'));
        $xml = $samples->serialize($assertion->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
              <saml:Issuer>https://idp.example.com</saml:Issuer>
            </saml:Assertion>
            XML), $xml);

        $read = Assertion::fromXml($samples->element($xml));

        self::assertSame($xml, $samples->serialize($read->toXml(new \DOMDocument())));
        self::assertNull($read->subject);
        self::assertNull($read->conditions);
        self::assertSame([], $read->authnStatements);
        self::assertSame([], $read->attributeStatements);
    }

    public function testAdviceAndTheOtherStatementKindsRoundTrip(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
              <saml:Issuer>https://idp.example.com</saml:Issuer>
              <saml:Advice>
                <saml:AssertionIDRef>_earlier-1</saml:AssertionIDRef>
              </saml:Advice>
              <saml:Statement
                xmlns:ext="urn:example:ext"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                xsi:type="ext:RiskStatement">low</saml:Statement>
              <saml:AuthzDecisionStatement Resource="urn:r" Decision="Indeterminate">
                <saml:Action Namespace="urn:example:actions">export</saml:Action>
              </saml:AuthzDecisionStatement>
              <saml:AuthzDecisionStatement Resource="urn:s" Decision="Deny">
                <saml:Action Namespace="urn:example:actions">delete</saml:Action>
              </saml:AuthzDecisionStatement>
            </saml:Assertion>
            XML);
        $assertion = Assertion::fromXml($samples->element($xml));

        self::assertSame($xml, $samples->serialize($assertion->toXml(new \DOMDocument())));
        self::assertSame(['_earlier-1'], $assertion->advice?->assertionIdRefs);
        self::assertCount(1, $assertion->otherStatements);
        self::assertSame('low', $assertion->otherStatements[0]->text());
        self::assertSame(
            [Decision::Indeterminate, Decision::Deny],
            array_map(
                static fn(AuthzDecisionStatement $statement): Decision => $statement->decision,
                $assertion->authzDecisionStatements,
            ),
        );

        $minimal = Assertion::fromXml($samples->element(
            '<saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer></saml:Assertion>',
        ));

        self::assertNull($minimal->advice);
        self::assertSame([], $minimal->authzDecisionStatements);
        self::assertSame([], $minimal->otherStatements);
    }

    public function testReadsTheSharedSampleResponse(): void
    {
        $samples = new Samples();
        $assertion = Assertion::fromXml(new Element($samples->assertionElement($samples->response())));

        self::assertSame(Samples::ASSERTION_ID, $assertion->id);
        self::assertSame(NameIdFormat::EmailAddress, $assertion->subject?->nameId?->format);
        self::assertSame(['scott@example.org'], $assertion->attributeStatements[0]->attributes[0]->values);
    }

    #[DataProvider('provideFromXmlRejectsCases')]
    public function testFromXmlRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Assertion::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromXmlRejectsCases(): iterable
    {
        yield 'wrong element' => [
            '<samlp:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer></samlp:Assertion>',
            'Expected a <saml:Assertion> element, got <samlp:Assertion>.',
        ];

        yield 'missing version' => [
            '<saml:Assertion ID="_a" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer></saml:Assertion>',
            'Element <saml:Assertion> is missing the required "Version" attribute.',
        ];

        yield 'other version' => [
            '<saml:Assertion ID="_a" Version="1.1" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer></saml:Assertion>',
            'Element <saml:Assertion> declares an unsupported SAML version.',
        ];

        yield 'missing identifier' => [
            '<saml:Assertion Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer></saml:Assertion>',
            'Element <saml:Assertion> lacks a valid "ID" identifier attribute.',
        ];

        yield 'identifier that is not an NCName' => [
            '<saml:Assertion ID="1 2" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer></saml:Assertion>',
            'Element <saml:Assertion> lacks a valid "ID" identifier attribute.',
        ];

        yield 'blank issuer' => [
            '<saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer> </saml:Issuer></saml:Assertion>',
            'Element <saml:Issuer> must not be empty.',
        ];

        yield 'repeated issuer' => [
            '<saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer><saml:Issuer>j</saml:Issuer></saml:Assertion>',
            'Element <saml:Assertion> has more than one <saml:Issuer> child.',
        ];

        yield 'repeated subject' => [
            '<saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>i</saml:Issuer><saml:Subject/><saml:Subject/></saml:Assertion>',
            'Element <saml:Assertion> has more than one <saml:Subject> child.',
        ];

        yield 'repeated advice' => [
            <<<'XML'
                <saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <saml:Issuer>i</saml:Issuer>
                  <saml:Advice/>
                  <saml:Advice/>
                </saml:Assertion>
                XML,
            'Element <saml:Assertion> has more than one <saml:Advice> child.',
        ];

        yield 'repeated conditions' => [
            <<<'XML'
                <saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <saml:Issuer>i</saml:Issuer>
                  <saml:Conditions NotOnOrAfter="2099-01-01T00:00:00Z"/>
                  <saml:Conditions NotOnOrAfter="2000-01-01T00:00:00Z"/>
                </saml:Assertion>
                XML,
            'Element <saml:Assertion> has more than one <saml:Conditions> child.',
        ];

        yield 'missing issue instant' => [
            '<saml:Assertion ID="_a" Version="2.0"><saml:Issuer>i</saml:Issuer></saml:Assertion>',
            'Element <saml:Assertion> is missing the required "IssueInstant" attribute.',
        ];

        yield 'missing issuer' => [
            '<saml:Assertion ID="_a" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <saml:Assertion> is missing the required <saml:Issuer> child.',
        ];
    }

    private function fullAssertion(): Assertion
    {
        return new Assertion(
            '_assertion-1',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new NameId('https://idp.example.com'),
            new Subject(new NameId('_opaque', NameIdFormat::Transient)),
            new Conditions(audienceRestrictions: [new AudienceRestriction(['https://sp.example.com'])]),
            authnStatements: [
                new AuthnStatement(
                    new \DateTimeImmutable('2026-09-15T11:59:30Z'),
                    new AuthnContext(AuthnContextClass::Password),
                ),
            ],
            attributeStatements: [new AttributeStatement([new Attribute('mail', ['scott@example.org'])])],
        );
    }
}

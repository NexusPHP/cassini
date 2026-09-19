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

use Nexus\Cassini\Assertion\Action;
use Nexus\Cassini\Assertion\ActionNamespace;
use Nexus\Cassini\Assertion\AuthzDecisionStatement;
use Nexus\Cassini\Assertion\Decision;
use Nexus\Cassini\Assertion\Evidence;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AuthzDecisionStatement::class)]
#[CoversClass(Action::class)]
#[CoversClass(Evidence::class)]
final class AuthzDecisionStatementTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:AuthzDecisionStatement xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          Resource="https://sp.example.com/reports"
          Decision="Permit">
          <saml:Action Namespace="urn:oasis:names:tc:SAML:1.0:action:ghpp">GET</saml:Action>
          <saml:Action Namespace="urn:example:actions">export</saml:Action>
          <saml:Evidence>
            <saml:AssertionIDRef>_earlier-1</saml:AssertionIDRef>
            <saml:AssertionIDRef>_earlier-2</saml:AssertionIDRef>
            <saml:AssertionURIRef>https://idp.example.com/assertions/3</saml:AssertionURIRef>
            <saml:Assertion ID="_evidence-1" Version="2.0" IssueInstant="2026-09-15T11:00:00Z">
              <saml:Issuer>https://idp.example.com</saml:Issuer>
            </saml:Assertion>
            <saml:EncryptedAssertion>
              <xenc:EncryptedData xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"/>
            </saml:EncryptedAssertion>
          </saml:Evidence>
        </saml:AuthzDecisionStatement>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $statement = AuthzDecisionStatement::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertSame('https://sp.example.com/reports', $statement->resource);
        self::assertSame(Decision::Permit, $statement->decision);
        self::assertCount(2, $statement->actions);
        self::assertSame('GET', $statement->actions[0]->value);
        self::assertSame(ActionNamespace::GetHeadPutPost, $statement->actions[0]->namespace);
        self::assertSame('export', $statement->actions[1]->value);
        self::assertSame('urn:example:actions', $statement->actions[1]->namespace);
        self::assertSame(['_earlier-1', '_earlier-2'], $statement->evidence?->assertionIdRefs);
        self::assertSame(['https://idp.example.com/assertions/3'], $statement->evidence->assertionUriRefs);
        self::assertCount(1, $statement->evidence->assertions);
        self::assertSame('_evidence-1', $statement->evidence->assertions[0]->attribute('ID'));
        self::assertCount(1, $statement->evidence->encryptedAssertions);
        self::assertSame('EncryptedAssertion', $statement->evidence->encryptedAssertions[0]->node->localName);
    }

    public function testToXml(): void
    {
        $samples = new Samples();
        $statement = new AuthzDecisionStatement(
            'https://sp.example.com/reports',
            Decision::Permit,
            [new Action('GET', ActionNamespace::GetHeadPutPost), new Action('export', 'urn:example:actions')],
            new Evidence(
                ['_earlier-1', '_earlier-2'],
                ['https://idp.example.com/assertions/3'],
                [
                    $samples->element($samples->compact(<<<'XML'
                        <saml:Assertion ID="_evidence-1" Version="2.0" IssueInstant="2026-09-15T11:00:00Z">
                          <saml:Issuer>https://idp.example.com</saml:Issuer>
                        </saml:Assertion>
                        XML)),
                ],
                [
                    $samples->element(
                        '<saml:EncryptedAssertion><xenc:EncryptedData xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"/></saml:EncryptedAssertion>',
                    ),
                ],
            ),
        );

        self::assertSame($samples->compact(self::FULL), $samples->serialize($statement->toXml(new \DOMDocument())));
    }

    public function testMinimalStatementRoundTrips(): void
    {
        $samples = new Samples();
        $statement = new AuthzDecisionStatement('', Decision::Deny, [new Action('Read', ActionNamespace::UnixFilePermissions)]);
        $xml = $samples->serialize($statement->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <saml:AuthzDecisionStatement xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Resource="" Decision="Deny">
              <saml:Action Namespace="urn:oasis:names:tc:SAML:1.0:action:unix">Read</saml:Action>
            </saml:AuthzDecisionStatement>
            XML), $xml);

        $read = AuthzDecisionStatement::fromXml($samples->element($xml));

        self::assertSame('', $read->resource);
        self::assertSame(Decision::Deny, $read->decision);
        self::assertNull($read->evidence);
    }

    public function testEvidenceWithOneReferenceRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new Evidence(assertionUriRefs: ['urn:a']))->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <saml:Evidence xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:AssertionURIRef>urn:a</saml:AssertionURIRef>
            </saml:Evidence>
            XML), $xml);

        $evidence = Evidence::fromXml($samples->element($xml));

        self::assertSame([], $evidence->assertionIdRefs);
        self::assertSame(['urn:a'], $evidence->assertionUriRefs);
        self::assertSame([], $evidence->assertions);
        self::assertSame([], $evidence->encryptedAssertions);
    }

    public function testEvidenceCarriesAnAssertionThatCannotBeRead(): void
    {
        $evidence = Evidence::fromXml((new Samples())->element('<saml:Evidence><saml:Assertion/></saml:Evidence>'));

        self::assertCount(1, $evidence->assertions);
    }

    #[DataProvider('provideFromXmlRejectsCases')]
    public function testFromXmlRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        AuthzDecisionStatement::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromXmlRejectsCases(): iterable
    {
        $action = '<saml:Action Namespace="urn:example:actions">export</saml:Action>';

        yield 'missing resource' => [
            \sprintf('<saml:AuthzDecisionStatement Decision="Permit">%s</saml:AuthzDecisionStatement>', $action),
            'Element <saml:AuthzDecisionStatement> is missing the required "Resource" attribute.',
        ];

        yield 'missing decision' => [
            \sprintf('<saml:AuthzDecisionStatement Resource="urn:r">%s</saml:AuthzDecisionStatement>', $action),
            'Element <saml:AuthzDecisionStatement> is missing the required "Decision" attribute.',
        ];

        yield 'unknown decision' => [
            \sprintf('<saml:AuthzDecisionStatement Resource="urn:r" Decision="Maybe">%s</saml:AuthzDecisionStatement>', $action),
            'Decision "Maybe" is not defined by SAML 2.0.',
        ];

        yield 'no action' => [
            '<saml:AuthzDecisionStatement Resource="urn:r" Decision="Permit"/>',
            'Element <saml:AuthzDecisionStatement> must hold at least one <saml:Action>.',
        ];

        yield 'action without a namespace' => [
            '<saml:AuthzDecisionStatement Resource="urn:r" Decision="Permit"><saml:Action>export</saml:Action></saml:AuthzDecisionStatement>',
            'Element <saml:Action> is missing the required "Namespace" attribute.',
        ];

        yield 'blank action' => [
            '<saml:AuthzDecisionStatement Resource="urn:r" Decision="Permit"><saml:Action Namespace="urn:example:actions"/></saml:AuthzDecisionStatement>',
            'Element <saml:Action> must not be empty.',
        ];

        yield 'repeated evidence' => [
            \sprintf(
                '<saml:AuthzDecisionStatement Resource="urn:r" Decision="Permit">%s<saml:Evidence/><saml:Evidence/></saml:AuthzDecisionStatement>',
                $action,
            ),
            'Element <saml:AuthzDecisionStatement> has more than one <saml:Evidence> child.',
        ];

        yield 'blank evidence reference' => [
            \sprintf(
                '<saml:AuthzDecisionStatement Resource="urn:r" Decision="Permit">%s<saml:Evidence><saml:AssertionIDRef/></saml:Evidence></saml:AuthzDecisionStatement>',
                $action,
            ),
            'Element <saml:AssertionIDRef> must not be empty.',
        ];

        yield 'empty evidence' => [
            \sprintf(
                '<saml:AuthzDecisionStatement Resource="urn:r" Decision="Permit">%s<saml:Evidence/></saml:AuthzDecisionStatement>',
                $action,
            ),
            'Element <saml:Evidence> must hold at least one reference or assertion.',
        ];
    }
}

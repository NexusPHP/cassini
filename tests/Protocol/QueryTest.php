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

namespace Nexus\Cassini\Tests\Protocol;

use Nexus\Cassini\Assertion\Action;
use Nexus\Cassini\Assertion\ActionNamespace;
use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Assertion\Evidence;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AbstractMessage;
use Nexus\Cassini\Protocol\AbstractSubjectQuery;
use Nexus\Cassini\Protocol\AssertionIdRequest;
use Nexus\Cassini\Protocol\AttributeQuery;
use Nexus\Cassini\Protocol\AuthnQuery;
use Nexus\Cassini\Protocol\AuthzDecisionQuery;
use Nexus\Cassini\Protocol\RequestedAuthnContext;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AssertionIdRequest::class)]
#[CoversClass(AuthnQuery::class)]
#[CoversClass(AttributeQuery::class)]
#[CoversClass(AuthzDecisionQuery::class)]
#[CoversClass(AbstractSubjectQuery::class)]
final class QueryTest extends TestCase
{
    private const string HEADER = 'ID="_q" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"';
    private const string MESSAGE = <<<'XML'
        <samlp:%1$s
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_q"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z"%2$s>
          <saml:Issuer>https://sp.example.com</saml:Issuer>
          %3$s
        </samlp:%1$s>
        XML;
    private const string SUBJECT = '<saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>';

    public function testAssertionIdRequestRoundTrips(): void
    {
        $samples = new Samples();
        $full = $this->message(
            'AssertionIDRequest',
            '',
            '<saml:AssertionIDRef>_a1</saml:AssertionIDRef><saml:AssertionIDRef>_a2</saml:AssertionIDRef>',
        );
        $request = AssertionIdRequest::fromXml($samples->element($full));

        self::assertSame(['_a1', '_a2'], $request->assertionIdRefs);
        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new AssertionIdRequest(
            '_q',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            ['_a1', '_a2'],
            new NameId('https://sp.example.com'),
        ))->toXml(new \DOMDocument())));
    }

    public function testAuthnQueryRoundTrips(): void
    {
        $samples = new Samples();
        $full = $this->message('AuthnQuery', ' SessionIndex="_s1"', <<<'XML'
            <saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>
            <samlp:RequestedAuthnContext>
              <saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:Password</saml:AuthnContextClassRef>
            </samlp:RequestedAuthnContext>
            XML);
        $query = AuthnQuery::fromXml($samples->element($full));

        self::assertSame('scott', $query->subject->nameId?->value);
        self::assertSame('_s1', $query->sessionIndex);
        self::assertSame([AuthnContextClass::Password], $query->requestedAuthnContext?->classRefs);
        self::assertSame($full, $samples->serialize($query->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new AuthnQuery(
            '_q',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new Subject(new NameId('scott')),
            new NameId('https://sp.example.com'),
            sessionIndex: '_s1',
            requestedAuthnContext: new RequestedAuthnContext([AuthnContextClass::Password]),
        ))->toXml(new \DOMDocument())));
    }

    public function testMinimalAuthnQueryRoundTrips(): void
    {
        $samples = new Samples();
        $full = $this->message('AuthnQuery', '', self::SUBJECT);
        $query = AuthnQuery::fromXml($samples->element($full));

        self::assertNull($query->sessionIndex);
        self::assertNull($query->requestedAuthnContext);
        self::assertSame($full, $samples->serialize($query->toXml(new \DOMDocument())));
    }

    public function testAttributeQueryRoundTrips(): void
    {
        $samples = new Samples();
        $full = $this->message('AttributeQuery', '', <<<'XML'
            <saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>
            <saml:Attribute Name="mail"/>
            <saml:Attribute Name="givenName"/>
            XML);
        $query = AttributeQuery::fromXml($samples->element($full));

        self::assertSame(
            ['mail', 'givenName'],
            array_map(static fn(Attribute $attribute): string => $attribute->name, $query->attributes),
        );
        self::assertSame($full, $samples->serialize($query->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new AttributeQuery(
            '_q',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new Subject(new NameId('scott')),
            new NameId('https://sp.example.com'),
            attributes: [new Attribute('mail'), new Attribute('givenName')],
        ))->toXml(new \DOMDocument())));
        self::assertSame([], AttributeQuery::fromXml(
            $samples->element($this->message('AttributeQuery', '', self::SUBJECT)),
        )->attributes);
    }

    public function testAuthzDecisionQueryRoundTrips(): void
    {
        $samples = new Samples();
        $full = $this->message('AuthzDecisionQuery', ' Resource="https://sp.example.com/reports"', <<<'XML'
            <saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>
            <saml:Action Namespace="urn:oasis:names:tc:SAML:1.0:action:ghpp">GET</saml:Action>
            <saml:Action Namespace="urn:example:actions">export</saml:Action>
            <saml:Evidence>
              <saml:AssertionIDRef>_earlier</saml:AssertionIDRef>
            </saml:Evidence>
            XML);
        $query = AuthzDecisionQuery::fromXml($samples->element($full));

        self::assertSame('https://sp.example.com/reports', $query->resource);
        self::assertSame('export', $query->actions[1]->value);
        self::assertSame(['_earlier'], $query->evidence?->assertionIdRefs);
        self::assertSame($full, $samples->serialize($query->toXml(new \DOMDocument())));
        self::assertSame($full, $samples->serialize((new AuthzDecisionQuery(
            '_q',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new Subject(new NameId('scott')),
            'https://sp.example.com/reports',
            [new Action('GET', ActionNamespace::GetHeadPutPost), new Action('export', 'urn:example:actions')],
            new NameId('https://sp.example.com'),
            evidence: new Evidence(['_earlier']),
        ))->toXml(new \DOMDocument())));
        self::assertNull(AuthzDecisionQuery::fromXml($samples->element($this->message(
            'AuthzDecisionQuery',
            ' Resource=""',
            <<<'XML'
                <saml:Subject><saml:NameID>scott</saml:NameID></saml:Subject>
                <saml:Action Namespace="urn:example:actions">export</saml:Action>
                XML,
        )))->evidence);
    }

    /**
     * @param \Closure(Element): AbstractMessage $read
     */
    #[DataProvider('provideRejectsCases')]
    public function testRejects(\Closure $read, string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        $read((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{\Closure(Element): AbstractMessage, string, string}>
     */
    public static function provideRejectsCases(): iterable
    {
        $readers = [
            'AssertionIDRequest' => AssertionIdRequest::fromXml(...),
            'AuthnQuery' => AuthnQuery::fromXml(...),
            'AttributeQuery' => AttributeQuery::fromXml(...),
            'AuthzDecisionQuery' => AuthzDecisionQuery::fromXml(...),
        ];

        foreach ($readers as $name => $read) {
            yield \sprintf('%s: another message', $name) => [
                $read,
                \sprintf('<samlp:LogoutRequest %s/>', self::HEADER),
                \sprintf('Expected a <samlp:%s> element, got <samlp:LogoutRequest>.', $name),
            ];

            if ('AssertionIDRequest' === $name) {
                continue;
            }

            yield \sprintf('%s: no subject', $name) => [
                $read,
                \sprintf('<samlp:%s %s Resource="urn:r"/>', $name, self::HEADER),
                \sprintf('Element <samlp:%s> is missing the required <saml:Subject> child.', $name),
            ];

            yield \sprintf('%s: repeated subject', $name) => [
                $read,
                \sprintf('<samlp:%s %s Resource="urn:r"><saml:Subject/><saml:Subject/></samlp:%1$s>', $name, self::HEADER),
                \sprintf('Element <samlp:%s> has more than one <saml:Subject> child.', $name),
            ];
        }

        yield 'assertion request without a reference' => [
            AssertionIdRequest::fromXml(...),
            \sprintf('<samlp:AssertionIDRequest %s/>', self::HEADER),
            'Element <samlp:AssertionIDRequest> must hold at least one <saml:AssertionIDRef>.',
        ];

        yield 'assertion request with a blank reference' => [
            AssertionIdRequest::fromXml(...),
            \sprintf('<samlp:AssertionIDRequest %s><saml:AssertionIDRef/></samlp:AssertionIDRequest>', self::HEADER),
            'Element <saml:AssertionIDRef> must not be empty.',
        ];

        yield 'authentication query with a repeated context' => [
            AuthnQuery::fromXml(...),
            \sprintf(
                '<samlp:AuthnQuery %s>%s%3$s%3$s</samlp:AuthnQuery>',
                self::HEADER,
                self::SUBJECT,
                '<samlp:RequestedAuthnContext><saml:AuthnContextClassRef>urn:a</saml:AuthnContextClassRef></samlp:RequestedAuthnContext>',
            ),
            'Element <samlp:AuthnQuery> has more than one <samlp:RequestedAuthnContext> child.',
        ];

        yield 'decision query without a resource' => [
            AuthzDecisionQuery::fromXml(...),
            \sprintf(
                '<samlp:AuthzDecisionQuery %s>%s<saml:Action Namespace="urn:a">x</saml:Action></samlp:AuthzDecisionQuery>',
                self::HEADER,
                self::SUBJECT,
            ),
            'Element <samlp:AuthzDecisionQuery> is missing the required "Resource" attribute.',
        ];

        yield 'decision query without an action' => [
            AuthzDecisionQuery::fromXml(...),
            \sprintf('<samlp:AuthzDecisionQuery %s Resource="urn:r">%s</samlp:AuthzDecisionQuery>', self::HEADER, self::SUBJECT),
            'Element <samlp:AuthzDecisionQuery> must hold at least one <saml:Action>.',
        ];

        yield 'decision query with repeated evidence' => [
            AuthzDecisionQuery::fromXml(...),
            \sprintf(
                '<samlp:AuthzDecisionQuery %s Resource="urn:r">%s<saml:Action Namespace="urn:a">x</saml:Action><saml:Evidence/><saml:Evidence/></samlp:AuthzDecisionQuery>',
                self::HEADER,
                self::SUBJECT,
            ),
            'Element <samlp:AuthzDecisionQuery> has more than one <saml:Evidence> child.',
        ];
    }

    private function message(string $name, string $attributes, string $children): string
    {
        return (new Samples())->compact(\sprintf(self::MESSAGE, $name, $attributes, $children));
    }
}

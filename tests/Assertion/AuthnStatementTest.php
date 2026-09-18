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

use Nexus\Cassini\Assertion\AuthnContext;
use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Assertion\AuthnStatement;
use Nexus\Cassini\Assertion\SubjectLocality;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AuthnStatement::class)]
#[CoversClass(AuthnContext::class)]
#[CoversClass(SubjectLocality::class)]
final class AuthnStatementTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:AuthnStatement xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          AuthnInstant="2026-09-15T12:00:00Z"
          SessionIndex="_session-1"
          SessionNotOnOrAfter="2026-09-15T20:00:00Z">
          <saml:SubjectLocality Address="192.0.2.1" DNSName="client.example.com"/>
          <saml:AuthnContext>
            <saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml:AuthnContextClassRef>
            <saml:AuthnContextDeclRef>urn:example:declaration</saml:AuthnContextDeclRef>
            <saml:AuthenticatingAuthority>https://upstream.example.com</saml:AuthenticatingAuthority>
            <saml:AuthenticatingAuthority>https://origin.example.com</saml:AuthenticatingAuthority>
          </saml:AuthnContext>
        </saml:AuthnStatement>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $statement = AuthnStatement::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertSame('2026-09-15T12:00:00+00:00', $statement->authnInstant->format(\DATE_ATOM));
        self::assertSame('_session-1', $statement->sessionIndex);
        self::assertSame('2026-09-15T20:00:00+00:00', $statement->sessionNotOnOrAfter?->format(\DATE_ATOM));
        self::assertSame('192.0.2.1', $statement->subjectLocality?->address);
        self::assertSame('client.example.com', $statement->subjectLocality->dnsName);
        self::assertSame(AuthnContextClass::PasswordProtectedTransport, $statement->context->classRef);
        self::assertSame('urn:example:declaration', $statement->context->declRef);
        self::assertSame(
            ['https://upstream.example.com', 'https://origin.example.com'],
            $statement->context->authenticatingAuthorities,
        );
    }

    public function testToXml(): void
    {
        $statement = new AuthnStatement(
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new AuthnContext(
                AuthnContextClass::PasswordProtectedTransport,
                'urn:example:declaration',
                ['https://upstream.example.com', 'https://origin.example.com'],
            ),
            '_session-1',
            new \DateTimeImmutable('2026-09-15T20:00:00Z'),
            new SubjectLocality('192.0.2.1', 'client.example.com'),
        );

        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::FULL),
            $samples->serialize($statement->toXml(new \DOMDocument())),
        );
    }

    public function testMinimalStatementRoundTrips(): void
    {
        $samples = new Samples();
        $statement = new AuthnStatement(
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new AuthnContext('urn:example:custom-class'),
        );
        $xml = $samples->serialize($statement->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <saml:AuthnStatement xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" AuthnInstant="2026-09-15T12:00:00Z">
              <saml:AuthnContext>
                <saml:AuthnContextClassRef>urn:example:custom-class</saml:AuthnContextClassRef>
              </saml:AuthnContext>
            </saml:AuthnStatement>
            XML), $xml);

        $read = AuthnStatement::fromXml($samples->element($xml));

        self::assertSame($xml, $samples->serialize($read->toXml(new \DOMDocument())));
        self::assertSame('urn:example:custom-class', $read->context->classRef);
        self::assertNull($read->sessionIndex);
        self::assertNull($read->sessionNotOnOrAfter);
        self::assertNull($read->subjectLocality);
    }

    public function testEmptyLocalityRoundTrips(): void
    {
        $samples = new Samples();
        $locality = $samples->serialize((new SubjectLocality())->toXml(new \DOMDocument()));

        self::assertSame('<saml:SubjectLocality xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"/>', $locality);

        $read = SubjectLocality::fromXml($samples->element($locality));

        self::assertNull($read->address);
        self::assertNull($read->dnsName);
    }

    public function testContextWithOnlyADeclarationReference(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <saml:AuthnContext xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:AuthnContextDeclRef>urn:example:declaration</saml:AuthnContextDeclRef>
            </saml:AuthnContext>
            XML);
        $context = AuthnContext::fromXml($samples->element($xml));

        self::assertNull($context->classRef);
        self::assertSame('urn:example:declaration', $context->declRef);
        self::assertSame([], $context->authenticatingAuthorities);
        self::assertSame($xml, $samples->serialize($context->toXml(new \DOMDocument())));
    }

    public function testContextWithAnInlineDeclaration(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <saml:AuthnContext xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:AuthnContextClassRef>urn:example:class</saml:AuthnContextClassRef>
              <saml:AuthnContextDecl xmlns:ac="urn:example:ac">
                <ac:Password xmlns:ac="urn:example:ac" Length="12"/>
              </saml:AuthnContextDecl>
              <saml:AuthenticatingAuthority>https://upstream.example.com</saml:AuthenticatingAuthority>
            </saml:AuthnContext>
            XML);
        $context = AuthnContext::fromXml($samples->element($xml));

        self::assertSame('urn:example:class', $context->classRef);
        self::assertNull($context->declRef);
        self::assertSame('AuthnContextDecl', $context->declaration?->node->localName);
        self::assertSame($xml, $samples->serialize($context->toXml(new \DOMDocument())));
    }

    public function testContextWithOnlyAnInlineDeclaration(): void
    {
        $samples = new Samples();
        $context = AuthnContext::fromXml($samples->element('<saml:AuthnContext><saml:AuthnContextDecl/></saml:AuthnContext>'));

        self::assertNull($context->classRef);
        self::assertNotNull($context->declaration);
    }

    #[DataProvider('provideContextRejectsCases')]
    public function testContextRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        AuthnContext::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideContextRejectsCases(): iterable
    {
        yield 'no reference' => [
            '<saml:AuthnContext><saml:AuthenticatingAuthority>https://upstream.example.com</saml:AuthenticatingAuthority></saml:AuthnContext>',
            'Element <saml:AuthnContext> must hold a class reference, a declaration or a declaration reference.',
        ];

        yield 'declaration beside a declaration reference' => [
            '<saml:AuthnContext><saml:AuthnContextDecl/><saml:AuthnContextDeclRef>urn:a</saml:AuthnContextDeclRef></saml:AuthnContext>',
            'Child <saml:AuthnContextDeclRef> of <saml:AuthnContext> must not accompany a <saml:AuthnContextDecl>.',
        ];

        yield 'repeated declaration' => [
            '<saml:AuthnContext><saml:AuthnContextDecl/><saml:AuthnContextDecl/></saml:AuthnContext>',
            'Element <saml:AuthnContext> has more than one <saml:AuthnContextDecl> child.',
        ];

        yield 'repeated class reference' => [
            '<saml:AuthnContext><saml:AuthnContextClassRef>urn:a</saml:AuthnContextClassRef><saml:AuthnContextClassRef>urn:b</saml:AuthnContextClassRef></saml:AuthnContext>',
            'Element <saml:AuthnContext> has more than one <saml:AuthnContextClassRef> child.',
        ];

        yield 'repeated declaration reference' => [
            '<saml:AuthnContext><saml:AuthnContextDeclRef>urn:a</saml:AuthnContextDeclRef><saml:AuthnContextDeclRef>urn:b</saml:AuthnContextDeclRef></saml:AuthnContext>',
            'Element <saml:AuthnContext> has more than one <saml:AuthnContextDeclRef> child.',
        ];

        yield 'blank class reference' => [
            '<saml:AuthnContext><saml:AuthnContextClassRef> </saml:AuthnContextClassRef></saml:AuthnContext>',
            'Element <saml:AuthnContextClassRef> must not be empty.',
        ];

        yield 'blank declaration reference' => [
            '<saml:AuthnContext><saml:AuthnContextDeclRef/></saml:AuthnContext>',
            'Element <saml:AuthnContextDeclRef> must not be empty.',
        ];
    }

    public function testRejectsARepeatedSubjectLocality(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:AuthnStatement> has more than one <saml:SubjectLocality> child.');

        AuthnStatement::fromXml((new Samples())->element(<<<'XML'
            <saml:AuthnStatement AuthnInstant="2026-09-15T12:00:00Z">
              <saml:SubjectLocality/>
              <saml:SubjectLocality/>
              <saml:AuthnContext>
                <saml:AuthnContextClassRef>urn:a</saml:AuthnContextClassRef>
              </saml:AuthnContext>
            </saml:AuthnStatement>
            XML));
    }

    public function testRequiresAuthnInstant(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:AuthnStatement> is missing the required "AuthnInstant" attribute.');

        AuthnStatement::fromXml((new Samples())->element('<saml:AuthnStatement><saml:AuthnContext/></saml:AuthnStatement>'));
    }

    public function testRequiresAuthnContext(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:AuthnStatement> is missing the required <saml:AuthnContext> child.');

        AuthnStatement::fromXml((new Samples())->element('<saml:AuthnStatement AuthnInstant="2026-09-15T12:00:00Z"/>'));
    }
}

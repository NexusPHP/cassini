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

use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Assertion\Conditions;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Protocol\AbstractMessage;
use Nexus\Cassini\Protocol\AuthnContextComparison;
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Protocol\Consent;
use Nexus\Cassini\Protocol\IdpEntry;
use Nexus\Cassini\Protocol\IdpList;
use Nexus\Cassini\Protocol\NameIdPolicy;
use Nexus\Cassini\Protocol\RequestedAuthnContext;
use Nexus\Cassini\Protocol\Scoping;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AuthnRequest::class)]
#[CoversClass(AbstractMessage::class)]
#[CoversClass(NameIdPolicy::class)]
#[CoversClass(RequestedAuthnContext::class)]
#[CoversClass(Scoping::class)]
#[CoversClass(IdpList::class)]
#[CoversClass(IdpEntry::class)]
final class AuthnRequestTest extends TestCase
{
    private const string FULL = <<<'XML'
        <samlp:AuthnRequest
          xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
          xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          ID="_request-1"
          Version="2.0"
          IssueInstant="2026-09-15T12:00:00Z"
          Destination="https://idp.example.com/sso"
          Consent="urn:oasis:names:tc:SAML:2.0:consent:obtained"
          ForceAuthn="true"
          IsPassive="false"
          ProtocolBinding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
          AssertionConsumerServiceIndex="1"
          AssertionConsumerServiceURL="https://sp.example.com/acs"
          AttributeConsumingServiceIndex="2"
          ProviderName="Example SP">
          <saml:Issuer>https://sp.example.com</saml:Issuer>
          <samlp:Extensions>
            <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
          </samlp:Extensions>
          <saml:Subject>
            <saml:NameID>scott</saml:NameID>
          </saml:Subject>
          <samlp:NameIDPolicy
            Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent"
            SPNameQualifier="https://sp.example.com"
            AllowCreate="true"/>
          <saml:Conditions NotOnOrAfter="2026-09-15T12:05:00Z"/>
          <samlp:RequestedAuthnContext Comparison="minimum">
            <saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml:AuthnContextClassRef>
            <saml:AuthnContextClassRef>urn:example:custom-class</saml:AuthnContextClassRef>
          </samlp:RequestedAuthnContext>
          <samlp:Scoping ProxyCount="2">
            <samlp:IDPList>
              <samlp:IDPEntry
                ProviderID="https://idp.example.com"
                Name="Example IdP"
                Loc="https://idp.example.com/sso"/>
              <samlp:IDPEntry ProviderID="https://idp.example.org"/>
              <samlp:GetComplete>https://sp.example.com/idps</samlp:GetComplete>
            </samlp:IDPList>
            <samlp:RequesterID>https://sp.example.net</samlp:RequesterID>
            <samlp:RequesterID>https://sp.example.org</samlp:RequesterID>
          </samlp:Scoping>
        </samlp:AuthnRequest>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::FULL);
        $request = AuthnRequest::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($request->toXml(new \DOMDocument())));
        self::assertSame(Consent::Obtained, $request->consent);
        self::assertSame(Binding::HttpPost, $request->protocolBinding);
        self::assertSame(NameIdFormat::Persistent, $request->nameIdPolicy?->format);
        self::assertSame(AuthnContextComparison::Minimum, $request->requestedAuthnContext?->comparison);
        self::assertSame([AuthnContextClass::PasswordProtectedTransport, 'urn:example:custom-class'], $request->requestedAuthnContext->classRefs);
        self::assertTrue($request->forceAuthn);
        self::assertFalse($request->isPassive);
        self::assertSame(1, $request->assertionConsumerServiceIndex);
        self::assertSame(2, $request->attributeConsumingServiceIndex);
        self::assertCount(1, $request->extensions);
        self::assertSame('urn:example:ext', $request->extensions[0]->node->namespaceURI);
        self::assertSame('fast', $request->extensions[0]->text());
        self::assertSame(2, $request->scoping?->proxyCount);
        self::assertSame(['https://sp.example.net', 'https://sp.example.org'], $request->scoping->requesterIds);
        self::assertSame('https://sp.example.com/idps', $request->scoping->idpList?->getComplete);
        self::assertSame('https://idp.example.com', $request->scoping->idpList->entries[0]->providerId);
        self::assertSame('Example IdP', $request->scoping->idpList->entries[0]->name);
        self::assertSame('https://idp.example.com/sso', $request->scoping->idpList->entries[0]->location);
        self::assertNull($request->scoping->idpList->entries[1]->name);
        self::assertNull($request->scoping->idpList->entries[1]->location);
    }

    public function testToXml(): void
    {
        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::FULL),
            $samples->serialize($this->fullRequest()->toXml(new \DOMDocument())),
        );
    }

    public function testUnknownProtocolBindingIsKeptAsString(): void
    {
        $samples = new Samples();
        $request = new AuthnRequest(
            '_r',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            protocolBinding: 'urn:example:binding',
        );
        $xml = $samples->serialize($request->toXml(new \DOMDocument()));

        self::assertStringContainsString(' ProtocolBinding="urn:example:binding"', $xml);
        self::assertSame('urn:example:binding', AuthnRequest::fromXml($samples->element($xml))->protocolBinding);
    }

    public function testMinimalRequestRoundTrips(): void
    {
        $samples = new Samples();
        $request = new AuthnRequest('_r', new \DateTimeImmutable('2026-09-15T12:00:00Z'), consent: 'urn:example:consent');
        $xml = $samples->serialize($request->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:AuthnRequest
              xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              ID="_r"
              Version="2.0"
              IssueInstant="2026-09-15T12:00:00Z"
              Consent="urn:example:consent"/>
            XML), $xml);

        $read = AuthnRequest::fromXml($samples->element($xml));

        self::assertSame($xml, $samples->serialize($read->toXml(new \DOMDocument())));
        self::assertSame('urn:example:consent', $read->consent);
        self::assertNull($read->issuer);
        self::assertNull($read->forceAuthn);
        self::assertNull($read->subject);
        self::assertNull($read->nameIdPolicy);
        self::assertNull($read->conditions);
        self::assertNull($read->requestedAuthnContext);
    }

    public function testNameIdPolicyRoundTrips(): void
    {
        $samples = new Samples();
        $policy = $samples->serialize((new NameIdPolicy(allowCreate: false))->toXml(new \DOMDocument()));

        self::assertSame('<samlp:NameIDPolicy xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" AllowCreate="false"/>', $policy);
        self::assertFalse(NameIdPolicy::fromXml($samples->element($policy))->allowCreate);
        self::assertNull(NameIdPolicy::fromXml($samples->element('<samlp:NameIDPolicy/>'))->allowCreate);
        self::assertNull(NameIdPolicy::fromXml($samples->element('<samlp:NameIDPolicy/>'))->format);
        self::assertSame('urn:example:format', NameIdPolicy::fromXml($samples->element('<samlp:NameIDPolicy Format="urn:example:format"/>'))->format);
    }

    public function testRequestedAuthnContextWithDeclarationReferences(): void
    {
        $samples = new Samples();
        $context = new RequestedAuthnContext(declRefs: ['urn:example:declaration']);
        $xml = $samples->serialize($context->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <samlp:RequestedAuthnContext xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">
              <saml:AuthnContextDeclRef
                xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">urn:example:declaration</saml:AuthnContextDeclRef>
            </samlp:RequestedAuthnContext>
            XML), $xml);

        $read = RequestedAuthnContext::fromXml($samples->element($xml));

        self::assertSame([], $read->classRefs);
        self::assertSame(['urn:example:declaration'], $read->declRefs);
        self::assertNull($read->comparison);
    }

    #[DataProvider('provideRequestedAuthnContextRejectsCases')]
    public function testRequestedAuthnContextRejects(string $children): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:RequestedAuthnContext> must hold either class references or declaration references.');

        RequestedAuthnContext::fromXml((new Samples())->element(\sprintf('<samlp:RequestedAuthnContext>%s</samlp:RequestedAuthnContext>', $children)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequestedAuthnContextRejectsCases(): iterable
    {
        yield 'neither kind' => [''];

        yield 'both kinds' => ['<saml:AuthnContextClassRef>urn:a</saml:AuthnContextClassRef><saml:AuthnContextDeclRef>urn:b</saml:AuthnContextDeclRef>'];
    }

    public function testRequestedAuthnContextRejectsUnknownComparison(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Comparison "fuzzy" is not defined by SAML 2.0.');

        RequestedAuthnContext::fromXml((new Samples())->element('<samlp:RequestedAuthnContext Comparison="fuzzy"><saml:AuthnContextClassRef>urn:a</saml:AuthnContextClassRef></samlp:RequestedAuthnContext>'));
    }

    #[DataProvider('provideFromXmlRejectsCases')]
    public function testFromXmlRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        AuthnRequest::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFromXmlRejectsCases(): iterable
    {
        yield 'wrong element' => [
            '<samlp:LogoutRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Expected a <samlp:AuthnRequest> element, got <samlp:LogoutRequest>.',
        ];

        yield 'wrong namespace' => [
            '<saml:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Expected a <samlp:AuthnRequest> element, got <saml:AuthnRequest>.',
        ];

        yield 'missing version' => [
            '<samlp:AuthnRequest ID="_r" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <samlp:AuthnRequest> is missing the required "Version" attribute.',
        ];

        yield 'other version' => [
            '<samlp:AuthnRequest ID="_r" Version="1.1" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <samlp:AuthnRequest> declares an unsupported SAML version.',
        ];

        yield 'missing identifier' => [
            '<samlp:AuthnRequest Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <samlp:AuthnRequest> lacks a valid "ID" identifier attribute.',
        ];

        yield 'identifier that is not an NCName' => [
            '<samlp:AuthnRequest ID="1 2" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"/>',
            'Element <samlp:AuthnRequest> lacks a valid "ID" identifier attribute.',
        ];

        yield 'repeated issuer' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Issuer>a</saml:Issuer><saml:Issuer>b</saml:Issuer></samlp:AuthnRequest>',
            'Element <samlp:AuthnRequest> has more than one <saml:Issuer> child.',
        ];

        yield 'repeated subject' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Subject/><saml:Subject/></samlp:AuthnRequest>',
            'Element <samlp:AuthnRequest> has more than one <saml:Subject> child.',
        ];

        yield 'repeated name identifier policy' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><samlp:NameIDPolicy/><samlp:NameIDPolicy/></samlp:AuthnRequest>',
            'Element <samlp:AuthnRequest> has more than one <samlp:NameIDPolicy> child.',
        ];

        yield 'repeated conditions' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><saml:Conditions/><saml:Conditions/></samlp:AuthnRequest>',
            'Element <samlp:AuthnRequest> has more than one <saml:Conditions> child.',
        ];

        yield 'repeated requested context' => [
            <<<'XML'
                <samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                  <samlp:RequestedAuthnContext>
                    <saml:AuthnContextClassRef>urn:a</saml:AuthnContextClassRef>
                  </samlp:RequestedAuthnContext>
                  <samlp:RequestedAuthnContext>
                    <saml:AuthnContextClassRef>urn:b</saml:AuthnContextClassRef>
                  </samlp:RequestedAuthnContext>
                </samlp:AuthnRequest>
                XML,
            'Element <samlp:AuthnRequest> has more than one <samlp:RequestedAuthnContext> child.',
        ];

        yield 'missing issue instant' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0"/>',
            'Element <samlp:AuthnRequest> is missing the required "IssueInstant" attribute.',
        ];

        yield 'repeated extensions' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><samlp:Extensions/><samlp:Extensions/></samlp:AuthnRequest>',
            'Element <samlp:AuthnRequest> has more than one <samlp:Extensions> child.',
        ];

        yield 'repeated scoping' => [
            '<samlp:AuthnRequest ID="_r" Version="2.0" IssueInstant="2026-09-15T12:00:00Z"><samlp:Scoping/><samlp:Scoping/></samlp:AuthnRequest>',
            'Element <samlp:AuthnRequest> has more than one <samlp:Scoping> child.',
        ];
    }

    public function testEmptyScopingRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new Scoping())->toXml(new \DOMDocument()));

        self::assertSame('<samlp:Scoping xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>', $xml);

        $scoping = Scoping::fromXml($samples->element($xml));

        self::assertNull($scoping->proxyCount);
        self::assertNull($scoping->idpList);
        self::assertSame([], $scoping->requesterIds);
        self::assertNull(IdpList::fromXml($samples->element(
            '<samlp:IDPList><samlp:IDPEntry ProviderID="urn:a"/></samlp:IDPList>',
        ))->getComplete);
    }

    #[DataProvider('provideScopingRejectsCases')]
    public function testScopingRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        Scoping::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideScopingRejectsCases(): iterable
    {
        yield 'repeated list' => [
            <<<'XML'
                <samlp:Scoping>
                  <samlp:IDPList><samlp:IDPEntry ProviderID="urn:a"/></samlp:IDPList>
                  <samlp:IDPList><samlp:IDPEntry ProviderID="urn:b"/></samlp:IDPList>
                </samlp:Scoping>
                XML,
            'Element <samlp:Scoping> has more than one <samlp:IDPList> child.',
        ];

        yield 'empty list' => [
            '<samlp:Scoping><samlp:IDPList/></samlp:Scoping>',
            'Element <samlp:IDPList> must hold at least one <samlp:IDPEntry>.',
        ];

        yield 'entry without a provider' => [
            '<samlp:Scoping><samlp:IDPList><samlp:IDPEntry/></samlp:IDPList></samlp:Scoping>',
            'Element <samlp:IDPEntry> is missing the required "ProviderID" attribute.',
        ];

        yield 'blank complete list location' => [
            <<<'XML'
                <samlp:Scoping>
                  <samlp:IDPList>
                    <samlp:IDPEntry ProviderID="urn:a"/>
                    <samlp:GetComplete> </samlp:GetComplete>
                  </samlp:IDPList>
                </samlp:Scoping>
                XML,
            'Element <samlp:GetComplete> must not be empty.',
        ];

        yield 'repeated complete list location' => [
            <<<'XML'
                <samlp:Scoping>
                  <samlp:IDPList>
                    <samlp:IDPEntry ProviderID="urn:a"/>
                    <samlp:GetComplete>urn:x</samlp:GetComplete>
                    <samlp:GetComplete>urn:y</samlp:GetComplete>
                  </samlp:IDPList>
                </samlp:Scoping>
                XML,
            'Element <samlp:IDPList> has more than one <samlp:GetComplete> child.',
        ];

        yield 'blank requester' => [
            '<samlp:Scoping><samlp:RequesterID> </samlp:RequesterID></samlp:Scoping>',
            'Element <samlp:RequesterID> must not be empty.',
        ];

        yield 'negative proxy count' => [
            '<samlp:Scoping ProxyCount="-1"/>',
            'Attribute "ProxyCount" of <samlp:Scoping> is not a valid non-negative integer.',
        ];
    }

    private function fullRequest(): AuthnRequest
    {
        return new AuthnRequest(
            '_request-1',
            new \DateTimeImmutable('2026-09-15T12:00:00Z'),
            new NameId('https://sp.example.com'),
            'https://idp.example.com/sso',
            Consent::Obtained,
            [(new Samples())->element('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>')],
            forceAuthn: true,
            isPassive: false,
            protocolBinding: Binding::HttpPost,
            assertionConsumerServiceIndex: 1,
            assertionConsumerServiceUrl: 'https://sp.example.com/acs',
            attributeConsumingServiceIndex: 2,
            providerName: 'Example SP',
            subject: new Subject(new NameId('scott')),
            nameIdPolicy: new NameIdPolicy(NameIdFormat::Persistent, 'https://sp.example.com', true),
            conditions: new Conditions(notOnOrAfter: new \DateTimeImmutable('2026-09-15T12:05:00Z')),
            requestedAuthnContext: new RequestedAuthnContext(
                [AuthnContextClass::PasswordProtectedTransport, 'urn:example:custom-class'],
                comparison: AuthnContextComparison::Minimum,
            ),
            scoping: new Scoping(
                2,
                new IdpList(
                    [
                        new IdpEntry('https://idp.example.com', 'Example IdP', 'https://idp.example.com/sso'),
                        new IdpEntry('https://idp.example.org'),
                    ],
                    'https://sp.example.com/idps',
                ),
                ['https://sp.example.net', 'https://sp.example.org'],
            ),
        );
    }
}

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

namespace Nexus\Cassini\Tests\Metadata;

use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\AbstractRoleDescriptor;
use Nexus\Cassini\Metadata\AbstractSsoDescriptor;
use Nexus\Cassini\Metadata\AttributeConsumingService;
use Nexus\Cassini\Metadata\ContactPerson;
use Nexus\Cassini\Metadata\ContactType;
use Nexus\Cassini\Metadata\Endpoint;
use Nexus\Cassini\Metadata\IdpSsoDescriptor;
use Nexus\Cassini\Metadata\IndexedEndpoint;
use Nexus\Cassini\Metadata\KeyDescriptor;
use Nexus\Cassini\Metadata\KeyUse;
use Nexus\Cassini\Metadata\Organization;
use Nexus\Cassini\Metadata\RequestedAttribute;
use Nexus\Cassini\Metadata\SpSsoDescriptor;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(IdpSsoDescriptor::class)]
#[CoversClass(SpSsoDescriptor::class)]
#[CoversClass(AbstractSsoDescriptor::class)]
#[CoversClass(AbstractRoleDescriptor::class)]
final class SsoDescriptorTest extends TestCase
{
    private const string IDP = <<<'XML'
        <md:IDPSSODescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          xmlns:ns0="urn:example:attr"
          ID="_idp-role"
          validUntil="2027-01-01T00:00:00Z"
          cacheDuration="PT6H"
          protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol urn:oasis:names:tc:SAML:1.1:protocol"
          errorURL="https://idp.example.com/error"
          ns0:Tier="gold"
          WantAuthnRequestsSigned="true">
          <md:Extensions xmlns:ext="urn:example:ext">
            <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
          </md:Extensions>
          <md:KeyDescriptor xmlns:ds="http://www.w3.org/2000/09/xmldsig#" use="signing">
            <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
              <ds:X509Data>
                <ds:X509Certificate>%1$s</ds:X509Certificate>
              </ds:X509Data>
            </ds:KeyInfo>
          </md:KeyDescriptor>
          <md:Organization>
            <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
            <md:OrganizationDisplayName xml:lang="en">Example IdP</md:OrganizationDisplayName>
            <md:OrganizationURL xml:lang="en">https://idp.example.com</md:OrganizationURL>
          </md:Organization>
          <md:ContactPerson contactType="support">
            <md:EmailAddress>mailto:support@idp.example.com</md:EmailAddress>
          </md:ContactPerson>
          <md:ArtifactResolutionService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
            Location="https://idp.example.com/artifact"
            index="0"/>
          <md:SingleLogoutService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
            Location="https://idp.example.com/slo"/>
          <md:ManageNameIDService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
            Location="https://idp.example.com/manage"/>
          <md:NameIDFormat>urn:oasis:names:tc:SAML:2.0:nameid-format:persistent</md:NameIDFormat>
          <md:NameIDFormat>urn:example:nameid-format:custom</md:NameIDFormat>
          <md:SingleSignOnService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
            Location="https://idp.example.com/sso"/>
          <md:SingleSignOnService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
            Location="https://idp.example.com/sso"/>
          <md:NameIDMappingService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
            Location="https://idp.example.com/mapping"/>
          <md:AssertionIDRequestService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:URI"
            Location="https://idp.example.com/assertions"/>
          <md:AttributeProfile>urn:oasis:names:tc:SAML:2.0:profiles:attribute:basic</md:AttributeProfile>
          <saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Name="mail"/>
        </md:IDPSSODescriptor>
        XML;
    private const string SP = <<<'XML'
        <md:SPSSODescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"
          AuthnRequestsSigned="true"
          WantAssertionsSigned="false">
          <md:KeyDescriptor xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
            <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
              <ds:X509Data>
                <ds:X509Certificate>%1$s</ds:X509Certificate>
              </ds:X509Data>
            </ds:KeyInfo>
          </md:KeyDescriptor>
          <md:KeyDescriptor xmlns:ds="http://www.w3.org/2000/09/xmldsig#" use="encryption">
            <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
              <ds:X509Data>
                <ds:X509Certificate>%2$s</ds:X509Certificate>
              </ds:X509Data>
            </ds:KeyInfo>
          </md:KeyDescriptor>
          <md:ArtifactResolutionService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
            Location="https://sp.example.com/artifact"
            index="0"/>
          <md:SingleLogoutService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
            Location="https://sp.example.com/slo"/>
          <md:NameIDFormat>urn:oasis:names:tc:SAML:2.0:nameid-format:transient</md:NameIDFormat>
          <md:AssertionConsumerService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
            Location="https://sp.example.com/acs"
            index="0"
            isDefault="true"/>
          <md:AttributeConsumingService index="0">
            <md:ServiceName xml:lang="en">Portal</md:ServiceName>
            <md:RequestedAttribute Name="mail"/>
          </md:AttributeConsumingService>
        </md:SPSSODescriptor>
        XML;

    public function testIdpFromXml(): void
    {
        $samples = new Samples();
        $idp = IdpSsoDescriptor::fromXml($samples->element($this->idp()));

        self::assertSame($this->idp(), $samples->serialize($idp->toXml(new \DOMDocument())));
        self::assertSame('_idp-role', $idp->id);
        self::assertSame('2027-01-01T00:00:00+00:00', $idp->validUntil?->format(\DATE_ATOM));
        self::assertSame(6, $idp->cacheDuration?->h);
        self::assertSame(
            ['urn:oasis:names:tc:SAML:2.0:protocol', 'urn:oasis:names:tc:SAML:1.1:protocol'],
            $idp->protocolSupportEnumeration,
        );
        self::assertSame('https://idp.example.com/error', $idp->errorUrl);
        self::assertTrue($idp->wantAuthnRequestsSigned);
        self::assertSame([NameIdFormat::Persistent, 'urn:example:nameid-format:custom'], $idp->nameIdFormats);
        self::assertSame(Binding::Soap, $idp->artifactResolutionServices[0]->binding);
        self::assertSame(Binding::HttpRedirect, $idp->singleLogoutServices[0]->binding);
        self::assertSame(
            [Binding::HttpRedirect, Binding::HttpPost],
            array_map(static fn(Endpoint $endpoint): Binding|string => $endpoint->binding, $idp->singleSignOnServices),
        );
        self::assertSame(['urn:oasis:names:tc:SAML:2.0:profiles:attribute:basic'], $idp->attributeProfiles);
        self::assertSame('mail', $idp->attributes[0]->name);
        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $idp->otherAttributes);
        self::assertCount(1, $idp->extensions);
        self::assertSame('fast', $idp->extensions[0]->text());
        self::assertSame(['en' => 'Example IdP'], $idp->organization?->displayNames);
        self::assertSame(ContactType::Support, $idp->contactPersons[0]->type);
        self::assertSame('https://idp.example.com/manage', $idp->manageNameIdServices[0]->location);
        self::assertSame('https://idp.example.com/mapping', $idp->nameIdMappingServices[0]->location);
        self::assertSame(Binding::Uri, $idp->assertionIdRequestServices[0]->binding);
    }

    public function testIdpToXml(): void
    {
        $idp = new IdpSsoDescriptor(
            [
                new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/sso'),
                new Endpoint(Binding::HttpPost, 'https://idp.example.com/sso'),
            ],
            [new KeyDescriptor([(new Keys())->rsaCertificate()], KeyUse::Signing)],
            [new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/slo')],
            [new IndexedEndpoint(0, Binding::Soap, 'https://idp.example.com/artifact')],
            [NameIdFormat::Persistent, 'urn:example:nameid-format:custom'],
            ['urn:oasis:names:tc:SAML:2.0:protocol', 'urn:oasis:names:tc:SAML:1.1:protocol'],
            '_idp-role',
            new \DateTimeImmutable('2027-01-01T00:00:00Z'),
            new \DateInterval('PT6H'),
            'https://idp.example.com/error',
            [new Endpoint(Binding::Soap, 'https://idp.example.com/manage')],
            [(new Samples())->element('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>')],
            new Organization(['en' => 'Example'], ['en' => 'Example IdP'], ['en' => 'https://idp.example.com']),
            [new ContactPerson(ContactType::Support, emailAddresses: ['mailto:support@idp.example.com'])],
            ['{urn:example:attr}Tier' => 'gold'],
            true,
            [new Endpoint(Binding::Soap, 'https://idp.example.com/mapping')],
            [new Endpoint(Binding::Uri, 'https://idp.example.com/assertions')],
            ['urn:oasis:names:tc:SAML:2.0:profiles:attribute:basic'],
            [new Attribute('mail')],
        );

        self::assertSame($this->idp(), (new Samples())->serialize($idp->toXml(new \DOMDocument())));
    }

    public function testSpFromXml(): void
    {
        $samples = new Samples();
        $sp = SpSsoDescriptor::fromXml($samples->element($this->sp()));

        self::assertSame($this->sp(), $samples->serialize($sp->toXml(new \DOMDocument())));
        self::assertTrue($sp->authnRequestsSigned);
        self::assertFalse($sp->wantAssertionsSigned);
        self::assertSame(['urn:oasis:names:tc:SAML:2.0:protocol'], $sp->protocolSupportEnumeration);
        self::assertSame(0, $sp->assertionConsumerServices[0]->index);
        self::assertSame(['en' => 'Portal'], $sp->attributeConsumingServices[0]->names);
        self::assertSame('https://sp.example.com/slo', $sp->singleLogoutServices[0]->location);
        self::assertSame('https://sp.example.com/artifact', $sp->artifactResolutionServices[0]->location);
        self::assertSame([NameIdFormat::Transient], $sp->nameIdFormats);
        self::assertNull($sp->id);
        self::assertNull($sp->validUntil);
        self::assertNull($sp->cacheDuration);
        self::assertNull($sp->errorUrl);
        self::assertSame([], $sp->extensions);
        self::assertNull($sp->organization);
        self::assertSame([], $sp->contactPersons);
        self::assertSame([], $sp->otherAttributes);
        self::assertSame([], $sp->manageNameIdServices);
    }

    public function testSpToXml(): void
    {
        $sp = new SpSsoDescriptor(
            [new IndexedEndpoint(0, Binding::HttpPost, 'https://sp.example.com/acs', true)],
            [
                new KeyDescriptor([(new Keys())->rsaCertificate()]),
                new KeyDescriptor([(new Keys())->ec256Certificate()], KeyUse::Encryption),
            ],
            [new Endpoint(Binding::HttpRedirect, 'https://sp.example.com/slo')],
            [new IndexedEndpoint(0, Binding::Soap, 'https://sp.example.com/artifact')],
            [NameIdFormat::Transient],
            authnRequestsSigned: true,
            wantAssertionsSigned: false,
            attributeConsumingServices: [
                new AttributeConsumingService(0, ['en' => 'Portal'], [new RequestedAttribute(new Attribute('mail'))]),
            ],
        );

        self::assertSame($this->sp(), (new Samples())->serialize($sp->toXml(new \DOMDocument())));
    }

    public function testCertificatesAreSelectedByUse(): void
    {
        $keys = new Keys();
        $sp = SpSsoDescriptor::fromXml((new Samples())->element($this->sp()));
        $fingerprint = static fn(Certificate $certificate): string => $certificate->fingerprint();

        self::assertSame(
            [$keys->rsaCertificate()->fingerprint()],
            array_map($fingerprint, $sp->certificates(KeyUse::Signing)),
        );
        self::assertSame(
            [$keys->rsaCertificate()->fingerprint(), $keys->ec256Certificate()->fingerprint()],
            array_map($fingerprint, $sp->certificates(KeyUse::Encryption)),
        );
    }

    public function testCertificatesKeepsEveryCertificateOfAKeyDescriptor(): void
    {
        $keys = new Keys();
        $idp = new IdpSsoDescriptor(
            [new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/sso')],
            [
                new KeyDescriptor([$keys->rsaCertificate(), $keys->otherRsaCertificate()], KeyUse::Signing),
                new KeyDescriptor([$keys->ec256Certificate(), $keys->ec521Certificate()], KeyUse::Signing),
            ],
        );

        self::assertSame(
            [
                $keys->rsaCertificate()->fingerprint(),
                $keys->otherRsaCertificate()->fingerprint(),
                $keys->ec256Certificate()->fingerprint(),
                $keys->ec521Certificate()->fingerprint(),
            ],
            array_map(
                static fn(Certificate $certificate): string => $certificate->fingerprint(),
                $idp->certificates(KeyUse::Signing),
            ),
        );
        self::assertSame([], $idp->certificates(KeyUse::Encryption));
    }

    public function testSupportsProtocol(): void
    {
        $legacy = new IdpSsoDescriptor(
            [new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/sso')],
            protocolSupportEnumeration: ['urn:oasis:names:tc:SAML:1.1:protocol', 'urn:mace:shibboleth:1.0'],
        );
        $current = IdpSsoDescriptor::fromXml((new Samples())->element($this->idp()));

        self::assertFalse($legacy->supportsProtocol());
        self::assertTrue($legacy->supportsProtocol('urn:mace:shibboleth:1.0'));
        self::assertTrue($current->supportsProtocol());
        self::assertTrue($current->supportsProtocol('urn:oasis:names:tc:SAML:1.1:protocol'));
        self::assertFalse($current->supportsProtocol('urn:mace:shibboleth:1.0'));
    }

    /**
     * @param non-empty-list<array{int, ?bool}> $endpoints
     */
    #[DataProvider('provideDefaultAssertionConsumerServiceCases')]
    public function testDefaultAssertionConsumerService(array $endpoints, int $expectedIndex): void
    {
        $sp = new SpSsoDescriptor(array_map(
            static fn(array $endpoint): IndexedEndpoint => new IndexedEndpoint(
                $endpoint[0],
                Binding::HttpPost,
                'https://sp.example.com/acs',
                $endpoint[1],
            ),
            $endpoints,
        ));

        self::assertSame($expectedIndex, $sp->assertionConsumerService()?->index);
    }

    /**
     * @return iterable<string, array{non-empty-list<array{int, ?bool}>, int}>
     */
    public static function provideDefaultAssertionConsumerServiceCases(): iterable
    {
        yield 'first marked as default' => [[[0, null], [1, true], [2, true]], 1];

        yield 'first without a flag when none is marked' => [[[0, false], [1, null], [2, null]], 1];

        yield 'first of the sequence when every flag is false' => [[[5, false], [6, false]], 5];

        yield 'a marked default after an unmarked one' => [[[0, null], [1, false], [2, true]], 2];

        yield 'single endpoint' => [[[7, null]], 7];
    }

    public function testAssertionConsumerServiceByIndex(): void
    {
        $sp = new SpSsoDescriptor([
            new IndexedEndpoint(0, Binding::HttpPost, 'https://sp.example.com/acs/0', true),
            new IndexedEndpoint(3, Binding::HttpArtifact, 'https://sp.example.com/acs/3'),
            new IndexedEndpoint(3, Binding::HttpPost, 'https://sp.example.com/acs/3-again'),
        ]);

        self::assertSame('https://sp.example.com/acs/0', $sp->assertionConsumerService(0)?->location);
        self::assertSame('https://sp.example.com/acs/3', $sp->assertionConsumerService(3)?->location);
        self::assertNull($sp->assertionConsumerService(1));
    }

    public function testKeyDescriptorsWithoutAUsableCertificateAreDropped(): void
    {
        $samples = new Samples();
        $idp = IdpSsoDescriptor::fromXml($samples->element(\sprintf(
            <<<'XML'
                <md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
                  <md:KeyDescriptor use="signing"><ds:KeyInfo><ds:KeyName>name only</ds:KeyName></ds:KeyInfo></md:KeyDescriptor>
                  <md:KeyDescriptor use="signing">
                    <ds:KeyInfo><ds:X509Data><ds:X509Certificate>%s</ds:X509Certificate></ds:X509Data></ds:KeyInfo>
                  </md:KeyDescriptor>
                  <md:KeyDescriptor use="signing">
                    <ds:KeyInfo><ds:X509Data><ds:X509Certificate>QUJD</ds:X509Certificate></ds:X509Data></ds:KeyInfo>
                  </md:KeyDescriptor>
                  <md:SingleSignOnService Binding="urn:example:binding" Location="https://idp.example.com/sso"/>
                </md:IDPSSODescriptor>
                XML,
            (new Keys())->rsaCertificate()->toBase64(),
        )));

        self::assertCount(1, $idp->keyDescriptors);
        self::assertSame(
            (new Keys())->rsaCertificate()->fingerprint(),
            $idp->keyDescriptors[0]->certificates[0]->fingerprint(),
        );
    }

    public function testKeyDescriptorsWithoutACertificateAreNotWritten(): void
    {
        $samples = new Samples();
        $idp = new IdpSsoDescriptor(
            [new Endpoint('urn:example:binding', 'https://idp.example.com/sso')],
            [new KeyDescriptor([], KeyUse::Signing)],
        );

        self::assertSame($samples->compact(<<<'XML'
            <md:IDPSSODescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
              <md:SingleSignOnService Binding="urn:example:binding" Location="https://idp.example.com/sso"/>
            </md:IDPSSODescriptor>
            XML), $samples->serialize($idp->toXml(new \DOMDocument())));
    }

    public function testMinimalIdpRoundTrips(): void
    {
        $samples = new Samples();
        $idp = new IdpSsoDescriptor([new Endpoint(Binding::HttpRedirect, 'https://idp.example.com/sso')]);
        $xml = $samples->serialize($idp->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <md:IDPSSODescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
              <md:SingleSignOnService
                Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
                Location="https://idp.example.com/sso"/>
            </md:IDPSSODescriptor>
            XML), $xml);

        $read = IdpSsoDescriptor::fromXml($samples->element($xml));

        self::assertNull($read->wantAuthnRequestsSigned);
        self::assertSame([], $read->keyDescriptors);
        self::assertSame([], $read->attributeProfiles);
        self::assertSame([], $read->attributes);
        self::assertSame([], $read->certificates(KeyUse::Signing));
    }

    #[DataProvider('provideRejectsCases')]
    public function testRejects(string $role, string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        $element = (new Samples())->element($xml);

        'idp' === $role ? IdpSsoDescriptor::fromXml($element) : SpSsoDescriptor::fromXml($element);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideRejectsCases(): iterable
    {
        yield 'identity provider given another role' => [
            'idp',
            '<md:SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>',
            'Expected a <md:IDPSSODescriptor> element, got <md:SPSSODescriptor>.',
        ];

        yield 'service provider given another role' => [
            'sp',
            '<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>',
            'Expected a <md:SPSSODescriptor> element, got <md:IDPSSODescriptor>.',
        ];

        yield 'missing protocols' => [
            'idp',
            '<md:IDPSSODescriptor/>',
            'Element <md:IDPSSODescriptor> is missing the required "protocolSupportEnumeration" attribute.',
        ];

        yield 'blank protocols' => [
            'idp',
            '<md:IDPSSODescriptor protocolSupportEnumeration="  "/>',
            'Attribute "protocolSupportEnumeration" of <md:IDPSSODescriptor> must name at least one protocol.',
        ];

        yield 'identity provider without a sign-on service' => [
            'idp',
            '<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>',
            'Element <md:IDPSSODescriptor> must hold at least one <md:SingleSignOnService>.',
        ];

        yield 'service provider without a consumer service' => [
            'sp',
            '<md:SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>',
            'Element <md:SPSSODescriptor> must hold at least one <md:AssertionConsumerService>.',
        ];
    }

    private function idp(): string
    {
        return (new Samples())->compact(\sprintf(self::IDP, (new Keys())->rsaCertificate()->toBase64()));
    }

    private function sp(): string
    {
        return (new Samples())->compact(\sprintf(
            self::SP,
            (new Keys())->rsaCertificate()->toBase64(),
            (new Keys())->ec256Certificate()->toBase64(),
        ));
    }
}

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
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\AbstractRoleDescriptor;
use Nexus\Cassini\Metadata\AttributeAuthorityDescriptor;
use Nexus\Cassini\Metadata\AuthnAuthorityDescriptor;
use Nexus\Cassini\Metadata\ContactPerson;
use Nexus\Cassini\Metadata\ContactType;
use Nexus\Cassini\Metadata\Endpoint;
use Nexus\Cassini\Metadata\KeyDescriptor;
use Nexus\Cassini\Metadata\KeyUse;
use Nexus\Cassini\Metadata\Organization;
use Nexus\Cassini\Metadata\PdpDescriptor;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AuthnAuthorityDescriptor::class)]
#[CoversClass(AttributeAuthorityDescriptor::class)]
#[CoversClass(PdpDescriptor::class)]
#[CoversClass(AbstractRoleDescriptor::class)]
final class RoleDescriptorTest extends TestCase
{
    private const string ROLE = <<<'XML'
        <md:%1$s xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          xmlns:ns0="urn:example:attr"
          ID="_role"
          validUntil="2027-01-01T00:00:00Z"
          cacheDuration="PT6H"
          protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"
          errorURL="https://authority.example.com/error"
          ns0:Tier="gold">
          <md:Extensions xmlns:ext="urn:example:ext">
            <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
          </md:Extensions>
          <md:KeyDescriptor xmlns:ds="http://www.w3.org/2000/09/xmldsig#" use="signing">
            <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
              <ds:X509Data>
                <ds:X509Certificate>%2$s</ds:X509Certificate>
              </ds:X509Data>
            </ds:KeyInfo>
          </md:KeyDescriptor>
          <md:Organization>
            <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
            <md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>
            <md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL>
          </md:Organization>
          <md:ContactPerson contactType="technical"/>
          <md:%3$s
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
            Location="https://authority.example.com/query"/>
          <md:%3$s
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
            Location="https://authority.example.com/query-2"/>
          <md:AssertionIDRequestService
            Binding="urn:oasis:names:tc:SAML:2.0:bindings:URI"
            Location="https://authority.example.com/assertions"/>
          <md:NameIDFormat>urn:oasis:names:tc:SAML:2.0:nameid-format:persistent</md:NameIDFormat>
          <md:NameIDFormat>urn:example:nameid-format:custom</md:NameIDFormat>%4$s
        </md:%1$s>
        XML;
    private const string ATTRIBUTE_AUTHORITY_TAIL = <<<'XML'
        <md:AttributeProfile>urn:oasis:names:tc:SAML:2.0:profiles:attribute:basic</md:AttributeProfile>
        <saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Name="mail"/>
        XML;

    public function testAuthnAuthorityFromXml(): void
    {
        $samples = new Samples();
        $full = $this->role('AuthnAuthorityDescriptor', 'AuthnQueryService');
        $role = AuthnAuthorityDescriptor::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($role->toXml(new \DOMDocument())));
        self::assertSame(
            ['https://authority.example.com/query', 'https://authority.example.com/query-2'],
            array_map(static fn(Endpoint $endpoint): string => $endpoint->location, $role->authnQueryServices),
        );
        self::assertSame(Binding::Uri, $role->assertionIdRequestServices[0]->binding);
        self::assertSame([NameIdFormat::Persistent, 'urn:example:nameid-format:custom'], $role->nameIdFormats);
        $this->assertCommonMembers($role);
    }

    public function testAuthnAuthorityToXml(): void
    {
        $role = new AuthnAuthorityDescriptor(
            $this->services(),
            ...$this->commonMembers(),
            assertionIdRequestServices: [new Endpoint(Binding::Uri, 'https://authority.example.com/assertions')],
            nameIdFormats: [NameIdFormat::Persistent, 'urn:example:nameid-format:custom'],
        );

        self::assertSame(
            $this->role('AuthnAuthorityDescriptor', 'AuthnQueryService'),
            (new Samples())->serialize($role->toXml(new \DOMDocument())),
        );
    }

    public function testPdpFromXml(): void
    {
        $samples = new Samples();
        $full = $this->role('PDPDescriptor', 'AuthzService');
        $role = PdpDescriptor::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($role->toXml(new \DOMDocument())));
        self::assertSame(
            ['https://authority.example.com/query', 'https://authority.example.com/query-2'],
            array_map(static fn(Endpoint $endpoint): string => $endpoint->location, $role->authzServices),
        );
        self::assertSame(Binding::Uri, $role->assertionIdRequestServices[0]->binding);
        self::assertSame([NameIdFormat::Persistent, 'urn:example:nameid-format:custom'], $role->nameIdFormats);
        $this->assertCommonMembers($role);
    }

    public function testPdpToXml(): void
    {
        $role = new PdpDescriptor(
            $this->services(),
            ...$this->commonMembers(),
            assertionIdRequestServices: [new Endpoint(Binding::Uri, 'https://authority.example.com/assertions')],
            nameIdFormats: [NameIdFormat::Persistent, 'urn:example:nameid-format:custom'],
        );

        self::assertSame(
            $this->role('PDPDescriptor', 'AuthzService'),
            (new Samples())->serialize($role->toXml(new \DOMDocument())),
        );
    }

    public function testAttributeAuthorityFromXml(): void
    {
        $samples = new Samples();
        $full = $this->role('AttributeAuthorityDescriptor', 'AttributeService', self::ATTRIBUTE_AUTHORITY_TAIL);
        $role = AttributeAuthorityDescriptor::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($role->toXml(new \DOMDocument())));
        self::assertSame(
            ['https://authority.example.com/query', 'https://authority.example.com/query-2'],
            array_map(static fn(Endpoint $endpoint): string => $endpoint->location, $role->attributeServices),
        );
        self::assertSame(Binding::Uri, $role->assertionIdRequestServices[0]->binding);
        self::assertSame([NameIdFormat::Persistent, 'urn:example:nameid-format:custom'], $role->nameIdFormats);
        self::assertSame(['urn:oasis:names:tc:SAML:2.0:profiles:attribute:basic'], $role->attributeProfiles);
        self::assertSame('mail', $role->attributes[0]->name);
        $this->assertCommonMembers($role);
    }

    public function testAttributeAuthorityToXml(): void
    {
        $role = new AttributeAuthorityDescriptor(
            $this->services(),
            ...$this->commonMembers(),
            assertionIdRequestServices: [new Endpoint(Binding::Uri, 'https://authority.example.com/assertions')],
            nameIdFormats: [NameIdFormat::Persistent, 'urn:example:nameid-format:custom'],
            attributeProfiles: ['urn:oasis:names:tc:SAML:2.0:profiles:attribute:basic'],
            attributes: [new Attribute('mail')],
        );

        self::assertSame(
            $this->role('AttributeAuthorityDescriptor', 'AttributeService', self::ATTRIBUTE_AUTHORITY_TAIL),
            (new Samples())->serialize($role->toXml(new \DOMDocument())),
        );
    }

    public function testMinimalRolesRoundTrip(): void
    {
        $samples = new Samples();
        $services = [new Endpoint(Binding::Soap, 'https://authority.example.com/query')];
        $minimal = <<<'XML'
            <md:%1$s xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
              <md:%2$s
                Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
                Location="https://authority.example.com/query"/>
            </md:%1$s>
            XML;

        $authn = $samples->serialize((new AuthnAuthorityDescriptor($services))->toXml(new \DOMDocument()));
        $attribute = $samples->serialize((new AttributeAuthorityDescriptor($services))->toXml(new \DOMDocument()));
        $pdp = $samples->serialize((new PdpDescriptor($services))->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(\sprintf($minimal, 'AuthnAuthorityDescriptor', 'AuthnQueryService')), $authn);
        self::assertSame(
            $samples->compact(\sprintf($minimal, 'AttributeAuthorityDescriptor', 'AttributeService')),
            $attribute,
        );
        self::assertSame($samples->compact(\sprintf($minimal, 'PDPDescriptor', 'AuthzService')), $pdp);

        $readAuthn = AuthnAuthorityDescriptor::fromXml($samples->element($authn));
        $readAttribute = AttributeAuthorityDescriptor::fromXml($samples->element($attribute));
        $readPdp = PdpDescriptor::fromXml($samples->element($pdp));

        self::assertSame([], $readAuthn->assertionIdRequestServices);
        self::assertSame([], $readAuthn->nameIdFormats);
        self::assertSame([], $readAttribute->assertionIdRequestServices);
        self::assertSame([], $readAttribute->nameIdFormats);
        self::assertSame([], $readAttribute->attributeProfiles);
        self::assertSame([], $readAttribute->attributes);
        self::assertSame([], $readPdp->assertionIdRequestServices);
        self::assertSame([], $readPdp->nameIdFormats);
        self::assertNull($readPdp->id);
        self::assertNull($readPdp->errorUrl);
        self::assertSame([], $readPdp->extensions);
        self::assertNull($readPdp->organization);
        self::assertSame([], $readPdp->contactPersons);
        self::assertSame([], $readPdp->otherAttributes);
        self::assertSame([], $readPdp->keyDescriptors);
    }

    /**
     * @param \Closure(Element): AbstractRoleDescriptor $read
     */
    #[DataProvider('provideRolesRejectCases')]
    public function testRolesReject(\Closure $read, string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        $read((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{\Closure(Element): AbstractRoleDescriptor, string, string}>
     */
    public static function provideRolesRejectCases(): iterable
    {
        $readers = [
            'AuthnAuthorityDescriptor' => [AuthnAuthorityDescriptor::fromXml(...), 'AuthnQueryService'],
            'AttributeAuthorityDescriptor' => [AttributeAuthorityDescriptor::fromXml(...), 'AttributeService'],
            'PDPDescriptor' => [PdpDescriptor::fromXml(...), 'AuthzService'],
        ];

        foreach ($readers as $role => [$read, $service]) {
            yield \sprintf('%s: another element', $role) => [
                $read,
                '<md:SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>',
                \sprintf('Expected a <md:%s> element, got <md:SPSSODescriptor>.', $role),
            ];

            yield \sprintf('%s: no protocol', $role) => [
                $read,
                \sprintf('<md:%s/>', $role),
                \sprintf('Element <md:%s> is missing the required "protocolSupportEnumeration" attribute.', $role),
            ];

            yield \sprintf('%s: no service', $role) => [
                $read,
                \sprintf('<md:%s protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>', $role),
                \sprintf('Element <md:%s> must hold at least one <md:%s>.', $role, $service),
            ];

            yield \sprintf('%s: repeated organization', $role) => [
                $read,
                \sprintf(
                    '<md:%s protocolSupportEnumeration="urn:p"><md:Organization/><md:Organization/></md:%1$s>',
                    $role,
                ),
                \sprintf('Element <md:%s> has more than one <md:Organization> child.', $role),
            ];

            yield \sprintf('%s: repeated extensions', $role) => [
                $read,
                \sprintf('<md:%s protocolSupportEnumeration="urn:p"><md:Extensions/><md:Extensions/></md:%1$s>', $role),
                \sprintf('Element <md:%s> has more than one <md:Extensions> child.', $role),
            ];
        }
    }

    private function role(string $role, string $service, string $tail = ''): string
    {
        return (new Samples())->compact(\sprintf(
            self::ROLE,
            $role,
            (new Keys())->rsaCertificate()->toBase64(),
            $service,
            $tail,
        ));
    }

    /**
     * @return non-empty-list<Endpoint>
     */
    private function services(): array
    {
        return [
            new Endpoint(Binding::Soap, 'https://authority.example.com/query'),
            new Endpoint(Binding::Soap, 'https://authority.example.com/query-2'),
        ];
    }

    /**
     * @return array{
     *     keyDescriptors: list<KeyDescriptor>,
     *     id: string,
     *     validUntil: \DateTimeImmutable,
     *     cacheDuration: \DateInterval,
     *     errorUrl: string,
     *     extensions: list<Element>,
     *     organization: Organization,
     *     contactPersons: list<ContactPerson>,
     *     otherAttributes: array<string, string>,
     * }
     */
    private function commonMembers(): array
    {
        return [
            'keyDescriptors' => [new KeyDescriptor([(new Keys())->rsaCertificate()], KeyUse::Signing), new KeyDescriptor([])],
            'id' => '_role',
            'validUntil' => new \DateTimeImmutable('2027-01-01T00:00:00Z'),
            'cacheDuration' => new \DateInterval('PT6H'),
            'errorUrl' => 'https://authority.example.com/error',
            'extensions' => [(new Samples())->element('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>')],
            'organization' => new Organization(
                ['en' => 'Example'],
                ['en' => 'Example Inc.'],
                ['en' => 'https://example.com'],
            ),
            'contactPersons' => [new ContactPerson(ContactType::Technical)],
            'otherAttributes' => ['{urn:example:attr}Tier' => 'gold'],
        ];
    }

    private function assertCommonMembers(AbstractRoleDescriptor $role): void
    {
        self::assertSame('_role', $role->id);
        self::assertSame('2027-01-01T00:00:00+00:00', $role->validUntil?->format(\DATE_ATOM));
        self::assertSame(6, $role->cacheDuration?->h);
        self::assertSame(['urn:oasis:names:tc:SAML:2.0:protocol'], $role->protocolSupportEnumeration);
        self::assertSame('https://authority.example.com/error', $role->errorUrl);
        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $role->otherAttributes);
        self::assertSame('fast', $role->extensions[0]->text());
        self::assertSame(['en' => 'Example'], $role->organization?->names);
        self::assertSame(ContactType::Technical, $role->contactPersons[0]->type);
        self::assertSame(
            (new Keys())->rsaCertificate()->fingerprint(),
            $role->certificates(KeyUse::Signing)[0]->fingerprint(),
        );
        self::assertTrue($role->supportsProtocol());
    }
}

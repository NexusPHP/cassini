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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\AdditionalMetadataLocation;
use Nexus\Cassini\Metadata\AffiliationDescriptor;
use Nexus\Cassini\Metadata\AttributeAuthorityDescriptor;
use Nexus\Cassini\Metadata\AuthnAuthorityDescriptor;
use Nexus\Cassini\Metadata\ContactPerson;
use Nexus\Cassini\Metadata\ContactType;
use Nexus\Cassini\Metadata\Endpoint;
use Nexus\Cassini\Metadata\EntitiesDescriptor;
use Nexus\Cassini\Metadata\EntityDescriptor;
use Nexus\Cassini\Metadata\IdpSsoDescriptor;
use Nexus\Cassini\Metadata\IndexedEndpoint;
use Nexus\Cassini\Metadata\KeyDescriptor;
use Nexus\Cassini\Metadata\KeyUse;
use Nexus\Cassini\Metadata\Organization;
use Nexus\Cassini\Metadata\PdpDescriptor;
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
#[CoversClass(EntityDescriptor::class)]
#[CoversClass(EntitiesDescriptor::class)]
#[CoversClass(AffiliationDescriptor::class)]
#[CoversClass(AdditionalMetadataLocation::class)]
final class EntityDescriptorTest extends TestCase
{
    private const string ENTITY = <<<'XML'
        <md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          xmlns:ns8cf3cb13="urn:example:attr"
          entityID="https://both.example.com"
          ID="_entity-1"
          validUntil="2027-01-01T00:00:00Z"
          cacheDuration="P1D"
          ns8cf3cb13:Tier="gold">
          <md:Extensions>
            <ext:Scope xmlns:ext="urn:example:ext">example.com</ext:Scope>
          </md:Extensions>
          <md:RoleDescriptor
            xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
            xmlns:ext="urn:example:ext"
            xsi:type="ext:BrokerDescriptor"
            protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>
          <md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
            <md:SingleSignOnService
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"
              Location="https://both.example.com/sso"/>
          </md:IDPSSODescriptor>
          <md:SPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
            <md:AssertionConsumerService
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST"
              Location="https://both.example.com/acs"
              index="0"/>
          </md:SPSSODescriptor>
          <md:AuthnAuthorityDescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
            <md:AuthnQueryService
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
              Location="https://both.example.com/authn-query"/>
          </md:AuthnAuthorityDescriptor>
          <md:AttributeAuthorityDescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
            <md:AttributeService
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
              Location="https://both.example.com/attribute-query"/>
          </md:AttributeAuthorityDescriptor>
          <md:PDPDescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">
            <md:AuthzService
              Binding="urn:oasis:names:tc:SAML:2.0:bindings:SOAP"
              Location="https://both.example.com/authz-query"/>
          </md:PDPDescriptor>
          <md:Organization>
            <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
            <md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>
            <md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL>
          </md:Organization>
          <md:ContactPerson contactType="technical"/>
          <md:ContactPerson contactType="support"/>
          <md:AdditionalMetadataLocation namespace="urn:example:md">https://example.com/more</md:AdditionalMetadataLocation>
          <md:AdditionalMetadataLocation namespace="urn:example:other">https://example.com/other</md:AdditionalMetadataLocation>
        </md:EntityDescriptor>
        XML;
    private const string AFFILIATION = <<<'XML'
        <md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://owner.example.com">
          <md:AffiliationDescriptor
            xmlns:ns8cf3cb13="urn:example:attr"
            affiliationOwnerID="https://owner.example.com"
            ID="_affiliation-1"
            validUntil="2027-01-01T00:00:00Z"
            cacheDuration="P1D"
            ns8cf3cb13:Tier="gold">
            <md:Extensions>
              <ext:Scope xmlns:ext="urn:example:ext">example.com</ext:Scope>
            </md:Extensions>
            <md:AffiliateMember>https://first.example.com</md:AffiliateMember>
            <md:AffiliateMember>https://second.example.com</md:AffiliateMember>
            <md:KeyDescriptor use="signing">
              <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
                <ds:X509Data>
                  <ds:X509Certificate>%s</ds:X509Certificate>
                </ds:X509Data>
              </ds:KeyInfo>
            </md:KeyDescriptor>
          </md:AffiliationDescriptor>
          <md:Organization>
            <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
            <md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>
            <md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL>
          </md:Organization>
        </md:EntityDescriptor>
        XML;
    private const string ENTITIES = <<<'XML'
        <md:EntitiesDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
          ID="_federation-1"
          validUntil="2027-01-01T00:00:00Z"
          cacheDuration="PT1H"
          Name="https://federation.example.com">
          <md:Extensions>
            <ext:Publisher xmlns:ext="urn:example:ext">https://federation.example.com</ext:Publisher>
          </md:Extensions>
          <md:EntityDescriptor entityID="https://first.example.com"/>
          <md:EntityDescriptor entityID="https://second.example.com"/>
          <md:EntitiesDescriptor Name="nested">
            <md:EntityDescriptor entityID="https://third.example.com"/>
            <md:EntitiesDescriptor>
              <md:EntityDescriptor entityID="https://fourth.example.com"/>
            </md:EntitiesDescriptor>
          </md:EntitiesDescriptor>
          <md:EntitiesDescriptor>
            <md:EntityDescriptor entityID="https://fifth.example.com"/>
          </md:EntitiesDescriptor>
        </md:EntitiesDescriptor>
        XML;

    public function testEntityFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::ENTITY);
        $entity = EntityDescriptor::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($entity->toXml(new \DOMDocument())));
        self::assertSame('https://both.example.com', $entity->entityId);
        self::assertSame('_entity-1', $entity->id);
        self::assertSame('2027-01-01T00:00:00+00:00', $entity->validUntil?->format(\DATE_ATOM));
        self::assertSame(1, $entity->cacheDuration?->d);
        self::assertCount(1, $entity->idpSsoDescriptors);
        self::assertCount(1, $entity->spSsoDescriptors);
        self::assertSame(['en' => 'Example'], $entity->organization?->names);
        self::assertSame(
            [ContactType::Technical, ContactType::Support],
            array_map(static fn(ContactPerson $person): ContactType => $person->type, $entity->contactPersons),
        );
        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $entity->otherAttributes);
        self::assertSame('example.com', $entity->extensions[0]->text());
        self::assertCount(1, $entity->otherRoleDescriptors);
        self::assertSame('RoleDescriptor', $entity->otherRoleDescriptors[0]->node->localName);
        self::assertSame('https://both.example.com/authn-query', $entity->authnAuthorityDescriptors[0]->authnQueryServices[0]->location);
        self::assertSame('https://both.example.com/attribute-query', $entity->attributeAuthorityDescriptors[0]->attributeServices[0]->location);
        self::assertSame('https://both.example.com/authz-query', $entity->pdpDescriptors[0]->authzServices[0]->location);
        self::assertNull($entity->affiliationDescriptor);
        self::assertSame(
            [['https://example.com/more', 'urn:example:md'], ['https://example.com/other', 'urn:example:other']],
            array_map(
                static fn(AdditionalMetadataLocation $location): array => [$location->location, $location->namespace],
                $entity->additionalMetadataLocations,
            ),
        );
    }

    public function testEntityToXml(): void
    {
        $samples = new Samples();
        $entity = new EntityDescriptor(
            'https://both.example.com',
            [new IdpSsoDescriptor([new Endpoint(Binding::HttpRedirect, 'https://both.example.com/sso')])],
            [new SpSsoDescriptor([new IndexedEndpoint(0, Binding::HttpPost, 'https://both.example.com/acs')])],
            [new AuthnAuthorityDescriptor([new Endpoint(Binding::Soap, 'https://both.example.com/authn-query')])],
            [
                new AttributeAuthorityDescriptor([
                    new Endpoint(Binding::Soap, 'https://both.example.com/attribute-query'),
                ]),
            ],
            [new PdpDescriptor([new Endpoint(Binding::Soap, 'https://both.example.com/authz-query')])],
            [
                $samples->element(
                    '<md:RoleDescriptor xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:ext="urn:example:ext" xsi:type="ext:BrokerDescriptor" protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol"/>',
                ),
            ],
            null,
            new Organization(['en' => 'Example'], ['en' => 'Example Inc.'], ['en' => 'https://example.com']),
            [new ContactPerson(ContactType::Technical), new ContactPerson(ContactType::Support)],
            [
                new AdditionalMetadataLocation('https://example.com/more', 'urn:example:md'),
                new AdditionalMetadataLocation('https://example.com/other', 'urn:example:other'),
            ],
            '_entity-1',
            new \DateTimeImmutable('2027-01-01T00:00:00Z'),
            new \DateInterval('P1D'),
            [$samples->element('<ext:Scope xmlns:ext="urn:example:ext">example.com</ext:Scope>')],
            ['{urn:example:attr}Tier' => 'gold'],
        );

        self::assertSame($samples->compact(self::ENTITY), $samples->serialize($entity->toXml(new \DOMDocument())));
    }

    public function testEntityWithAnAffiliationFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(\sprintf(self::AFFILIATION, (new Keys())->rsaCertificate()->toBase64()));
        $entity = EntityDescriptor::fromXml($samples->element($full));
        $affiliation = $entity->affiliationDescriptor;

        self::assertSame($full, $samples->serialize($entity->toXml(new \DOMDocument())));
        self::assertNotNull($affiliation);
        self::assertSame('https://owner.example.com', $affiliation->affiliationOwnerId);
        self::assertSame(['https://first.example.com', 'https://second.example.com'], $affiliation->affiliateMembers);
        self::assertSame('_affiliation-1', $affiliation->id);
        self::assertSame('2027-01-01T00:00:00+00:00', $affiliation->validUntil?->format(\DATE_ATOM));
        self::assertSame(1, $affiliation->cacheDuration?->d);
        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $affiliation->otherAttributes);
        self::assertSame('example.com', $affiliation->extensions[0]->text());
        self::assertSame(
            (new Keys())->rsaCertificate()->fingerprint(),
            $affiliation->keyDescriptors[0]->certificates[0]->fingerprint(),
        );
    }

    public function testEntityWithAnAffiliationToXml(): void
    {
        $samples = new Samples();
        $entity = new EntityDescriptor(
            'https://owner.example.com',
            organization: new Organization(['en' => 'Example'], ['en' => 'Example Inc.'], ['en' => 'https://example.com']),
            affiliationDescriptor: new AffiliationDescriptor(
                'https://owner.example.com',
                ['https://first.example.com', 'https://second.example.com'],
                [new KeyDescriptor([(new Keys())->rsaCertificate()], KeyUse::Signing)],
                '_affiliation-1',
                new \DateTimeImmutable('2027-01-01T00:00:00Z'),
                new \DateInterval('P1D'),
                [$samples->element('<ext:Scope xmlns:ext="urn:example:ext">example.com</ext:Scope>')],
                ['{urn:example:attr}Tier' => 'gold'],
            ),
        );

        self::assertSame(
            $samples->compact(\sprintf(self::AFFILIATION, (new Keys())->rsaCertificate()->toBase64())),
            $samples->serialize($entity->toXml(new \DOMDocument())),
        );
    }

    public function testMinimalAffiliationRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new AffiliationDescriptor('urn:owner', ['urn:member']))->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <md:AffiliationDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" affiliationOwnerID="urn:owner">
              <md:AffiliateMember>urn:member</md:AffiliateMember>
            </md:AffiliationDescriptor>
            XML), $xml);

        $affiliation = AffiliationDescriptor::fromXml($samples->element($xml));

        self::assertSame([], $affiliation->keyDescriptors);
        self::assertNull($affiliation->id);
        self::assertNull($affiliation->validUntil);
        self::assertNull($affiliation->cacheDuration);
        self::assertSame([], $affiliation->extensions);
        self::assertSame([], $affiliation->otherAttributes);
    }

    public function testAffiliationKeepsAKeyWithoutACertificate(): void
    {
        $samples = new Samples();
        $affiliation = AffiliationDescriptor::fromXml($samples->element(<<<'XML'
            <md:AffiliationDescriptor affiliationOwnerID="urn:owner">
              <md:AffiliateMember>urn:member</md:AffiliateMember>
              <md:KeyDescriptor><ds:KeyInfo><ds:KeyName>name</ds:KeyName></ds:KeyInfo></md:KeyDescriptor>
            </md:AffiliationDescriptor>
            XML));

        self::assertCount(1, $affiliation->keyDescriptors);
        self::assertSame([], $affiliation->keyDescriptors[0]->certificates);
        self::assertStringContainsString(
            '<ds:KeyName>name</ds:KeyName>',
            $samples->serialize($affiliation->toXml(new \DOMDocument())),
        );
    }

    #[DataProvider('provideAffiliationRejectsCases')]
    public function testAffiliationRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        AffiliationDescriptor::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAffiliationRejectsCases(): iterable
    {
        yield 'wrong element' => [
            '<md:EntityDescriptor/>',
            'Expected a <md:AffiliationDescriptor> element, got <md:EntityDescriptor>.',
        ];

        yield 'no owner' => [
            '<md:AffiliationDescriptor><md:AffiliateMember>urn:member</md:AffiliateMember></md:AffiliationDescriptor>',
            'Element <md:AffiliationDescriptor> is missing the required "affiliationOwnerID" attribute.',
        ];

        yield 'no member' => [
            '<md:AffiliationDescriptor affiliationOwnerID="urn:owner"/>',
            'Element <md:AffiliationDescriptor> must hold at least one <md:AffiliateMember>.',
        ];

        yield 'blank member' => [
            '<md:AffiliationDescriptor affiliationOwnerID="urn:owner"><md:AffiliateMember/></md:AffiliationDescriptor>',
            'Element <md:AffiliateMember> must not be empty.',
        ];

        yield 'repeated extensions' => [
            <<<'XML'
                <md:AffiliationDescriptor affiliationOwnerID="urn:owner">
                  <md:Extensions/>
                  <md:Extensions/>
                  <md:AffiliateMember>urn:member</md:AffiliateMember>
                </md:AffiliationDescriptor>
                XML,
            'Element <md:AffiliationDescriptor> has more than one <md:Extensions> child.',
        ];
    }

    public function testMinimalEntityRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new EntityDescriptor('https://sp.example.com'))->toXml(new \DOMDocument()));

        self::assertSame(
            '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" entityID="https://sp.example.com"/>',
            $xml,
        );

        $read = EntityDescriptor::fromXml($samples->element($xml));

        self::assertSame([], $read->idpSsoDescriptors);
        self::assertSame([], $read->spSsoDescriptors);
        self::assertNull($read->organization);
        self::assertSame([], $read->contactPersons);
        self::assertNull($read->id);
        self::assertNull($read->validUntil);
        self::assertNull($read->cacheDuration);
        self::assertSame([], $read->extensions);
        self::assertSame([], $read->authnAuthorityDescriptors);
        self::assertSame([], $read->attributeAuthorityDescriptors);
        self::assertSame([], $read->pdpDescriptors);
        self::assertSame([], $read->otherRoleDescriptors);
        self::assertNull($read->affiliationDescriptor);
        self::assertSame([], $read->additionalMetadataLocations);
        self::assertSame([], $read->otherAttributes);
    }

    public function testEntityIgnoresElementsWithoutAModel(): void
    {
        $entity = EntityDescriptor::fromXml((new Samples())->element(<<<'XML'
            <md:EntityDescriptor entityID="https://sp.example.com">
              <ds:Signature/>
              <md:Unknown/>
            </md:EntityDescriptor>
            XML));

        self::assertSame('https://sp.example.com', $entity->entityId);
        self::assertSame([], $entity->extensions);
        self::assertSame([], $entity->otherRoleDescriptors);
    }

    #[DataProvider('provideEntityRejectsCases')]
    public function testEntityRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        EntityDescriptor::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEntityRejectsCases(): iterable
    {
        yield 'wrong element' => [
            '<md:EntitiesDescriptor/>',
            'Expected a <md:EntityDescriptor> element, got <md:EntitiesDescriptor>.',
        ];

        yield 'missing identifier' => [
            '<md:EntityDescriptor/>',
            'Element <md:EntityDescriptor> is missing the required "entityID" attribute.',
        ];

        yield 'repeated organization' => [
            '<md:EntityDescriptor entityID="e"><md:Organization/><md:Organization/></md:EntityDescriptor>',
            'Element <md:EntityDescriptor> has more than one <md:Organization> child.',
        ];

        yield 'repeated extensions' => [
            '<md:EntityDescriptor entityID="e"><md:Extensions/><md:Extensions/></md:EntityDescriptor>',
            'Element <md:EntityDescriptor> has more than one <md:Extensions> child.',
        ];

        yield 'repeated affiliation' => [
            <<<'XML'
                <md:EntityDescriptor entityID="e">
                  <md:AffiliationDescriptor affiliationOwnerID="e">
                    <md:AffiliateMember>urn:a</md:AffiliateMember>
                  </md:AffiliationDescriptor>
                  <md:AffiliationDescriptor affiliationOwnerID="e">
                    <md:AffiliateMember>urn:b</md:AffiliateMember>
                  </md:AffiliationDescriptor>
                </md:EntityDescriptor>
                XML,
            'Element <md:EntityDescriptor> has more than one <md:AffiliationDescriptor> child.',
        ];

        yield 'more metadata without a namespace' => [
            '<md:EntityDescriptor entityID="e"><md:AdditionalMetadataLocation>https://e/md</md:AdditionalMetadataLocation></md:EntityDescriptor>',
            'Element <md:AdditionalMetadataLocation> is missing the required "namespace" attribute.',
        ];

        yield 'more metadata without a location' => [
            '<md:EntityDescriptor entityID="e"><md:AdditionalMetadataLocation namespace="urn:e"/></md:EntityDescriptor>',
            'Element <md:AdditionalMetadataLocation> must not be empty.',
        ];

        yield 'invalid validity' => [
            '<md:EntityDescriptor entityID="e" validUntil="tomorrow"/>',
            'Attribute "validUntil" of <md:EntityDescriptor> is not a valid UTC dateTime.',
        ];

        yield 'invalid cache duration' => [
            '<md:EntityDescriptor entityID="e" cacheDuration="1 hour"/>',
            'Attribute "cacheDuration" of <md:EntityDescriptor> is not a valid duration.',
        ];
    }

    public function testEntityAcceptsTheCacheDurationThatOpenSamlWrites(): void
    {
        $entity = EntityDescriptor::fromXml((new Samples())->element(
            '<md:EntityDescriptor entityID="e" cacheDuration="P0Y0M0DT6H0M0.000S"/>',
        ));

        self::assertSame(6, $entity->cacheDuration?->h);
    }

    #[DataProvider('provideEntityLookupRejectsADuplicatedIdentifierCases')]
    public function testEntityLookupRejectsADuplicatedIdentifier(string $xml): void
    {
        $federation = EntitiesDescriptor::fromXml((new Samples())->element($xml));

        self::assertSame('https://once.example.com', $federation->entity('https://once.example.com')?->entityId);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Entity "https://twice.example.com" occurs more than once in the group.');

        $federation->entity('https://twice.example.com');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEntityLookupRejectsADuplicatedIdentifierCases(): iterable
    {
        yield 'in the same group' => [<<<'XML'
            <md:EntitiesDescriptor>
              <md:EntityDescriptor entityID="https://twice.example.com"/>
              <md:EntityDescriptor entityID="https://once.example.com"/>
              <md:EntityDescriptor entityID="https://twice.example.com"/>
            </md:EntitiesDescriptor>
            XML];

        yield 'in a nested group that comes first' => [<<<'XML'
            <md:EntitiesDescriptor>
              <md:EntitiesDescriptor>
                <md:EntityDescriptor entityID="https://twice.example.com"/>
              </md:EntitiesDescriptor>
              <md:EntityDescriptor entityID="https://once.example.com"/>
              <md:EntityDescriptor entityID="https://twice.example.com"/>
            </md:EntitiesDescriptor>
            XML];

        yield 'in two nested groups' => [<<<'XML'
            <md:EntitiesDescriptor>
              <md:EntitiesDescriptor>
                <md:EntityDescriptor entityID="https://twice.example.com"/>
              </md:EntitiesDescriptor>
              <md:EntitiesDescriptor>
                <md:EntityDescriptor entityID="https://once.example.com"/>
                <md:EntitiesDescriptor>
                  <md:EntityDescriptor entityID="https://twice.example.com"/>
                </md:EntitiesDescriptor>
              </md:EntitiesDescriptor>
            </md:EntitiesDescriptor>
            XML];
    }

    public function testEntitiesFromXml(): void
    {
        $samples = new Samples();
        $full = $samples->compact(self::ENTITIES);
        $federation = EntitiesDescriptor::fromXml($samples->element($full));

        self::assertSame($full, $samples->serialize($federation->toXml(new \DOMDocument())));
        self::assertSame('https://federation.example.com', $federation->name);
        self::assertSame('_federation-1', $federation->id);
        self::assertSame('2027-01-01T00:00:00+00:00', $federation->validUntil?->format(\DATE_ATOM));
        self::assertSame(1, $federation->cacheDuration?->h);
        self::assertCount(2, $federation->entities);
        self::assertCount(2, $federation->groups);
        self::assertSame('nested', $federation->groups[0]->name);
        self::assertNull($federation->groups[1]->name);
        self::assertSame('https://federation.example.com', $federation->extensions[0]->text());
        self::assertSame([], $federation->groups[0]->extensions);
    }

    public function testEntitiesToXml(): void
    {
        $samples = new Samples();
        $federation = new EntitiesDescriptor(
            [new EntityDescriptor('https://first.example.com'), new EntityDescriptor('https://second.example.com')],
            [
                new EntitiesDescriptor(
                    [new EntityDescriptor('https://third.example.com')],
                    [new EntitiesDescriptor([new EntityDescriptor('https://fourth.example.com')])],
                    'nested',
                ),
                new EntitiesDescriptor([new EntityDescriptor('https://fifth.example.com')]),
            ],
            'https://federation.example.com',
            '_federation-1',
            new \DateTimeImmutable('2027-01-01T00:00:00Z'),
            new \DateInterval('PT1H'),
            [
                $samples->element(
                    '<ext:Publisher xmlns:ext="urn:example:ext">https://federation.example.com</ext:Publisher>',
                ),
            ],
        );

        self::assertSame(
            $samples->compact(self::ENTITIES),
            $samples->serialize($federation->toXml(new \DOMDocument())),
        );
    }

    #[DataProvider('provideEntityLookupSearchesNestedGroupsCases')]
    public function testEntityLookupSearchesNestedGroups(string $entityId, bool $found): void
    {
        $samples = new Samples();
        $federation = EntitiesDescriptor::fromXml($samples->element($samples->compact(self::ENTITIES)));

        self::assertSame($found ? $entityId : null, $federation->entity($entityId)?->entityId);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideEntityLookupSearchesNestedGroupsCases(): iterable
    {
        yield 'first of the group' => ['https://first.example.com', true];

        yield 'second of the group' => ['https://second.example.com', true];

        yield 'nested one level' => ['https://third.example.com', true];

        yield 'nested two levels' => ['https://fourth.example.com', true];

        yield 'in a later group' => ['https://fifth.example.com', true];

        yield 'unknown' => ['https://unknown.example.com', false];
    }

    public function testEmptyGroupRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new EntitiesDescriptor())->toXml(new \DOMDocument()));

        self::assertSame('<md:EntitiesDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"/>', $xml);

        $read = EntitiesDescriptor::fromXml($samples->element($xml));

        self::assertSame([], $read->entities);
        self::assertSame([], $read->groups);
        self::assertNull($read->name);
        self::assertNull($read->id);
        self::assertNull($read->validUntil);
        self::assertNull($read->cacheDuration);
        self::assertNull($read->entity('https://first.example.com'));
    }

    public function testEntitiesRejectsAnotherElement(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <md:EntitiesDescriptor> element, got <md:EntityDescriptor>.');

        EntitiesDescriptor::fromXml((new Samples())->element('<md:EntityDescriptor entityID="e"/>'));
    }

    public function testEntitiesRejectsRepeatedExtensions(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <md:EntitiesDescriptor> has more than one <md:Extensions> child.');

        EntitiesDescriptor::fromXml((new Samples())->element(
            '<md:EntitiesDescriptor><md:Extensions/><md:Extensions/></md:EntitiesDescriptor>',
        ));
    }
}

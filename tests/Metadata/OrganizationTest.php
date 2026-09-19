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
use Nexus\Cassini\Metadata\ContactPerson;
use Nexus\Cassini\Metadata\ContactType;
use Nexus\Cassini\Metadata\Organization;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Organization::class)]
#[CoversClass(ContactPerson::class)]
final class OrganizationTest extends TestCase
{
    private const string ORGANIZATION = <<<'XML'
        <md:Organization xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata">
          <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
          <md:OrganizationName xml:lang="fr">Exemple</md:OrganizationName>
          <md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>
          <md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL>
        </md:Organization>
        XML;
    private const string CONTACT = <<<'XML'
        <md:ContactPerson xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" contactType="technical">
          <md:Company>Example Inc.</md:Company>
          <md:GivenName>Scott</md:GivenName>
          <md:SurName>Cantor</md:SurName>
          <md:EmailAddress>mailto:scott@example.org</md:EmailAddress>
          <md:EmailAddress>mailto:support@example.org</md:EmailAddress>
          <md:TelephoneNumber>+1 555 0100</md:TelephoneNumber>
        </md:ContactPerson>
        XML;

    public function testOrganizationFromXml(): void
    {
        $samples = new Samples();
        $organization = Organization::fromXml($samples->element($samples->compact(self::ORGANIZATION)));

        self::assertSame(['en' => 'Example', 'fr' => 'Exemple'], $organization->names);
        self::assertSame(['en' => 'Example Inc.'], $organization->displayNames);
        self::assertSame(['en' => 'https://example.com'], $organization->urls);
    }

    public function testOrganizationToXml(): void
    {
        $samples = new Samples();
        $organization = new Organization(
            ['en' => 'Example', 'fr' => 'Exemple'],
            ['en' => 'Example Inc.'],
            ['en' => 'https://example.com'],
        );

        self::assertSame(
            $samples->compact(self::ORGANIZATION),
            $samples->serialize($organization->toXml(new \DOMDocument())),
        );
    }

    public function testContactFromXml(): void
    {
        $samples = new Samples();
        $contact = ContactPerson::fromXml($samples->element($samples->compact(self::CONTACT)));

        self::assertSame(ContactType::Technical, $contact->type);
        self::assertSame('Example Inc.', $contact->company);
        self::assertSame('Scott', $contact->givenName);
        self::assertSame('Cantor', $contact->surName);
        self::assertSame(['mailto:scott@example.org', 'mailto:support@example.org'], $contact->emailAddresses);
        self::assertSame(['+1 555 0100'], $contact->telephoneNumbers);
    }

    public function testContactToXml(): void
    {
        $samples = new Samples();
        $contact = new ContactPerson(
            ContactType::Technical,
            'Example Inc.',
            'Scott',
            'Cantor',
            ['mailto:scott@example.org', 'mailto:support@example.org'],
            ['+1 555 0100'],
        );

        self::assertSame($samples->compact(self::CONTACT), $samples->serialize($contact->toXml(new \DOMDocument())));
    }

    public function testExtensionsAndAttributesOfOtherNamespacesRoundTrip(): void
    {
        $samples = new Samples();
        $organization = $samples->compact(<<<'XML'
            <md:Organization xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" xmlns:ns8cf3cb13="urn:example:attr" ns8cf3cb13:Tier="gold">
              <md:Extensions>
                <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
              </md:Extensions>
              <md:OrganizationName xml:lang="en">Example</md:OrganizationName>
              <md:OrganizationDisplayName xml:lang="en">Example Inc.</md:OrganizationDisplayName>
              <md:OrganizationURL xml:lang="en">https://example.com</md:OrganizationURL>
            </md:Organization>
            XML);
        $contact = $samples->compact(<<<'XML'
            <md:ContactPerson
              xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              xmlns:ns8cf3cb13="urn:example:attr"
              contactType="other"
              ns8cf3cb13:Tier="gold">
              <md:Extensions>
                <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
              </md:Extensions>
              <md:Company>Example Inc.</md:Company>
            </md:ContactPerson>
            XML);

        $readOrganization = Organization::fromXml($samples->element($organization));
        $readContact = ContactPerson::fromXml($samples->element($contact));

        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $readOrganization->otherAttributes);
        self::assertSame(['{urn:example:attr}Tier' => 'gold'], $readContact->otherAttributes);
        self::assertSame('fast', $readOrganization->extensions[0]->text());
        self::assertSame('fast', $readContact->extensions[0]->text());
        self::assertSame($organization, $samples->serialize($readOrganization->toXml(new \DOMDocument())));
        self::assertSame($contact, $samples->serialize($readContact->toXml(new \DOMDocument())));

        $plain = Organization::fromXml($samples->element($samples->compact(self::ORGANIZATION)));

        self::assertSame([], $plain->extensions);
        self::assertSame([], $plain->otherAttributes);
    }

    public function testMinimalContactRoundTrips(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new ContactPerson(ContactType::Support))->toXml(new \DOMDocument()));

        self::assertSame(
            '<md:ContactPerson xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" contactType="support"/>',
            $xml,
        );

        $read = ContactPerson::fromXml($samples->element($xml));

        self::assertSame(ContactType::Support, $read->type);
        self::assertNull($read->company);
        self::assertNull($read->givenName);
        self::assertNull($read->surName);
        self::assertSame([], $read->emailAddresses);
        self::assertSame([], $read->telephoneNumbers);
        self::assertSame([], $read->extensions);
        self::assertSame([], $read->otherAttributes);
    }

    public function testOrganizationRejectsRepeatedExtensions(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <md:Organization> has more than one <md:Extensions> child.');

        Organization::fromXml((new Samples())->element('<md:Organization><md:Extensions/><md:Extensions/></md:Organization>'));
    }

    #[DataProvider('provideContactRejectsCases')]
    public function testContactRejects(string $xml, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        ContactPerson::fromXml((new Samples())->element($xml));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideContactRejectsCases(): iterable
    {
        yield 'repeated extensions' => [
            '<md:ContactPerson contactType="other"><md:Extensions/><md:Extensions/></md:ContactPerson>',
            'Element <md:ContactPerson> has more than one <md:Extensions> child.',
        ];

        yield 'missing type' => [
            '<md:ContactPerson/>',
            'Element <md:ContactPerson> is missing the required "contactType" attribute.',
        ];

        yield 'unknown type' => [
            '<md:ContactPerson contactType="owner"/>',
            'Contact type "owner" is not defined by SAML 2.0.',
        ];

        yield 'repeated company' => [
            '<md:ContactPerson contactType="other"><md:Company>a</md:Company><md:Company>b</md:Company></md:ContactPerson>',
            'Element <md:ContactPerson> has more than one <md:Company> child.',
        ];

        yield 'repeated given name' => [
            '<md:ContactPerson contactType="other"><md:GivenName>a</md:GivenName><md:GivenName>b</md:GivenName></md:ContactPerson>',
            'Element <md:ContactPerson> has more than one <md:GivenName> child.',
        ];

        yield 'repeated surname' => [
            '<md:ContactPerson contactType="other"><md:SurName>a</md:SurName><md:SurName>b</md:SurName></md:ContactPerson>',
            'Element <md:ContactPerson> has more than one <md:SurName> child.',
        ];
    }

    public function testBlankInformationalTextIsKept(): void
    {
        $samples = new Samples();
        $contact = ContactPerson::fromXml($samples->element(<<<'XML'
            <md:ContactPerson contactType="other">
              <md:Company/>
              <md:GivenName/>
              <md:SurName/>
              <md:EmailAddress/>
              <md:TelephoneNumber/>
            </md:ContactPerson>
            XML));
        $organization = Organization::fromXml($samples->element(<<<'XML'
            <md:Organization>
              <md:OrganizationName xml:lang="en"/>
              <md:OrganizationDisplayName xml:lang="en"/>
              <md:OrganizationURL xml:lang="en"/>
            </md:Organization>
            XML));

        self::assertSame('', $contact->company);
        self::assertSame('', $contact->givenName);
        self::assertSame('', $contact->surName);
        self::assertSame([''], $contact->emailAddresses);
        self::assertSame([''], $contact->telephoneNumbers);
        self::assertSame(['en' => ''], $organization->names);
        self::assertSame(['en' => ''], $organization->displayNames);
        self::assertSame(['en' => ''], $organization->urls);
    }
}

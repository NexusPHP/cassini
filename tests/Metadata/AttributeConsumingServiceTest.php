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
use Nexus\Cassini\Assertion\AttributeNameFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\AttributeConsumingService;
use Nexus\Cassini\Metadata\RequestedAttribute;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AttributeConsumingService::class)]
#[CoversClass(RequestedAttribute::class)]
final class AttributeConsumingServiceTest extends TestCase
{
    private const string FULL = <<<'XML'
        <md:AttributeConsumingService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" index="1" isDefault="true">
          <md:ServiceName xml:lang="en">Portal</md:ServiceName>
          <md:ServiceName xml:lang="fr">Portail</md:ServiceName>
          <md:ServiceDescription xml:lang="en">The staff portal</md:ServiceDescription>
          <md:RequestedAttribute
            Name="urn:oid:0.9.2342.19200300.100.1.3"
            NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri"
            FriendlyName="mail"
            isRequired="true"/>
          <md:RequestedAttribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Name="role" isRequired="false">
            <saml:AttributeValue xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">staff</saml:AttributeValue>
            <saml:AttributeValue xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">admin</saml:AttributeValue>
          </md:RequestedAttribute>
          <md:RequestedAttribute Name="nickname"/>
        </md:AttributeConsumingService>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $service = AttributeConsumingService::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertSame(1, $service->index);
        self::assertTrue($service->isDefault);
        self::assertSame(['en' => 'Portal', 'fr' => 'Portail'], $service->names);
        self::assertSame(['en' => 'The staff portal'], $service->descriptions);
        self::assertCount(3, $service->requestedAttributes);

        [$mail, $role, $nickname] = $service->requestedAttributes;

        self::assertSame('urn:oid:0.9.2342.19200300.100.1.3', $mail->attribute->name);
        self::assertSame(AttributeNameFormat::Uri, $mail->attribute->nameFormat);
        self::assertSame('mail', $mail->attribute->friendlyName);
        self::assertTrue($mail->isRequired);
        self::assertSame(['staff', 'admin'], $role->attribute->values);
        self::assertFalse($role->isRequired);
        self::assertNull($nickname->isRequired);
    }

    public function testToXml(): void
    {
        $samples = new Samples();
        $service = new AttributeConsumingService(
            1,
            ['en' => 'Portal', 'fr' => 'Portail'],
            [
                new RequestedAttribute(
                    new Attribute('urn:oid:0.9.2342.19200300.100.1.3', [], AttributeNameFormat::Uri, 'mail'),
                    true,
                ),
                new RequestedAttribute(new Attribute('role', ['staff', 'admin']), false),
                new RequestedAttribute(new Attribute('nickname')),
            ],
            true,
            ['en' => 'The staff portal'],
        );

        self::assertSame($samples->compact(self::FULL), $samples->serialize($service->toXml(new \DOMDocument())));
    }

    public function testRequestedAttributeKeepsAttributesOfOtherNamespaces(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <md:RequestedAttribute
              xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"
              xmlns:ns0="urn:oasis:names:tc:SAML:2.0:profiles:attribute:X500"
              Name="urn:oid:2.5.4.42"
              NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri"
              FriendlyName="givenName"
              ns0:Encoding="LDAP"
              isRequired="false">
              <saml:AttributeValue xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">Scott</saml:AttributeValue>
            </md:RequestedAttribute>
            XML);
        $requested = RequestedAttribute::fromXml($samples->element($xml));

        self::assertFalse($requested->isRequired);
        self::assertSame('givenName', $requested->attribute->friendlyName);
        self::assertSame(
            ['{urn:oasis:names:tc:SAML:2.0:profiles:attribute:X500}Encoding' => 'LDAP'],
            $requested->attribute->otherAttributes,
        );
        self::assertSame($xml, $samples->serialize($requested->toXml(new \DOMDocument())));
    }

    public function testMinimalServiceRoundTrips(): void
    {
        $samples = new Samples();
        $service = new AttributeConsumingService(0, ['en' => 'Portal'], [new RequestedAttribute(new Attribute('mail'))]);
        $xml = $samples->serialize($service->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <md:AttributeConsumingService xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" index="0">
              <md:ServiceName xml:lang="en">Portal</md:ServiceName>
              <md:RequestedAttribute Name="mail"/>
            </md:AttributeConsumingService>
            XML), $xml);

        $read = AttributeConsumingService::fromXml($samples->element($xml));

        self::assertSame(0, $read->index);
        self::assertNull($read->isDefault);
        self::assertSame([], $read->descriptions);
    }

    public function testRequiresIndex(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <md:AttributeConsumingService> is missing the required "index" attribute.');

        AttributeConsumingService::fromXml((new Samples())->element('<md:AttributeConsumingService/>'));
    }

    public function testRequestedAttributeRequiresName(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <md:RequestedAttribute> is missing the required "Name" attribute.');

        RequestedAttribute::fromXml((new Samples())->element('<md:RequestedAttribute isRequired="true"/>'));
    }
}

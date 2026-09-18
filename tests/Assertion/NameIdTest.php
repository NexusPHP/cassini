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

use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(NameId::class)]
final class NameIdTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:NameID xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
          NameQualifier="https://idp.example.com"
          SPNameQualifier="https://sp.example.com"
          Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent"
          SPProvidedID="local-7">a&amp;b</saml:NameID>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $nameId = NameId::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertSame('a&b', $nameId->value);
        self::assertSame(NameIdFormat::Persistent, $nameId->format);
        self::assertSame('https://idp.example.com', $nameId->nameQualifier);
        self::assertSame('https://sp.example.com', $nameId->spNameQualifier);
        self::assertSame('local-7', $nameId->spProvidedId);
    }

    public function testToXml(): void
    {
        $samples = new Samples();
        $nameId = new NameId(
            'a&b',
            NameIdFormat::Persistent,
            'https://idp.example.com',
            'https://sp.example.com',
            'local-7',
        );

        self::assertSame($samples->compact(self::FULL), $samples->serialize($nameId->toXml(new \DOMDocument())));
    }

    public function testBareValueRoundTripsAsIssuer(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new NameId('https://idp.example.com'))->toXml(new \DOMDocument(), 'Issuer'));

        self::assertSame('<saml:Issuer xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">https://idp.example.com</saml:Issuer>', $xml);

        $read = NameId::fromXml($samples->element($xml));

        self::assertSame('https://idp.example.com', $read->value);
        self::assertNull($read->format);
        self::assertNull($read->nameQualifier);
        self::assertNull($read->spNameQualifier);
        self::assertNull($read->spProvidedId);
    }

    public function testUnknownFormatIsKeptAsString(): void
    {
        $samples = new Samples();
        $nameId = NameId::fromXml($samples->element('<saml:NameID Format="urn:example:custom">x</saml:NameID>'));

        self::assertSame('urn:example:custom', $nameId->format);
        self::assertSame(
            '<saml:NameID xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Format="urn:example:custom">x</saml:NameID>',
            $samples->serialize($nameId->toXml(new \DOMDocument())),
        );
    }

    public function testValueKeepsItsWhiteSpace(): void
    {
        self::assertSame(' scott ', NameId::fromXml((new Samples())->element('<saml:NameID> scott </saml:NameID>'))->value);
    }

    public function testFromXmlRejectsABlankValue(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:NameID> must not be empty.');

        NameId::fromXml((new Samples())->element('<saml:NameID>  </saml:NameID>'));
    }

    public function testFromXmlRejectsChildElements(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:NameID> must contain only text.');

        NameId::fromXml((new Samples())->element('<saml:NameID>admin<saml:Evil/>@example.com</saml:NameID>'));
    }
}

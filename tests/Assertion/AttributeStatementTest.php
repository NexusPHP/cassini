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

use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\AttributeNameFormat;
use Nexus\Cassini\Assertion\AttributeStatement;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AttributeStatement::class)]
#[CoversClass(Attribute::class)]
final class AttributeStatementTest extends TestCase
{
    private const string FULL = <<<'XML'
        <saml:AttributeStatement xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
          <saml:Attribute
            Name="urn:oid:0.9.2342.19200300.100.1.3"
            NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri"
            FriendlyName="mail">
            <saml:AttributeValue>scott@example.org</saml:AttributeValue>
            <saml:AttributeValue>a&amp;b</saml:AttributeValue>
          </saml:Attribute>
          <saml:Attribute Name="groups"/>
        </saml:AttributeStatement>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $statement = AttributeStatement::fromXml($samples->element($samples->compact(self::FULL)));

        self::assertCount(2, $statement->attributes);

        [$mail, $groups] = $statement->attributes;

        self::assertSame('urn:oid:0.9.2342.19200300.100.1.3', $mail->name);
        self::assertSame(AttributeNameFormat::Uri, $mail->nameFormat);
        self::assertSame('mail', $mail->friendlyName);
        self::assertSame(['scott@example.org', 'a&b'], $mail->values);
        self::assertSame('groups', $groups->name);
        self::assertSame([], $groups->values);
        self::assertNull($groups->nameFormat);
        self::assertNull($groups->friendlyName);
    }

    public function testToXml(): void
    {
        $statement = new AttributeStatement([
            new Attribute(
                'urn:oid:0.9.2342.19200300.100.1.3',
                ['scott@example.org', 'a&b'],
                AttributeNameFormat::Uri,
                'mail',
            ),
            new Attribute('groups'),
        ]);
        $samples = new Samples();

        self::assertSame(
            $samples->compact(self::FULL),
            $samples->serialize($statement->toXml(new \DOMDocument())),
        );
    }

    public function testNilValuesRoundTrip(): void
    {
        $samples = new Samples();
        $attribute = new Attribute('nickname', [null, ''], 'urn:example:format');
        $xml = $samples->serialize($attribute->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              Name="nickname" NameFormat="urn:example:format">
              <saml:AttributeValue xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:nil="true"/>
              <saml:AttributeValue/>
            </saml:Attribute>
            XML), $xml);

        $read = Attribute::fromXml($samples->element($xml));

        self::assertSame([null, ''], $read->values);
        self::assertSame('urn:example:format', $read->nameFormat);
    }

    public function testNilAcceptsTheNumericLexicalForm(): void
    {
        $attribute = Attribute::fromXml((new Samples())->element(<<<'XML'
            <saml:Attribute Name="n">
              <saml:AttributeValue xsi:nil="1"/>
              <saml:AttributeValue xsi:nil="false">kept</saml:AttributeValue>
              <saml:AttributeValue nil="true">unqualified</saml:AttributeValue>
            </saml:Attribute>
            XML));

        self::assertSame([null, 'kept', 'unqualified'], $attribute->values);
    }

    public function testStructuredValueIsKeptAsElement(): void
    {
        $samples = new Samples();
        $attribute = Attribute::fromXml($samples->element($samples->compact(<<<'XML'
            <saml:Attribute Name="urn:oid:1.3.6.1.4.1.5923.1.1.1.10">
              <saml:AttributeValue>
                <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">opaque</saml:NameID>
              </saml:AttributeValue>
              <saml:AttributeValue>plain</saml:AttributeValue>
            </saml:Attribute>
            XML)));

        self::assertCount(2, $attribute->values);
        self::assertSame('plain', $attribute->values[1]);

        $value = $attribute->values[0];

        self::assertInstanceOf(Element::class, $value);
        self::assertTrue($value->is(XmlNamespace::Assertion, 'AttributeValue'));
        self::assertSame('opaque', $value->requireChild(XmlNamespace::Assertion, 'NameID')->text());

        $document = new \DOMDocument();
        $written = $attribute->toXml($document);

        self::assertSame($document, $written->firstChild?->ownerDocument);
        self::assertSame($samples->compact(<<<'XML'
            <saml:Attribute xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" Name="urn:oid:1.3.6.1.4.1.5923.1.1.1.10">
              <saml:AttributeValue>
                <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">opaque</saml:NameID>
              </saml:AttributeValue>
              <saml:AttributeValue>plain</saml:AttributeValue>
            </saml:Attribute>
            XML), $samples->serialize($written));
    }

    public function testAttributesOfOtherNamespacesRoundTrip(): void
    {
        $samples = new Samples();
        $xml = $samples->compact(<<<'XML'
            <saml:Attribute
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              xmlns:nsc7d232a4="urn:oasis:names:tc:SAML:2.0:profiles:attribute:X500"
              Name="urn:oid:2.5.4.42"
              nsc7d232a4:Encoding="LDAP">
              <saml:AttributeValue>Scott</saml:AttributeValue>
            </saml:Attribute>
            XML);
        $attribute = Attribute::fromXml($samples->element($xml));

        self::assertSame(
            ['{urn:oasis:names:tc:SAML:2.0:profiles:attribute:X500}Encoding' => 'LDAP'],
            $attribute->otherAttributes,
        );
        self::assertSame($xml, $samples->serialize($attribute->toXml(new \DOMDocument())));
        self::assertSame([], (new Attribute('mail'))->otherAttributes);
    }

    public function testTextValueKeepsItsWhiteSpace(): void
    {
        $attribute = Attribute::fromXml((new Samples())->element('<saml:Attribute Name="n"><saml:AttributeValue> padded </saml:AttributeValue></saml:Attribute>'));

        self::assertSame([' padded '], $attribute->values);
    }

    public function testStructuredValueKeepsTheNamespacesOfItsTypeNames(): void
    {
        $samples = new Samples();
        $statement = AttributeStatement::fromXml($samples->element(<<<'XML'
            <saml:AttributeStatement
              xmlns:outer="urn:example:outer"
              xmlns:second="urn:example:second"
              xmlns:unused="urn:example:unused">
              <saml:Attribute Name="address">
                <saml:AttributeValue xsi:type="outer:Address">
                  <saml:NameID xsi:type="plain">x</saml:NameID>
                  <saml:NameID xsi:type="unbound:T">y</saml:NameID>
                  <saml:NameID xsi:type="second:Line">Main</saml:NameID>
                </saml:AttributeValue>
              </saml:Attribute>
            </saml:AttributeStatement>
            XML));

        $xml = $samples->serialize($statement->attributes[0]->toXml(new \DOMDocument()));

        self::assertStringContainsString('xmlns:outer="urn:example:outer"', $xml);
        self::assertStringContainsString('xmlns:second="urn:example:second"', $xml);
        self::assertStringNotContainsString('xmlns:unused', $xml);
        self::assertStringNotContainsString('xmlns:unbound', $xml);
        self::assertStringNotContainsString('xmlns:plain', $xml);

        $value = Attribute::fromXml($samples->element($xml))->values[0];

        self::assertInstanceOf(Element::class, $value);
        self::assertSame('urn:example:outer', $value->node->lookupNamespaceURI('outer'));
        self::assertNull($value->node->lookupNamespaceURI('second'));
        self::assertSame('urn:example:second', $value->childElements()[2]->node->lookupNamespaceURI('second'));
    }

    public function testAttributeRequiresName(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Attribute> is missing the required "Name" attribute.');

        Attribute::fromXml((new Samples())->element('<saml:Attribute/>'));
    }

    public function testRejectsEncryptedAttribute(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <saml:EncryptedAttribute> of <saml:AttributeStatement> must be decrypted first.');

        AttributeStatement::fromXml((new Samples())->element('<saml:AttributeStatement><saml:EncryptedAttribute/></saml:AttributeStatement>'));
    }

    public function testRejectsAStatementWithoutAnAttribute(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:AttributeStatement> must hold at least one <saml:Attribute>.');

        AttributeStatement::fromXml((new Samples())->element('<saml:AttributeStatement/>'));
    }

    #[DataProvider('provideRejectsANilValueWithContentCases')]
    public function testRejectsANilValueWithContent(string $value): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:AttributeValue> is nil and must be empty.');

        Attribute::fromXml((new Samples())->element(\sprintf('<saml:Attribute Name="role">%s</saml:Attribute>', $value)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsANilValueWithContentCases(): iterable
    {
        yield 'text' => ['<saml:AttributeValue xsi:nil="true">admin</saml:AttributeValue>'];

        yield 'white space' => ['<saml:AttributeValue xsi:nil="1"> </saml:AttributeValue>'];

        yield 'element' => ['<saml:AttributeValue xsi:nil="true"><saml:NameID>admin</saml:NameID></saml:AttributeValue>'];
    }

    public function testAnAttributeOfTheAssertionNamespaceIsNotKept(): void
    {
        $attribute = Attribute::fromXml((new Samples())->element(
            '<saml:Attribute Name="role" saml:Name="shadow" xmlns:x="urn:x" x:Level="1"/>',
        ));

        self::assertSame('role', $attribute->name);
        self::assertSame(['{urn:x}Level' => '1'], $attribute->otherAttributes);
    }
}

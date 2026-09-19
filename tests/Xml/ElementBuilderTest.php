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

namespace Nexus\Cassini\Tests\Xml;

use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\XmlNamespace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(ElementBuilder::class)]
final class ElementBuilderTest extends TestCase
{
    private \DOMDocument $document;
    private ElementBuilder $builder;

    #[\Override]
    protected function setUp(): void
    {
        $this->document = new \DOMDocument();
        $this->builder = ElementBuilder::appendTo($this->document, XmlNamespace::Assertion, 'Subject');
    }

    public function testAppendToCreatesTheElementAsTheLastChild(): void
    {
        self::assertSame($this->document->documentElement, $this->builder->node);

        $first = ElementBuilder::appendTo($this->builder->node, XmlNamespace::Assertion, 'NameID', 'a&b');
        $second = ElementBuilder::appendTo($this->builder->node, XmlNamespace::Protocol, 'Extensions');

        self::assertSame($first->node, $this->builder->node->firstChild);
        self::assertSame($second->node, $this->builder->node->lastChild);
        self::assertSame((new Samples())->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:NameID>a&amp;b</saml:NameID>
              <samlp:Extensions xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>
            </saml:Subject>
            XML), $this->document->saveXML($this->builder->node));
    }

    #[DataProvider('provideAttributeLexicalFormsCases')]
    public function testAttributeLexicalForms(
        \BackedEnum|bool|\DateInterval|\DateTimeImmutable|int|string $value,
        string $expected,
    ): void {
        self::assertSame($this->builder, $this->builder->attribute('Value', $value));
        self::assertSame($expected, $this->builder->node->getAttribute('Value'));
    }

    /**
     * @return iterable<string, array{\BackedEnum|bool|\DateInterval|\DateTimeImmutable|int|string, string}>
     */
    public static function provideAttributeLexicalFormsCases(): iterable
    {
        yield 'duration in hours' => [new \DateInterval('PT1H'), 'PT1H'];

        yield 'duration in days' => [new \DateInterval('P7D'), 'P7D'];

        yield 'duration with every component' => [new \DateInterval('P1Y2M3DT4H5M6S'), 'P1Y2M3DT4H5M6S'];

        yield 'duration with tens' => [new \DateInterval('P10Y20M30DT10H20M30S'), 'P10Y20M30DT10H20M30S'];

        yield 'duration of months' => [new \DateInterval('P2M'), 'P2M'];

        yield 'duration of minutes' => [new \DateInterval('PT2M'), 'PT2M'];

        yield 'empty duration' => [new \DateInterval('PT0S'), 'PT0S'];

        yield 'duration from an earlier to a later date' => [
            (new \DateTimeImmutable('2026-01-01T00:00:00Z'))->diff(new \DateTimeImmutable('2026-01-02T06:00:00Z')),
            'P1DT6H',
        ];

        yield 'inverted duration' => [
            (new \DateTimeImmutable('2026-01-02T00:00:00Z'))->diff(new \DateTimeImmutable('2026-01-01T00:00:00Z')),
            '-P1D',
        ];

        yield 'duration with negative components' => [\DateInterval::createFromDateString('-1 day -2 hours'), '-P1DT2H'];

        yield 'duration with a fraction of a second' => [
            (new \DateTimeImmutable('2026-01-01T00:00:00Z'))->diff(new \DateTimeImmutable('2026-01-01T00:00:01.5Z')),
            'PT1.5S',
        ];

        yield 'duration with only a fraction of a second' => [
            (new \DateTimeImmutable('2026-01-01T00:00:00Z'))->diff(new \DateTimeImmutable('2026-01-01T00:00:00.25Z')),
            'PT0.25S',
        ];

        yield 'duration of ten seconds' => [new \DateInterval('PT10S'), 'PT10S'];

        yield 'string' => ['a&b', 'a&b'];

        yield 'empty string' => ['', ''];

        yield 'integer' => [7, '7'];

        yield 'true' => [true, 'true'];

        yield 'false' => [false, 'false'];

        yield 'enum' => [DigestAlgorithm::Sha256, 'http://www.w3.org/2001/04/xmlenc#sha256'];

        yield 'utc' => [new \DateTimeImmutable('2026-09-15T12:00:00Z'), '2026-09-15T12:00:00Z'];

        yield 'offset' => [new \DateTimeImmutable('2026-09-15T20:00:00+08:00'), '2026-09-15T12:00:00Z'];

        yield 'milliseconds' => [new \DateTimeImmutable('2026-09-15T12:00:00.250Z'), '2026-09-15T12:00:00.25Z'];

        yield 'microseconds' => [new \DateTimeImmutable('2026-09-15T12:00:00.123456Z'), '2026-09-15T12:00:00.123456Z'];

        yield 'below a millisecond' => [new \DateTimeImmutable('2026-09-15T12:00:00.0004Z'), '2026-09-15T12:00:00.0004Z'];

        yield 'whole seconds ending in zero' => [new \DateTimeImmutable('2026-09-15T12:00:10Z'), '2026-09-15T12:00:10Z'];
    }

    public function testLocalizedTextsAppendsOneElementPerLanguage(): void
    {
        self::assertSame(
            $this->builder,
            $this->builder->localizedTexts(XmlNamespace::Assertion, 'Name', ['en' => 'a&b', 'fr' => 'Exemple']),
        );
        self::assertSame((new Samples())->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:Name xml:lang="en">a&amp;b</saml:Name>
              <saml:Name xml:lang="fr">Exemple</saml:Name>
            </saml:Subject>
            XML), $this->document->saveXML($this->builder->node));
    }

    public function testAttributeSkipsNull(): void
    {
        self::assertSame($this->builder, $this->builder->attribute('Value', null));
        self::assertFalse($this->builder->node->hasAttribute('Value'));
    }

    public function testOtherAttributesAreSetUnderTheirNamespace(): void
    {
        $this->builder->node->setAttributeNS(XmlNamespace::Xmlns->value, 'xmlns:known', 'urn:example:known');

        self::assertSame($this->builder, $this->builder->otherAttributes([
            '{urn:example:known}Level' => 'a&b',
            '{urn:example:first}Tier' => '1',
            'NoNamespace' => 'skipped',
            '{}Empty' => 'skipped',
            '{ }Blank' => 'skipped',
            '{urn:example:first}two:parts' => 'skipped',
            '{urn:example:first}1digit' => 'skipped',
            "{urn:example:first}Tier\n" => 'skipped',
            '{urn:oasis:names:tc:SAML:2.0:assertion}Own' => 'skipped',
            '{http://www.w3.org/XML/1998/namespace}lang' => 'skipped',
            '{http://www.w3.org/2000/xmlns/}x' => 'skipped',
            '{http://www.w3.org/2001/XMLSchema-instance}type' => 'skipped',
            '{urn:example:second}Tier' => '2',
        ]));
        self::assertSame((new Samples())->compact(<<<'XML'
            <saml:Subject
              xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
              xmlns:known="urn:example:known"
              xmlns:ns0c9df61c="urn:example:first"
              xmlns:ns578f6569="urn:example:second"
              known:Level="a&amp;b"
              ns0c9df61c:Tier="1"
              ns578f6569:Tier="2"/>
            XML), $this->document->saveXML($this->builder->node));
    }

    public function testOtherAttributesReuseThePrefixOfAnAncestor(): void
    {
        $this->builder->node->setAttributeNS(XmlNamespace::Xmlns->value, 'xmlns:known', 'urn:example:known');
        $this->builder->node->setAttributeNS(XmlNamespace::Xmlns->value, 'xmlns', 'urn:example:default');

        $child = ElementBuilder::appendTo($this->builder->node, XmlNamespace::Assertion, 'NameID')->otherAttributes([
            '{urn:example:known}Level' => '1',
            '{urn:example:default}Level' => '2',
        ]);

        self::assertSame(
            '<saml:NameID xmlns:default="urn:example:default" known:Level="1" default:Level="2"/>',
            $this->document->saveXML($child->node),
        );
    }

    public function testImportCopiesElementsOfAnotherDocument(): void
    {
        $samples = new Samples();
        $outer = $samples->element(<<<'XML'
            <ext:Outer xmlns:ext="urn:example:ext" xmlns:card="urn:example:card" xmlns:other="urn:example:other">
              <saml:BaseID xsi:type="card:CardId"><ext:Plain xsi:type="Unprefixed"/><ext:Inner xsi:type="other:Deep"/></saml:BaseID>
              <saml:BaseID xsi:type="gone:Unbound"/>
            </ext:Outer>
            XML);
        [$typed, $unbound] = $outer->childElements();

        self::assertSame($this->builder, $this->builder->import(null));
        self::assertCount(0, $this->builder->node->childNodes);
        self::assertSame($this->builder, $this->builder->import($typed));
        self::assertSame($this->builder, $this->builder->importAll($unbound));
        self::assertNotSame($typed->node, $this->builder->node->firstChild);
        self::assertSame($samples->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <saml:BaseID
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                xmlns:card="urn:example:card"
                xsi:type="card:CardId"><ext:Plain
                  xmlns:ext="urn:example:ext"
                  xsi:type="Unprefixed"/><ext:Inner
                  xmlns:ext="urn:example:ext"
                  xmlns:other="urn:example:other"
                  xsi:type="other:Deep"/></saml:BaseID>
              <saml:BaseID xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="gone:Unbound"/>
            </saml:Subject>
            XML), $this->document->saveXML($this->builder->node));
    }

    public function testWrapAppendsOneWrapperAroundTheElements(): void
    {
        $samples = new Samples();

        self::assertSame($this->builder, $this->builder->wrap(XmlNamespace::Protocol, 'Extensions'));
        self::assertCount(0, $this->builder->node->childNodes);

        self::assertSame($this->builder, $this->builder->wrap(
            XmlNamespace::Protocol,
            'Extensions',
            $samples->element('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>'),
            $samples->element('<ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>'),
        ));
        self::assertSame($samples->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <samlp:Extensions xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">
                <ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>
                <ext:Hint xmlns:ext="urn:example:ext">cheap</ext:Hint>
              </samlp:Extensions>
            </saml:Subject>
            XML), $this->document->saveXML($this->builder->node));
    }

    public function testTextsAppendsOneElementPerValue(): void
    {
        self::assertSame(
            $this->builder,
            $this->builder->texts(XmlNamespace::Protocol, 'SessionIndex', 'a&b', DigestAlgorithm::Sha512),
        );
        self::assertSame($this->builder, $this->builder->texts(XmlNamespace::Protocol, 'SessionIndex'));
        self::assertSame((new Samples())->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <samlp:SessionIndex xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">a&amp;b</samlp:SessionIndex>
              <samlp:SessionIndex
                xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">http://www.w3.org/2001/04/xmlenc#sha512</samlp:SessionIndex>
            </saml:Subject>
            XML), $this->document->saveXML($this->builder->node));
    }

    public function testTextSkipsNull(): void
    {
        self::assertSame($this->builder, $this->builder->text(XmlNamespace::Protocol, 'SessionIndex', null));
        self::assertCount(0, $this->builder->node->childNodes);
        self::assertSame($this->builder, $this->builder->text(XmlNamespace::Protocol, 'SessionIndex', 'a&b'));
        self::assertSame(
            $this->builder,
            $this->builder->text(XmlNamespace::Protocol, 'SessionIndex', DigestAlgorithm::Sha512),
        );
        self::assertSame((new Samples())->compact(<<<'XML'
            <saml:Subject xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">
              <samlp:SessionIndex xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">a&amp;b</samlp:SessionIndex>
              <samlp:SessionIndex
                xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol">http://www.w3.org/2001/04/xmlenc#sha512</samlp:SessionIndex>
            </saml:Subject>
            XML), $this->document->saveXML($this->builder->node));
    }
}

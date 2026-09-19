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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\XmlNamespace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Element::class)]
final class ElementTest extends TestCase
{
    private Element $root;

    #[\Override]
    protected function setUp(): void
    {
        $document = (new DocumentLoader())->load(<<<'XML'
            <samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r" Empty="" Bad="1 2" Twice="_dup">
              <saml:Issuer>first</saml:Issuer>
              <samlp:Issuer>wrong namespace</samlp:Issuer>
              <saml:Issuer>second</saml:Issuer>
              <saml:Value> QUJD
              <!-- comment -->REVG </saml:Value>
              <saml:Nested>QUJD<saml:Inner>REVG</saml:Inner></saml:Nested>
              <saml:Bad>not base64!</saml:Bad>
              <saml:Empty Twice="_dup"></saml:Empty>
            </samlp:Response>
            XML);
        $root = $document->documentElement;
        \assert($root instanceof \DOMElement);
        $this->root = new Element($root);
    }

    public function testIsMatchesNamespaceAndLocalName(): void
    {
        self::assertTrue($this->root->is(XmlNamespace::Protocol, 'Response'));
        self::assertFalse($this->root->is(XmlNamespace::Assertion, 'Response'));
        self::assertFalse($this->root->is(XmlNamespace::Protocol, 'Issuer'));
    }

    public function testChildrenFiltersByNamespaceAndSkipsNonElements(): void
    {
        $issuers = $this->root->children(XmlNamespace::Assertion, 'Issuer');

        self::assertCount(2, $issuers);
        self::assertSame('first', $issuers[0]->node->textContent);
        self::assertSame('second', $issuers[1]->node->textContent);
        self::assertSame([], $this->root->children(XmlNamespace::Metadata, 'Issuer'));
        self::assertSame([], $this->root->children(XmlNamespace::Assertion, 'Response'));
    }

    public function testChildReturnsTheFirstMatch(): void
    {
        self::assertSame('first', $this->root->child(XmlNamespace::Assertion, 'Issuer')?->node->textContent);
        self::assertSame('wrong namespace', $this->root->child(XmlNamespace::Protocol, 'Issuer')?->node->textContent);
        self::assertNull($this->root->child(XmlNamespace::Assertion, 'Missing'));
        self::assertNull($this->root->child(XmlNamespace::Protocol, 'Value'));
    }

    public function testRequireChild(): void
    {
        self::assertSame('not base64!', $this->root->requireChild(XmlNamespace::Assertion, 'Bad')->node->textContent);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is missing the required <saml:Missing> child.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Missing');
    }

    public function testRequireChildRejectsARepeatedChild(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> has more than one <saml:Issuer> child.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Issuer');
    }

    public function testSingleChild(): void
    {
        self::assertSame('wrong namespace', $this->root->singleChild(XmlNamespace::Protocol, 'Issuer')?->node->textContent);
        self::assertNull($this->root->singleChild(XmlNamespace::Assertion, 'Missing'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> has more than one <saml:Issuer> child.');

        $this->root->singleChild(XmlNamespace::Assertion, 'Issuer');
    }

    public function testChildElementsSkipsTextAndComments(): void
    {
        $names = array_map(static fn(Element $child): string => $child->node->nodeName, $this->root->childElements());

        self::assertSame(['saml:Issuer', 'samlp:Issuer', 'saml:Issuer', 'saml:Value', 'saml:Nested', 'saml:Bad', 'saml:Empty'], $names);
        self::assertSame([], $this->root->requireChild(XmlNamespace::Assertion, 'Value')->childElements());
    }

    public function testOtherAttributesKeepsOnlyTheAttributesOfOtherNamespaces(): void
    {
        $samples = new Samples();
        $element = $samples->element(<<<'XML'
            <saml:Attribute
              xmlns:ext="urn:example:ext"
              xmlns:other="urn:example:other"
              Name="mail"
              xml:lang="en"
              xsi:type="ext:Typed"
              ext:Level="a&amp;b"
              other:Level=""/>
            XML);

        self::assertSame(
            ['{urn:example:ext}Level' => 'a&b', '{urn:example:other}Level' => ''],
            $element->otherAttributes(),
        );
        self::assertSame([], $samples->element('<saml:Attribute Name="mail"/>')->otherAttributes());
    }

    public function testEnumAttribute(): void
    {
        $samples = new Samples();

        $known = $samples->element('<saml:Method Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>');
        $custom = $samples->element('<saml:Method Algorithm="urn:example:custom"/>');
        $absent = $samples->element('<saml:Method/>');

        self::assertSame(DigestAlgorithm::Sha256, $known->enumAttribute('Algorithm', DigestAlgorithm::class));
        self::assertSame('urn:example:custom', $custom->enumAttribute('Algorithm', DigestAlgorithm::class));
        self::assertNull($absent->enumAttribute('Algorithm', DigestAlgorithm::class));
    }

    public function testRequireEnumAttribute(): void
    {
        $samples = new Samples();
        $known = $samples->element('<saml:Method Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>');
        $custom = $samples->element('<saml:Method Algorithm="urn:example:custom"/>');

        self::assertSame(DigestAlgorithm::Sha256, $known->requireEnumAttribute('Algorithm', DigestAlgorithm::class));
        self::assertSame('urn:example:custom', $custom->requireEnumAttribute('Algorithm', DigestAlgorithm::class));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Method> is missing the required "Algorithm" attribute.');

        $samples->element('<saml:Method/>')->requireEnumAttribute('Algorithm', DigestAlgorithm::class);
    }

    public function testRequireIntegerAttribute(): void
    {
        $samples = new Samples();

        self::assertSame(7, $samples->element('<saml:ProxyRestriction Count="07"/>')->requireIntegerAttribute('Count'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:ProxyRestriction> is missing the required "Count" attribute.');

        $samples->element('<saml:ProxyRestriction/>')->requireIntegerAttribute('Count');
    }

    public function testRequireIntegerAttributeRejectsInvalidValue(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Attribute "Count" of <saml:ProxyRestriction> is not a valid non-negative integer.');

        (new Samples())->element('<saml:ProxyRestriction Count="-1"/>')->requireIntegerAttribute('Count');
    }

    #[DataProvider('provideDurationAttributeCases')]
    public function testDurationAttribute(string $value, ?string $expected): void
    {
        $element = (new Samples())->element(\sprintf('<saml:Cache cacheDuration="%s"/>', $value));

        if (null === $expected) {
            $this->expectException(XmlException::class);
            $this->expectExceptionMessage('Attribute "cacheDuration" of <saml:Cache> is not a valid duration.');
        }

        $interval = $element->durationAttribute('cacheDuration');

        self::assertNotNull($interval);
        self::assertSame($expected, $interval->format('%R %y-%m-%d %h:%i:%s.%F'));
        self::assertSame(str_starts_with($value, '-') ? 1 : 0, $interval->invert);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provideDurationAttributeCases(): iterable
    {
        yield 'hours' => ['PT1H', '+ 0-0-0 1:0:0.000000'];

        yield 'days' => ['P7D', '+ 0-0-7 0:0:0.000000'];

        yield 'every component' => ['P1Y2M3DT4H5M6S', '+ 1-2-3 4:5:6.000000'];

        yield 'months only' => ['P2M', '+ 0-2-0 0:0:0.000000'];

        yield 'minutes only' => ['PT2M', '+ 0-0-0 0:2:0.000000'];

        yield 'nine digits' => ['PT123456789S', '+ 0-0-0 0:0:123456789.000000'];

        yield 'negative' => ['-PT1H', '- 0-0-0 1:0:0.000000'];

        yield 'fractional seconds' => ['PT1.5S', '+ 0-0-0 0:0:1.500000'];

        yield 'zero fraction as OpenSAML writes it' => ['P0Y0M0DT6H0M0.000S', '+ 0-0-0 6:0:0.000000'];

        yield 'negative with a fraction' => ['-P1DT0.25S', '- 0-0-1 0:0:0.250000'];

        yield 'ten digits' => ['PT1234567890S', null];

        yield 'designator only' => ['P', null];

        yield 'time designator only' => ['PT', null];

        yield 'dangling time designator' => ['P1DT', null];

        yield 'positive sign' => ['+PT1H', null];

        yield 'fraction without digits' => ['PT1.S', null];

        yield 'fraction without whole seconds' => ['PT.5S', null];

        yield 'fraction on minutes' => ['PT1.5M', null];

        yield 'weeks' => ['P1W', null];

        yield 'time without designator' => ['P1H', null];

        yield 'wrong order' => ['P1D2M', null];

        yield 'leading text' => ['xPT1H', null];

        yield 'trailing newline' => ['PT1H&#10;', null];

        yield 'empty' => ['', null];
    }

    public function testDurationAttributeIsNullWhenAbsent(): void
    {
        self::assertNull($this->root->durationAttribute('cacheDuration'));
    }

    public function testLocalizedTextsKeysEachChildByItsLanguage(): void
    {
        $element = (new Samples())->element(<<<'XML'
            <saml:Names>
              <saml:Name xml:lang="en">Example</saml:Name>
              <saml:Name xml:lang="fr">Exemple</saml:Name>
              <saml:Name>No language</saml:Name>
              <saml:Name xml:lang="en">Replaced</saml:Name>
              <saml:Name xml:lang="en-US"/>
              <samlp:Name xml:lang="de">Wrong namespace</samlp:Name>
            </saml:Names>
            XML);

        self::assertSame(
            ['en' => 'Replaced', 'fr' => 'Exemple', '' => 'No language', 'en-US' => ''],
            $element->localizedTexts(XmlNamespace::Assertion, 'Name'),
        );
        self::assertSame([], $element->localizedTexts(XmlNamespace::Assertion, 'Missing'));
    }

    #[DataProvider('provideLocalizedTextsFilesAnInvalidLanguageUnderTheEmptyKeyCases')]
    public function testLocalizedTextsFilesAnInvalidLanguageUnderTheEmptyKey(string $language): void
    {
        $element = (new Samples())->element(\sprintf('<saml:Names><saml:Name xml:lang="%s">x</saml:Name></saml:Names>', $language));

        self::assertSame(['' => 'x'], $element->localizedTexts(XmlNamespace::Assertion, 'Name'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideLocalizedTextsFilesAnInvalidLanguageUnderTheEmptyKeyCases(): iterable
    {
        yield 'digits only' => ['123'];

        yield 'primary subtag over eight letters' => ['abcdefghi'];

        yield 'empty subtag' => ['en-'];

        yield 'leading text' => ['1en'];

        yield 'trailing newline' => ['en&#10;'];
    }

    public function testLocalizedTextsRejectsChildElements(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Name> must contain only text.');

        (new Samples())->element('<saml:Names><saml:Name xml:lang="en">a<saml:Inner/></saml:Name></saml:Names>')
            ->localizedTexts(XmlNamespace::Assertion, 'Name')
        ;
    }

    public function testListAttribute(): void
    {
        $element = (new Samples())->element("<saml:List Items=\" first\n second\tthird  \" Empty=\"  \"/>");

        self::assertSame(['first', 'second', 'third'], $element->listAttribute('Items'));
        self::assertSame([], $element->listAttribute('Empty'));
        self::assertSame([], $element->listAttribute('Missing'));
    }

    public function testRequireNcNameAttribute(): void
    {
        self::assertSame('_r', $this->root->requireNcNameAttribute('ID'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> lacks a valid "Bad" identifier attribute.');

        $this->root->requireNcNameAttribute('Bad');
    }

    public function testRequireNcNameAttributeRejectsAbsence(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> lacks a valid "Missing" identifier attribute.');

        $this->root->requireNcNameAttribute('Missing');
    }

    public function testAttributes(): void
    {
        self::assertSame('_r', $this->root->attribute('ID'));
        self::assertSame('', $this->root->attribute('Empty'));
        self::assertNull($this->root->attribute('Version'));
        self::assertSame('_r', $this->root->requireAttribute('ID'));
        self::assertSame('', $this->root->requireAttribute('Empty'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is missing the required "Version" attribute.');

        $this->root->requireAttribute('Version');
    }

    public function testRequireIdentifier(): void
    {
        self::assertSame('_r', $this->root->requireIdentifier());
        self::assertSame('_r', $this->root->requireIdentifier('ID'));
    }

    #[DataProvider('provideRequireIdentifierRejectsCases')]
    public function testRequireIdentifierRejects(string $attribute): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage(\sprintf('Element <samlp:Response> lacks a valid "%s" identifier attribute.', $attribute));

        $this->root->requireIdentifier($attribute);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequireIdentifierRejectsCases(): iterable
    {
        yield 'missing' => ['Version'];

        yield 'empty' => ['Empty'];

        yield 'not an NCName' => ['Bad'];
    }

    public function testRequireIdentifierRejectsDuplicates(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Identifier "_dup" is not unique within the document.');

        $this->root->requireIdentifier('Twice');
    }

    #[DataProvider('provideNcNameValidationCases')]
    public function testNcNameValidation(string $id, bool $valid): void
    {
        $document = (new DocumentLoader())->load('<a/>');
        $node = $document->documentElement;
        \assert($node instanceof \DOMElement);
        $node->setAttribute('ID', $id);
        $element = new Element($node);

        if ($valid) {
            self::assertSame($id, $element->requireIdentifier());

            return;
        }

        $this->expectException(XmlException::class);

        $element->requireIdentifier();
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideNcNameValidationCases(): iterable
    {
        yield 'underscore prefix' => ['_abc-123.x', true];

        yield 'letter prefix' => ['id1', true];

        yield 'hex identifier' => ['_'.str_repeat('a0', 16), true];

        yield 'digit prefix' => ['1abc', false];

        yield 'space' => ['a b', false];

        yield 'quote' => ['a\'b', false];

        yield 'colon' => ['a:b', false];

        yield 'trailing newline' => ["abc\n", false];
    }

    #[DataProvider('provideIntegerCases')]
    public function testInteger(string $text, ?int $expected): void
    {
        $element = (new Samples())->element(\sprintf('<saml:Size>%s</saml:Size>', $text));

        if (null === $expected) {
            $this->expectException(XmlException::class);
            $this->expectExceptionMessage('Element <saml:Size> does not contain a valid non-negative integer.');
        }

        self::assertSame($expected, $element->integer());
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function provideIntegerCases(): iterable
    {
        yield 'zero' => ['0', 0];

        yield 'nine digits' => ['123456789', 123456789];

        yield 'leading zero' => ['0256', 256];

        yield 'white space around' => [" \t\r\n256 \n", 256];

        yield 'comment inside' => ['2<!-- c -->56', 256];

        yield 'empty' => ['', null];

        yield 'only white space' => [' ', null];

        yield 'ten digits' => ['1234567890', null];

        yield 'sign' => ['+256', null];

        yield 'negative' => ['-1', null];

        yield 'fraction' => ['2.5', null];

        yield 'space inside' => ['2 56', null];

        yield 'word' => ['large', null];

        yield 'no-break space around' => ["\u{A0}256", null];
    }

    public function testRequireChildren(): void
    {
        $samples = new Samples();
        $element = $samples->element('<saml:List><saml:Item>a</saml:Item><samlp:Item>x</samlp:Item><saml:Item>b</saml:Item></saml:List>');

        self::assertSame(
            ['a', 'b'],
            array_map(
                static fn(Element $item): string => $item->text(),
                $element->requireChildren(XmlNamespace::Assertion, 'Item'),
            ),
        );
        self::assertSame(['a', 'b'], $element->requireTexts(XmlNamespace::Assertion, 'Item'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:List> must hold at least one <md:Item>.');

        $element->requireChildren(XmlNamespace::Metadata, 'Item');
    }

    public function testRequireTextsRejectsNoChildAndABlankChild(): void
    {
        $samples = new Samples();

        try {
            $samples->element('<saml:List/>')->requireTexts(XmlNamespace::Assertion, 'Item');
            self::fail('An empty list was accepted.');
        } catch (XmlException $e) {
            self::assertSame('Element <saml:List> must hold at least one <saml:Item>.', $e->getMessage());
        }

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Item> must not be empty.');

        $samples->element('<saml:List><saml:Item> </saml:Item></saml:List>')->requireTexts(XmlNamespace::Assertion, 'Item');
    }

    public function testEnumTexts(): void
    {
        $samples = new Samples();
        $element = $samples->element(<<<'XML'
            <saml:List>
              <saml:Item>http://www.w3.org/2001/04/xmlenc#sha256</saml:Item>
              <saml:Item>urn:example:custom</saml:Item>
            </saml:List>
            XML);

        self::assertSame(
            [DigestAlgorithm::Sha256, 'urn:example:custom'],
            $element->enumTexts(XmlNamespace::Assertion, 'Item', DigestAlgorithm::class),
        );
        self::assertSame([], $element->enumTexts(XmlNamespace::Metadata, 'Item', DigestAlgorithm::class));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Item> must not be empty.');

        $samples->element('<saml:List><saml:Item/></saml:List>')
            ->enumTexts(XmlNamespace::Assertion, 'Item', DigestAlgorithm::class)
        ;
    }

    public function testBase64IgnoresWhitespaceAndComments(): void
    {
        self::assertSame('ABCDEF', $this->root->requireChild(XmlNamespace::Assertion, 'Value')->base64());
    }

    public function testBase64RejectsChildElements(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Nested> must contain only text.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Nested')->base64();
    }

    public function testBase64RejectsInvalidInput(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Bad> does not contain valid base64 content.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Bad')->base64();
    }

    public function testBase64RejectsEmptyInput(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Empty> does not contain valid base64 content.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Empty')->base64();
    }

    public function testRequireName(): void
    {
        $this->root->requireName(XmlNamespace::Protocol, 'Response');

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Expected a <saml:Assertion> element, got <samlp:Response>.');

        $this->root->requireName(XmlNamespace::Assertion, 'Assertion');
    }

    public function testForbidChild(): void
    {
        $this->root->forbidChild(XmlNamespace::Assertion, 'EncryptedAssertion', 'must be decrypted first');
        $this->root->forbidChild(XmlNamespace::Metadata, 'Issuer', 'is not allowed');
        $this->root->requireChild(XmlNamespace::Assertion, 'Nested')->forbidChild(XmlNamespace::Assertion, 'Issuer', 'is not allowed');

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Child <saml:Issuer> of <samlp:Response> must be decrypted first.');

        $this->root->forbidChild(XmlNamespace::Assertion, 'Issuer', 'must be decrypted first');
    }

    #[DataProvider('provideDateTimeAttributeCases')]
    public function testDateTimeAttribute(string $value, ?string $expected): void
    {
        $element = (new Samples())->element(\sprintf('<saml:Conditions NotBefore="%s"/>', $value));

        if (null === $expected) {
            $this->expectException(XmlException::class);
            $this->expectExceptionMessage('Attribute "NotBefore" of <saml:Conditions> is not a valid UTC dateTime.');
        }

        $instant = $element->requireDateTimeAttribute('NotBefore');

        self::assertSame($expected, $instant->format('Y-m-d\TH:i:s.uP'));
        self::assertSame($expected, $element->dateTimeAttribute('NotBefore')?->format('Y-m-d\TH:i:s.uP'));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provideDateTimeAttributeCases(): iterable
    {
        yield 'seconds' => ['2026-09-15T12:00:00Z', '2026-09-15T12:00:00.000000+00:00'];

        yield 'milliseconds' => ['2026-09-15T12:00:00.123Z', '2026-09-15T12:00:00.123000+00:00'];

        yield 'beyond microseconds' => ['2026-12-31T23:59:59.1234567Z', '2026-12-31T23:59:59.123456+00:00'];

        yield 'leap day' => ['2028-02-29T00:00:00Z', '2028-02-29T00:00:00.000000+00:00'];

        yield 'offset' => ['2026-09-15T12:00:00+08:00', null];

        yield 'no zone' => ['2026-09-15T12:00:00', null];

        yield 'date only' => ['2026-09-15', null];

        yield 'day overflow' => ['2026-02-30T12:00:00Z', null];

        yield 'month overflow' => ['2026-13-01T12:00:00Z', null];

        yield 'hour overflow' => ['2026-09-15T24:00:00Z', null];

        yield 'leap second' => ['2026-09-15T23:59:60Z', null];

        yield 'leading text' => ['x2026-09-15T12:00:00Z', null];

        yield 'trailing text' => ['2026-09-15T12:00:00Zx', null];

        yield 'trailing newline' => ['2026-09-15T12:00:00Z&#10;', null];

        yield 'empty' => ['', null];
    }

    public function testDateTimeAttributeIsNullWhenAbsent(): void
    {
        self::assertNull($this->root->dateTimeAttribute('IssueInstant'));
    }

    public function testRequireDateTimeAttributeRejectsAbsence(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is missing the required "IssueInstant" attribute.');

        $this->root->requireDateTimeAttribute('IssueInstant');
    }

    #[DataProvider('provideBooleanAttributeCases')]
    public function testBooleanAttribute(string $value, ?bool $expected): void
    {
        $element = (new Samples())->element(\sprintf('<samlp:AuthnRequest ForceAuthn="%s"/>', $value));

        if (null === $expected) {
            $this->expectException(XmlException::class);
            $this->expectExceptionMessage('Attribute "ForceAuthn" of <samlp:AuthnRequest> is not a valid boolean.');
        }

        self::assertSame($expected, $element->booleanAttribute('ForceAuthn'));
    }

    /**
     * @return iterable<string, array{string, ?bool}>
     */
    public static function provideBooleanAttributeCases(): iterable
    {
        yield 'true' => ['true', true];

        yield 'one' => ['1', true];

        yield 'false' => ['false', false];

        yield 'zero' => ['0', false];

        yield 'uppercase' => ['TRUE', null];

        yield 'empty' => ['', null];
    }

    public function testBooleanAttributeIsNullWhenAbsent(): void
    {
        self::assertNull($this->root->booleanAttribute('ForceAuthn'));
    }

    #[DataProvider('provideIntegerAttributeCases')]
    public function testIntegerAttribute(string $value, ?int $expected): void
    {
        $element = (new Samples())->element(\sprintf('<saml:ProxyRestriction Count="%s"/>', $value));

        if (null === $expected) {
            $this->expectException(XmlException::class);
            $this->expectExceptionMessage('Attribute "Count" of <saml:ProxyRestriction> is not a valid non-negative integer.');
        }

        self::assertSame($expected, $element->integerAttribute('Count'));
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function provideIntegerAttributeCases(): iterable
    {
        yield 'zero' => ['0', 0];

        yield 'leading zero' => ['07', 7];

        yield 'nine digits' => ['999999999', 999999999];

        yield 'ten digits' => ['1000000000', null];

        yield 'negative' => ['-1', null];

        yield 'signed' => ['+1', null];

        yield 'decimal' => ['1.0', null];

        yield 'leading text' => ['x1', null];

        yield 'trailing newline' => ['1&#10;', null];

        yield 'empty' => ['', null];
    }

    public function testIntegerAttributeIsNullWhenAbsent(): void
    {
        self::assertNull($this->root->integerAttribute('Count'));
    }

    public function testTextKeepsWhiteSpaceAndSkipsComments(): void
    {
        $element = (new Samples())->element('<saml:Audience> https://sp.<!-- injected -->example.com </saml:Audience>');

        self::assertSame(' https://sp.example.com ', $element->text());
        self::assertSame(' https://sp.example.com ', $element->requireText());
        self::assertSame('', $this->root->requireChild(XmlNamespace::Assertion, 'Empty')->text());
    }

    #[DataProvider('provideRequireTextRejectsBlankContentCases')]
    public function testRequireTextRejectsBlankContent(string $content): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Audience> must not be empty.');

        (new Samples())->element(\sprintf('<saml:Audience>%s</saml:Audience>', $content))->requireText();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequireTextRejectsBlankContentCases(): iterable
    {
        yield 'empty' => [''];

        yield 'white space' => [" \n\t "];

        yield 'comment' => ['<!-- only -->'];
    }

    public function testTextsRejectsBlankContent(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Audience> must not be empty.');

        (new Samples())->element('<saml:AudienceRestriction><saml:Audience>a</saml:Audience><saml:Audience> </saml:Audience></saml:AudienceRestriction>')
            ->texts(XmlNamespace::Assertion, 'Audience')
        ;
    }

    public function testTextRejectsChildElements(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <saml:Nested> must contain only text.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Nested')->text();
    }

    public function testTextsReadsEveryMatchingChild(): void
    {
        self::assertSame(['first', 'second'], $this->root->texts(XmlNamespace::Assertion, 'Issuer'));
        self::assertSame([], $this->root->texts(XmlNamespace::Assertion, 'Missing'));
    }

    public function testDocument(): void
    {
        self::assertSame($this->root->node->ownerDocument, $this->root->document());
    }

    public function testDocumentRejectsElementWithoutOwner(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <detached> is not attached to a document.');

        (new Element(new \DOMElement('detached')))->document();
    }

    public function testRequireIdentifierRejectsDetachedElement(): void
    {
        $detached = $this->root->document()->createElement('detached');
        \assert($detached instanceof \DOMElement);
        $detached->setAttribute('ID', '_detached');

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <detached> is not attached to a document.');

        (new Element($detached))->requireIdentifier();
    }
}

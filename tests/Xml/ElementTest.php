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
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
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
        self::assertSame('first', $this->root->requireChild(XmlNamespace::Assertion, 'Issuer')->node->textContent);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is missing the required <saml:Missing> child.');

        $this->root->requireChild(XmlNamespace::Assertion, 'Missing');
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

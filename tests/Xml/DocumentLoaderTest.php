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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(DocumentLoader::class)]
final class DocumentLoaderTest extends TestCase
{
    public function testLoadsWellFormedXml(): void
    {
        $document = (new DocumentLoader())->load('<a xmlns="urn:a"><b> x </b></a>');

        self::assertSame('a', $document->documentElement?->localName);
        self::assertSame(' x ', $document->documentElement->firstChild?->textContent);
        self::assertTrue($document->preserveWhiteSpace);
        self::assertFalse($document->formatOutput);
    }

    public function testMergesCdataIntoText(): void
    {
        $document = (new DocumentLoader())->load('<a><![CDATA[<b/>]]></a>');

        self::assertSame(\XML_TEXT_NODE, $document->documentElement?->firstChild?->nodeType);
        self::assertSame('<b/>', $document->documentElement->textContent);
    }

    public function testAcceptsDoctypeKeywordInsideAComment(): void
    {
        self::assertSame('a', (new DocumentLoader())->load('<a><!-- <!DOCTYPE --></a>')->documentElement?->localName);
    }

    public function testDefaultLimitIsFourMebibytes(): void
    {
        self::assertSame(4 * 1024 * 1024, (new DocumentLoader())->maxBytes);
    }

    public function testRejectsOversizedInput(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input exceeds the 10 byte limit.');

        (new DocumentLoader(10))->load('<a>1234567</a>');
    }

    public function testAcceptsInputAtTheLimit(): void
    {
        self::assertSame('a', (new DocumentLoader(10))->load('<a>123</a>')->documentElement?->localName);
    }

    #[DataProvider('provideRejectsEmptyInputCases')]
    public function testRejectsEmptyInput(string $xml): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input is empty.');

        (new DocumentLoader())->load($xml);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsEmptyInputCases(): iterable
    {
        yield 'empty' => [''];

        yield 'whitespace' => ["  \n\t"];
    }

    #[DataProvider('provideRejectsDoctypeCases')]
    public function testRejectsDoctype(string $xml): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('XML input must not contain a document type declaration.');

        (new DocumentLoader())->load($xml);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsDoctypeCases(): iterable
    {
        yield 'external entity' => ['<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>'];

        yield 'internal entity' => ['<!DOCTYPE a [<!ENTITY l "lol">]><a>&l;</a>'];

        yield 'bare doctype' => ['<!DOCTYPE a><a/>'];

        yield 'doctype after the declaration' => ["<?xml version=\"1.0\"?>\n<!DOCTYPE a SYSTEM \"http://example.com/a.dtd\"><a/>"];

        yield 'utf-16 encoded doctype' => ["\xFF\xFE".mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE a [<!ENTITY e "EXPANDED">]><a ID="&e;">&e;</a>', 'UTF-16LE', 'UTF-8')];
    }

    #[DataProvider('provideRejectsMalformedInputCases')]
    public function testRejectsMalformedInput(string $xml, string $detail): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage(\sprintf('XML input is malformed: %s', $detail));

        (new DocumentLoader())->load($xml);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRejectsMalformedInputCases(): iterable
    {
        yield 'unclosed tag' => ['<a><b></a>', 'Opening and ending tag mismatch: b line 1 and a'];

        yield 'unbound prefix' => ['<a xmlns="urn:x"><x:b/></a>', 'Namespace prefix x on b is not defined'];
    }

    public function testClearsTheLibxmlErrorQueue(): void
    {
        $previous = libxml_use_internal_errors(true);

        try {
            (new DocumentLoader())->load('<a><b></a>');
            self::fail('Expected an exception.');
        } catch (XmlException $e) {
            self::assertStringEndsNotWith("\n", $e->getMessage());
        }

        self::assertSame([], libxml_get_errors());
        self::assertTrue(libxml_use_internal_errors($previous));
    }

    public function testRestoresLibxmlErrorHandling(): void
    {
        libxml_use_internal_errors(false);

        try {
            (new DocumentLoader())->load('<a><b></a>');
            self::fail('Expected an exception.');
        } catch (XmlException) {
        }

        self::assertFalse(libxml_use_internal_errors());
    }
}

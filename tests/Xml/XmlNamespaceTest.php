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

use Nexus\Cassini\Xml\XmlNamespace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(XmlNamespace::class)]
final class XmlNamespaceTest extends TestCase
{
    #[DataProvider('providePrefixCases')]
    public function testPrefix(XmlNamespace $namespace, string $prefix): void
    {
        self::assertSame($prefix, $namespace->prefix());
        self::assertSame(\sprintf('%s:Name', $prefix), $namespace->qualify('Name'));
    }

    /**
     * @return iterable<string, array{XmlNamespace, string}>
     */
    public static function providePrefixCases(): iterable
    {
        yield 'saml' => [XmlNamespace::Assertion, 'saml'];

        yield 'samlp' => [XmlNamespace::Protocol, 'samlp'];

        yield 'md' => [XmlNamespace::Metadata, 'md'];

        yield 'ds' => [XmlNamespace::Signature, 'ds'];

        yield 'xenc' => [XmlNamespace::Encryption, 'xenc'];

        yield 'xenc11' => [XmlNamespace::Encryption11, 'xenc11'];

        yield 'ec' => [XmlNamespace::ExclusiveCanonicalization, 'ec'];

        yield 'xs' => [XmlNamespace::Schema, 'xs'];

        yield 'xsi' => [XmlNamespace::SchemaInstance, 'xsi'];

        yield 'xml' => [XmlNamespace::Xml, 'xml'];

        yield 'xmlns' => [XmlNamespace::Xmlns, 'xmlns'];

        yield 'SOAP-ENV' => [XmlNamespace::Soap, 'SOAP-ENV'];
    }

    public function testElementCreatesPrefixedElementInTheNamespace(): void
    {
        $document = new \DOMDocument();
        $element = XmlNamespace::Signature->element($document, 'DigestValue', 'abc');

        self::assertSame('ds:DigestValue', $element->nodeName);
        self::assertSame(XmlNamespace::Signature->value, $element->namespaceURI);
        self::assertSame('abc', $element->textContent);
        self::assertSame('', XmlNamespace::Signature->element($document, 'Empty')->textContent);
        self::assertFalse(XmlNamespace::Signature->element($document, 'Empty')->hasChildNodes());
    }

    public function testElementEscapesMarkupInText(): void
    {
        $document = new \DOMDocument();
        $element = XmlNamespace::Assertion->element($document, 'NameID', 'a&b <c>');

        self::assertSame('a&b <c>', $element->textContent);
        self::assertSame(
            '<saml:NameID xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion">a&amp;b &lt;c&gt;</saml:NameID>',
            $document->saveXML($element),
        );
    }

    public function testPrefixesAreUnique(): void
    {
        $prefixes = array_map(static fn(XmlNamespace $namespace): string => $namespace->prefix(), XmlNamespace::cases());

        self::assertSame($prefixes, array_unique($prefixes));
    }
}

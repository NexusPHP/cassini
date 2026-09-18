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
        $this->builder = new ElementBuilder(XmlNamespace::Assertion->element($this->document, 'Subject'));
    }

    #[DataProvider('provideAttributeLexicalFormsCases')]
    public function testAttributeLexicalForms(\BackedEnum|bool|\DateTimeImmutable|int|string $value, string $expected): void
    {
        self::assertSame($this->builder, $this->builder->attribute('Value', $value));
        self::assertSame($expected, $this->builder->node->getAttribute('Value'));
    }

    /**
     * @return iterable<string, array{\BackedEnum|bool|\DateTimeImmutable|int|string, string}>
     */
    public static function provideAttributeLexicalFormsCases(): iterable
    {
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

    public function testAttributeSkipsNull(): void
    {
        self::assertSame($this->builder, $this->builder->attribute('Value', null));
        self::assertFalse($this->builder->node->hasAttribute('Value'));
    }

    public function testAppendSkipsNull(): void
    {
        $first = XmlNamespace::Assertion->element($this->document, 'NameID');
        $second = XmlNamespace::Assertion->element($this->document, 'SubjectConfirmation');

        self::assertSame($this->builder, $this->builder->append($first, null, $second));
        self::assertSame($first, $this->builder->node->firstChild);
        self::assertSame($second, $this->builder->node->lastChild);
        self::assertCount(2, $this->builder->node->childNodes);
    }

    public function testTextsAppendsOneElementPerValue(): void
    {
        self::assertSame(
            $this->builder,
            $this->builder->texts(XmlNamespace::Protocol, 'SessionIndex', 'a&b', null, DigestAlgorithm::Sha512),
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

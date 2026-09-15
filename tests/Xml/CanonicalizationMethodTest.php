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
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\DocumentLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(CanonicalizationMethod::class)]
final class CanonicalizationMethodTest extends TestCase
{
    private const string XML = '<a xmlns="urn:a" xmlns:xs="urn:xs" xmlns:xsi="urn:xsi"><b xsi:type="xs:string">t<!--c--></b></a>';

    #[DataProvider('provideFlagsCases')]
    public function testFlags(CanonicalizationMethod $method, bool $exclusive, bool $comments): void
    {
        self::assertSame($exclusive, $method->isExclusive());
        self::assertSame($comments, $method->withComments());
    }

    /**
     * @return iterable<string, array{CanonicalizationMethod, bool, bool}>
     */
    public static function provideFlagsCases(): iterable
    {
        yield 'exclusive' => [CanonicalizationMethod::Exclusive, true, false];

        yield 'exclusive with comments' => [CanonicalizationMethod::ExclusiveWithComments, true, true];

        yield 'inclusive' => [CanonicalizationMethod::Inclusive, false, false];

        yield 'inclusive with comments' => [CanonicalizationMethod::InclusiveWithComments, false, true];
    }

    /**
     * @param list<string> $prefixes
     */
    #[DataProvider('provideCanonicalizeCases')]
    public function testCanonicalize(CanonicalizationMethod $method, array $prefixes, string $expected): void
    {
        $node = (new DocumentLoader())->load(self::XML)->documentElement?->firstChild;
        \assert($node instanceof \DOMElement);

        self::assertSame($expected, $method->canonicalize($node, $prefixes));
    }

    /**
     * @return iterable<string, array{CanonicalizationMethod, list<string>, string}>
     */
    public static function provideCanonicalizeCases(): iterable
    {
        yield 'exclusive drops unused prefixes and comments' => [
            CanonicalizationMethod::Exclusive,
            [],
            '<b xmlns="urn:a" xmlns:xsi="urn:xsi" xsi:type="xs:string">t</b>',
        ];

        yield 'exclusive keeps listed prefixes' => [
            CanonicalizationMethod::Exclusive,
            ['xs'],
            '<b xmlns="urn:a" xmlns:xs="urn:xs" xmlns:xsi="urn:xsi" xsi:type="xs:string">t</b>',
        ];

        yield 'exclusive with comments' => [
            CanonicalizationMethod::ExclusiveWithComments,
            [],
            '<b xmlns="urn:a" xmlns:xsi="urn:xsi" xsi:type="xs:string">t<!--c--></b>',
        ];

        yield 'inclusive renders every in-scope namespace and ignores prefixes' => [
            CanonicalizationMethod::Inclusive,
            ['xs'],
            '<b xmlns="urn:a" xmlns:xs="urn:xs" xmlns:xsi="urn:xsi" xsi:type="xs:string">t</b>',
        ];

        yield 'inclusive with comments' => [
            CanonicalizationMethod::InclusiveWithComments,
            [],
            '<b xmlns="urn:a" xmlns:xs="urn:xs" xmlns:xsi="urn:xsi" xsi:type="xs:string">t<!--c--></b>',
        ];
    }

    public function testCanonicalizeRejectsDetachedNode(): void
    {
        $detached = (new DocumentLoader())->load('<a/>')->createElement('detached');
        \assert($detached instanceof \DOMElement);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Node <detached> is not attached to a document.');

        CanonicalizationMethod::Exclusive->canonicalize($detached);
    }

    public function testCanonicalizeFailsForRelativeNamespaceUri(): void
    {
        $node = (new DocumentLoader())->load('<a xmlns:x="relative"><x:b/></a>')->documentElement;
        \assert($node instanceof \DOMElement);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Canonicalization of <a> failed.');

        CanonicalizationMethod::Exclusive->canonicalize($node);
    }
}

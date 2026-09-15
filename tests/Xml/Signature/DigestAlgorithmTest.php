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

namespace Nexus\Cassini\Tests\Xml\Signature;

use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(DigestAlgorithm::class)]
final class DigestAlgorithmTest extends TestCase
{
    #[DataProvider('provideHashCases')]
    public function testHash(DigestAlgorithm $algorithm, string $hashName, int $length): void
    {
        self::assertSame($hashName, $algorithm->hashName());
        self::assertSame($length, \strlen($algorithm->hash('abc')));
        self::assertSame(hash($hashName, 'abc', true), $algorithm->hash('abc'));
    }

    /**
     * @return iterable<string, array{DigestAlgorithm, string, int}>
     */
    public static function provideHashCases(): iterable
    {
        yield 'sha1' => [DigestAlgorithm::Sha1, 'sha1', 20];

        yield 'sha256' => [DigestAlgorithm::Sha256, 'sha256', 32];

        yield 'sha384' => [DigestAlgorithm::Sha384, 'sha384', 48];

        yield 'sha512' => [DigestAlgorithm::Sha512, 'sha512', 64];
    }
}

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

use Nexus\Cassini\Credential\KeyType;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(SignatureAlgorithm::class)]
final class SignatureAlgorithmTest extends TestCase
{
    #[DataProvider('provideMappingCases')]
    public function testMapping(SignatureAlgorithm $algorithm, KeyType $keyType, DigestAlgorithm $digest): void
    {
        self::assertSame($keyType, $algorithm->keyType());
        self::assertSame($digest, $algorithm->digest());
    }

    /**
     * @return iterable<string, array{SignatureAlgorithm, KeyType, DigestAlgorithm}>
     */
    public static function provideMappingCases(): iterable
    {
        yield 'rsa-sha1' => [SignatureAlgorithm::RsaSha1, KeyType::Rsa, DigestAlgorithm::Sha1];

        yield 'rsa-sha256' => [SignatureAlgorithm::RsaSha256, KeyType::Rsa, DigestAlgorithm::Sha256];

        yield 'rsa-sha384' => [SignatureAlgorithm::RsaSha384, KeyType::Rsa, DigestAlgorithm::Sha384];

        yield 'rsa-sha512' => [SignatureAlgorithm::RsaSha512, KeyType::Rsa, DigestAlgorithm::Sha512];

        yield 'ecdsa-sha256' => [SignatureAlgorithm::EcdsaSha256, KeyType::Ec, DigestAlgorithm::Sha256];

        yield 'ecdsa-sha384' => [SignatureAlgorithm::EcdsaSha384, KeyType::Ec, DigestAlgorithm::Sha384];

        yield 'ecdsa-sha512' => [SignatureAlgorithm::EcdsaSha512, KeyType::Ec, DigestAlgorithm::Sha512];
    }
}

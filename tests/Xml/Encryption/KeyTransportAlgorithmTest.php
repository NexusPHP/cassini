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

namespace Nexus\Cassini\Tests\Xml\Encryption;

use Nexus\Cassini\Credential\KeyType;
use Nexus\Cassini\Xml\Encryption\KeyTransportAlgorithm;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(KeyTransportAlgorithm::class)]
final class KeyTransportAlgorithmTest extends TestCase
{
    public function testRsaOaepMgf1pProfile(): void
    {
        $algorithm = KeyTransportAlgorithm::RsaOaepMgf1p;

        self::assertSame('http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p', $algorithm->value);
        self::assertSame(KeyType::Rsa, $algorithm->keyType());
        self::assertSame(DigestAlgorithm::Sha1, $algorithm->digestAlgorithm());
        self::assertSame(\OPENSSL_PKCS1_OAEP_PADDING, $algorithm->opensslPadding());
    }

    public function testRsa15IsNotSupported(): void
    {
        self::assertNull(KeyTransportAlgorithm::tryFrom('http://www.w3.org/2001/04/xmlenc#rsa-1_5'));
    }
}

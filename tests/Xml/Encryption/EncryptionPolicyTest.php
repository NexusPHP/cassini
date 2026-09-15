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

use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;
use Nexus\Cassini\Xml\Encryption\EncryptionPolicy;
use Nexus\Cassini\Xml\Encryption\KeyTransportAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(EncryptionPolicy::class)]
final class EncryptionPolicyTest extends TestCase
{
    public function testDefaultAcceptsAuthenticatedCiphersOnly(): void
    {
        $policy = new EncryptionPolicy();

        self::assertSame([DataEncryptionAlgorithm::Aes128Gcm, DataEncryptionAlgorithm::Aes192Gcm, DataEncryptionAlgorithm::Aes256Gcm], $policy->dataAlgorithms);
        self::assertSame([KeyTransportAlgorithm::RsaOaepMgf1p], $policy->keyTransportAlgorithms);

        $policy->assertDataAlgorithmAllowed(DataEncryptionAlgorithm::Aes256Gcm);
        $policy->assertKeyTransportAlgorithmAllowed(KeyTransportAlgorithm::RsaOaepMgf1p);
    }

    public function testExplicitListsAreKept(): void
    {
        $policy = new EncryptionPolicy([DataEncryptionAlgorithm::Aes256Cbc]);

        self::assertSame([DataEncryptionAlgorithm::Aes256Cbc], $policy->dataAlgorithms);

        $policy->assertDataAlgorithmAllowed(DataEncryptionAlgorithm::Aes256Cbc);
    }

    public function testRejectsDisallowedDataAlgorithm(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Data encryption algorithm "http://www.w3.org/2001/04/xmlenc#aes128-cbc" is not allowed by the active policy.');

        (new EncryptionPolicy())->assertDataAlgorithmAllowed(DataEncryptionAlgorithm::Aes128Cbc);
    }

    public function testRejectsDisallowedKeyTransportAlgorithm(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Key transport algorithm "http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p" is not allowed by the active policy.');

        (new EncryptionPolicy(keyTransportAlgorithms: []))->assertKeyTransportAlgorithmAllowed(KeyTransportAlgorithm::RsaOaepMgf1p);
    }
}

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

namespace Nexus\Cassini\Tests\Credential;

use Nexus\Cassini\Credential\KeyType;
use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(KeyType::class)]
final class KeyTypeTest extends TestCase
{
    public function testMapsRsaAndEc(): void
    {
        self::assertSame(KeyType::Rsa, KeyType::fromOpensslType(\OPENSSL_KEYTYPE_RSA));
        self::assertSame(KeyType::Ec, KeyType::fromOpensslType(\OPENSSL_KEYTYPE_EC));
        self::assertSame(KeyType::Rsa, (new Keys())->rsaPrivateKey()->type);
        self::assertSame(KeyType::Ec, (new Keys())->ec521Certificate()->publicKey->type);
    }

    public function testRejectsOtherKeyFamilies(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Only RSA and EC keys are supported.');

        KeyType::fromOpensslType(\OPENSSL_KEYTYPE_DSA);
    }
}

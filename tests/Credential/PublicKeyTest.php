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
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Credential\PublicKey;
use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Xml\Encryption\KeyTransportAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(PublicKey::class)]
final class PublicKeyTest extends TestCase
{
    public function testFromPemExposesTypeAndSize(): void
    {
        $pem = (new Keys())->rsaPrivateKey()->publicKey->toPem();
        $key = PublicKey::fromPem($pem);

        self::assertSame(KeyType::Rsa, $key->type);
        self::assertSame(256, $key->componentLength);
        self::assertSame($pem, $key->toPem());
        self::assertStringStartsWith('-----BEGIN PUBLIC KEY-----', $pem);
    }

    #[DataProvider('provideComponentLengthRoundsUpToWholeBytesCases')]
    public function testComponentLengthRoundsUpToWholeBytes(PublicKey $key, int $componentLength): void
    {
        self::assertSame(KeyType::Ec, $key->type);
        self::assertSame($componentLength, $key->componentLength);
    }

    /**
     * @return iterable<string, array{PublicKey, int}>
     */
    public static function provideComponentLengthRoundsUpToWholeBytesCases(): iterable
    {
        yield 'P-256' => [(new Keys())->ec256Certificate()->publicKey, 32];

        yield 'P-521' => [(new Keys())->ec521Certificate()->publicKey, 66];
    }

    public function testFromPemRejectsGarbage(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Loading public key failed: .+/');

        PublicKey::fromPem('garbage');
    }

    #[DataProvider('provideVerifyAcceptsSignatureFromMatchingPrivateKeyCases')]
    public function testVerifyAcceptsSignatureFromMatchingPrivateKey(PrivateKey $key, SignatureAlgorithm $algorithm): void
    {
        $signature = $key->sign('payload', $algorithm);

        self::assertTrue($key->publicKey->verify('payload', $signature, $algorithm));
        self::assertFalse($key->publicKey->verify('other payload', $signature, $algorithm));
        self::assertFalse($key->publicKey->verify('payload', substr($signature, 1), $algorithm));
    }

    /**
     * @return iterable<string, array{PrivateKey, SignatureAlgorithm}>
     */
    public static function provideVerifyAcceptsSignatureFromMatchingPrivateKeyCases(): iterable
    {
        yield 'rsa-sha256' => [(new Keys())->rsaPrivateKey(), SignatureAlgorithm::RsaSha256];

        yield 'ecdsa-sha256 on P-256' => [(new Keys())->ec256PrivateKey(), SignatureAlgorithm::EcdsaSha256];

        yield 'ecdsa-sha512 on P-521' => [(new Keys())->ec521PrivateKey(), SignatureAlgorithm::EcdsaSha512];
    }

    public function testVerifyRejectsAlgorithmKeyTypeMismatch(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Algorithm "http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256" cannot be verified with a Rsa key.');

        (new Keys())->rsaCertificate()->publicKey->verify('data', 'sig', SignatureAlgorithm::EcdsaSha256);
    }

    #[DataProvider('provideVerifyReturnsFalseForMalformedEcdsaSignatureCases')]
    public function testVerifyReturnsFalseForMalformedEcdsaSignature(int $length): void
    {
        self::assertFalse((new Keys())->ec256Certificate()->publicKey->verify('data', str_repeat("\x01", $length), SignatureAlgorithm::EcdsaSha256));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideVerifyReturnsFalseForMalformedEcdsaSignatureCases(): iterable
    {
        yield 'empty' => [0];

        yield 'one component' => [32];

        yield 'one byte short' => [63];

        yield 'one byte long' => [65];

        yield 'three components' => [96];
    }

    public function testVerifyReturnsFalseForWrongSignature(): void
    {
        $signature = (new Keys())->otherRsaPrivateKey()->sign('data', SignatureAlgorithm::RsaSha256);

        self::assertFalse((new Keys())->rsaCertificate()->publicKey->verify('data', $signature, SignatureAlgorithm::RsaSha256));
    }

    public function testEncryptRejectsAlgorithmKeyTypeMismatch(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Algorithm "http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p" cannot be used with a Ec key.');

        (new Keys())->ec256Certificate()->publicKey->encrypt('secret', KeyTransportAlgorithm::RsaOaepMgf1p);
    }

    public function testEncryptRejectsOversizedPlaintext(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Key transport encryption failed: .+/');

        (new Keys())->rsaCertificate()->publicKey->encrypt(str_repeat('x', 300), KeyTransportAlgorithm::RsaOaepMgf1p);
    }
}

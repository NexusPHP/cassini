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
#[CoversClass(PrivateKey::class)]
final class PrivateKeyTest extends TestCase
{
    public function testFromPemDerivesPublicKey(): void
    {
        $key = PrivateKey::fromPem((new Keys())->pem('rsa.key'));

        self::assertSame(KeyType::Rsa, $key->type);
        self::assertSame((new Keys())->rsaCertificate()->publicKey->toPem(), $key->publicKey->toPem());
        self::assertSame(KeyType::Ec, (new Keys())->ec256PrivateKey()->type);
    }

    public function testFromPemWithPassphrase(): void
    {
        $key = PrivateKey::fromPem((new Keys())->pem('rsa-encrypted.key'), Keys::ENCRYPTED_KEY_PASSPHRASE);

        self::assertSame((new Keys())->rsaPrivateKey()->publicKey->toPem(), $key->publicKey->toPem());
    }

    public function testFromPemRejectsWrongPassphrase(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Loading private key failed: .+/');

        PrivateKey::fromPem((new Keys())->pem('rsa-encrypted.key'), 'wrong');
    }

    public function testFromFileRejectsMissingFile(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Private key file "/nope.key" cannot be read.');

        PrivateKey::fromFile('/nope.key');
    }

    #[DataProvider('provideSignAndVerifyRoundTripCases')]
    public function testSignAndVerifyRoundTrip(PrivateKey $key, SignatureAlgorithm $algorithm, int $signatureLength): void
    {
        $signature = $key->sign('payload', $algorithm);

        self::assertSame($signatureLength, \strlen($signature));
        self::assertTrue($key->publicKey->verify('payload', $signature, $algorithm));
        self::assertFalse($key->publicKey->verify('tampered', $signature, $algorithm));
    }

    /**
     * @return iterable<string, array{PrivateKey, SignatureAlgorithm, int}>
     */
    public static function provideSignAndVerifyRoundTripCases(): iterable
    {
        yield 'rsa-sha1' => [(new Keys())->rsaPrivateKey(), SignatureAlgorithm::RsaSha1, 256];

        yield 'rsa-sha256' => [(new Keys())->rsaPrivateKey(), SignatureAlgorithm::RsaSha256, 256];

        yield 'rsa-sha384' => [(new Keys())->rsaPrivateKey(), SignatureAlgorithm::RsaSha384, 256];

        yield 'rsa-sha512' => [(new Keys())->rsaPrivateKey(), SignatureAlgorithm::RsaSha512, 256];

        yield 'ecdsa-sha256 on P-256 yields raw r||s' => [(new Keys())->ec256PrivateKey(), SignatureAlgorithm::EcdsaSha256, 64];

        yield 'ecdsa-sha384 on P-256' => [(new Keys())->ec256PrivateKey(), SignatureAlgorithm::EcdsaSha384, 64];

        yield 'ecdsa-sha512 on P-521 yields raw r||s' => [(new Keys())->ec521PrivateKey(), SignatureAlgorithm::EcdsaSha512, 132];
    }

    public function testSignRejectsAlgorithmKeyTypeMismatch(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Algorithm "http://www.w3.org/2001/04/xmldsig-more#rsa-sha256" cannot be used with a Ec key.');

        (new Keys())->ec256PrivateKey()->sign('payload', SignatureAlgorithm::RsaSha256);
    }

    public function testDecryptRoundTrip(): void
    {
        $key = (new Keys())->rsaPrivateKey();
        $ciphertext = $key->publicKey->encrypt('secret', KeyTransportAlgorithm::RsaOaepMgf1p);

        self::assertSame('secret', $key->decrypt($ciphertext, KeyTransportAlgorithm::RsaOaepMgf1p));
    }

    public function testDecryptReturnsNullForWrongKeyAndLeavesNoOpensslErrors(): void
    {
        $ciphertext = (new Keys())->otherRsaPrivateKey()->publicKey->encrypt('secret', KeyTransportAlgorithm::RsaOaepMgf1p);

        self::assertNull((new Keys())->rsaPrivateKey()->decrypt($ciphertext, KeyTransportAlgorithm::RsaOaepMgf1p));
        self::assertFalse(openssl_error_string());
    }

    public function testDecryptRejectsAlgorithmKeyTypeMismatch(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Algorithm "http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p" cannot be used with a Ec key.');

        (new Keys())->ec256PrivateKey()->decrypt('x', KeyTransportAlgorithm::RsaOaepMgf1p);
    }
}

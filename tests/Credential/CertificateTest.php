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

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\KeyType;
use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Certificate::class)]
final class CertificateTest extends TestCase
{
    public function testFromPemExposesKeyAndValidity(): void
    {
        $certificate = Certificate::fromPem((new Keys())->pem('rsa.crt'));

        self::assertSame(KeyType::Rsa, $certificate->publicKey->type);
        self::assertSame('2026-09-15T12:39:25+00:00', $certificate->notBefore->format(\DATE_ATOM));
        self::assertSame('2126-08-22T12:39:25+00:00', $certificate->notAfter->format(\DATE_ATOM));
        self::assertSame(Keys::RSA_FINGERPRINT_SHA256, $certificate->fingerprint());
        self::assertSame(40, \strlen($certificate->fingerprint('sha1')));
    }

    public function testIsValidAt(): void
    {
        $certificate = (new Keys())->rsaCertificate();

        self::assertTrue($certificate->isValidAt(new \DateTimeImmutable('2026-09-15T12:39:25Z')));
        self::assertTrue($certificate->isValidAt(new \DateTimeImmutable('2126-08-22T12:39:25Z')));
        self::assertTrue($certificate->isValidAt(new \DateTimeImmutable('2050-01-01T00:00:00Z')));
        self::assertFalse($certificate->isValidAt(new \DateTimeImmutable('2026-09-15T12:39:24Z')));
        self::assertFalse($certificate->isValidAt(new \DateTimeImmutable('2126-08-22T12:39:26Z')));
    }

    public function testDerAndBase64RoundTrip(): void
    {
        $certificate = (new Keys())->rsaCertificate();
        $base64 = $certificate->toBase64();

        self::assertStringNotContainsString("\n", $base64);
        self::assertTrue(Certificate::fromDer($certificate->toDer())->equals($certificate));
        self::assertTrue(Certificate::fromDer((string) base64_decode($base64, true))->equals($certificate));
        self::assertFalse($certificate->equals((new Keys())->otherRsaCertificate()));
        self::assertSame($base64, base64_encode(Certificate::fromDer($certificate->toDer())->toDer()));
        self::assertStringStartsWith('-----BEGIN CERTIFICATE-----', $certificate->toPem());
    }

    public function testFromPemRejectsGarbage(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Loading certificate failed: .+/');

        Certificate::fromPem('garbage');
    }

    public function testFromDerRejectsGarbage(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Loading certificate failed: .+/');

        Certificate::fromDer('garbage');
    }

    public function testRejectsACertificateWhosePublicKeyCannotBeRead(): void
    {
        $rsaEncryption = hex2bin('2a864886f70d010101');
        $unknownAlgorithm = hex2bin('2a864886f70d01017f');
        self::assertIsString($rsaEncryption);
        self::assertIsString($unknownAlgorithm);

        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Reading the public key of the certificate failed: .*/');

        Certificate::fromDer(str_replace($rsaEncryption, $unknownAlgorithm, (new Keys())->rsaCertificate()->toDer()));
    }

    public function testFromFileRejectsMissingFile(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessage('Certificate file "/nope.crt" cannot be read.');

        Certificate::fromFile('/nope.crt');
    }

    public function testFingerprintRejectsUnknownAlgorithm(): void
    {
        $this->expectException(CredentialException::class);
        $this->expectExceptionMessageMatches('/^Computing certificate fingerprint failed: .+/');

        @(new Keys())->rsaCertificate()->fingerprint('nope');
    }
}

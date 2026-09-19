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

namespace Nexus\Cassini\Tests\Binding;

use Nexus\Cassini\Binding\RedirectSignature;
use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignaturePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(RedirectSignature::class)]
final class RedirectSignatureTest extends TestCase
{
    private const string QUERY = 'SAMLRequest=fVE%3D&RelayState=token&SigAlg=http%3A%2F%2Fexample.com%2Falgorithm';

    public function testATrustedCertificateVerifiesTheQuery(): void
    {
        $keys = new Keys();
        $value = $keys->rsaPrivateKey()->sign(self::QUERY, SignatureAlgorithm::RsaSha512);
        $signature = new RedirectSignature(self::QUERY, $value, SignatureAlgorithm::RsaSha512);

        $certificate = $keys->rsaCertificate();

        $verified = $signature->verify([$keys->otherRsaCertificate(), $certificate]);

        self::assertSame($certificate, $verified->signer);
        self::assertSame(SignatureAlgorithm::RsaSha512, $verified->signatureAlgorithm);
        self::assertSame(DigestAlgorithm::Sha512, $verified->digestAlgorithm);
    }

    public function testATrustedPublicKeyVerifiesTheQuery(): void
    {
        $keys = new Keys();
        $publicKey = $keys->ec256Certificate()->publicKey;
        $value = $keys->ec256PrivateKey()->sign(self::QUERY, SignatureAlgorithm::EcdsaSha256);
        $signature = new RedirectSignature(self::QUERY, $value, SignatureAlgorithm::EcdsaSha256);

        self::assertSame($publicKey, $signature->verify([$keys->rsaCertificate(), $publicKey])->signer);
    }

    public function testAnotherQueryIsRefused(): void
    {
        $keys = new Keys();
        $value = $keys->rsaPrivateKey()->sign(self::QUERY, SignatureAlgorithm::RsaSha256);
        $signature = new RedirectSignature(
            str_replace('token', 'other', self::QUERY),
            $value,
            SignatureAlgorithm::RsaSha256,
        );

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature on the query string was not produced by any trusted key.');

        $signature->verify([$keys->rsaCertificate()]);
    }

    public function testAKeyThatIsNotTrustedIsRefused(): void
    {
        $keys = new Keys();
        $value = $keys->rsaPrivateKey()->sign(self::QUERY, SignatureAlgorithm::RsaSha256);
        $signature = new RedirectSignature(self::QUERY, $value, SignatureAlgorithm::RsaSha256);

        $this->expectException(SignatureException::class);

        $signature->verify([$keys->ec256Certificate(), $keys->otherRsaCertificate()]);
    }

    public function testAnAlgorithmOutsideThePolicyIsRefused(): void
    {
        $keys = new Keys();
        $value = $keys->rsaPrivateKey()->sign(self::QUERY, SignatureAlgorithm::RsaSha1);
        $signature = new RedirectSignature(self::QUERY, $value, SignatureAlgorithm::RsaSha1);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('"http://www.w3.org/2000/09/xmldsig#rsa-sha1" is not allowed by the active policy.');

        $signature->verify([$keys->rsaCertificate()]);
    }

    public function testThePolicyCanAllowAnOlderAlgorithm(): void
    {
        $keys = new Keys();
        $value = $keys->rsaPrivateKey()->sign(self::QUERY, SignatureAlgorithm::RsaSha1);
        $signature = new RedirectSignature(self::QUERY, $value, SignatureAlgorithm::RsaSha1);

        $policy = new SignaturePolicy([SignatureAlgorithm::RsaSha1], [DigestAlgorithm::Sha1]);

        self::assertSame(DigestAlgorithm::Sha1, $signature->verify([$keys->rsaCertificate()], $policy)->digestAlgorithm);
    }

    public function testADigestOutsideThePolicyIsRefused(): void
    {
        $keys = new Keys();
        $value = $keys->rsaPrivateKey()->sign(self::QUERY, SignatureAlgorithm::RsaSha512);
        $signature = new RedirectSignature(self::QUERY, $value, SignatureAlgorithm::RsaSha512);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('"http://www.w3.org/2001/04/xmlenc#sha512" is not allowed by the active policy.');

        $signature->verify(
            [$keys->rsaCertificate()],
            new SignaturePolicy([SignatureAlgorithm::RsaSha512], [DigestAlgorithm::Sha256]),
        );
    }
}

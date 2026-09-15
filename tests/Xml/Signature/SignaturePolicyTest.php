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

use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignaturePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(SignaturePolicy::class)]
final class SignaturePolicyTest extends TestCase
{
    public function testDefaultExcludesSha1(): void
    {
        $policy = new SignaturePolicy();

        self::assertSame([
            SignatureAlgorithm::RsaSha256,
            SignatureAlgorithm::RsaSha384,
            SignatureAlgorithm::RsaSha512,
            SignatureAlgorithm::EcdsaSha256,
            SignatureAlgorithm::EcdsaSha384,
            SignatureAlgorithm::EcdsaSha512,
        ], $policy->signatureAlgorithms);
        self::assertSame([DigestAlgorithm::Sha256, DigestAlgorithm::Sha384, DigestAlgorithm::Sha512], $policy->digestAlgorithms);

        $policy->assertSignatureAlgorithmAllowed(SignatureAlgorithm::RsaSha256);
        $policy->assertDigestAlgorithmAllowed(DigestAlgorithm::Sha256);
    }

    public function testExplicitListsAreKept(): void
    {
        $policy = new SignaturePolicy([SignatureAlgorithm::RsaSha1], [DigestAlgorithm::Sha1]);

        self::assertSame([SignatureAlgorithm::RsaSha1], $policy->signatureAlgorithms);
        self::assertSame([DigestAlgorithm::Sha1], $policy->digestAlgorithms);

        $policy->assertSignatureAlgorithmAllowed(SignatureAlgorithm::RsaSha1);
        $policy->assertDigestAlgorithmAllowed(DigestAlgorithm::Sha1);
    }

    public function testRejectsDisallowedSignatureAlgorithm(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Signature algorithm "http://www.w3.org/2000/09/xmldsig#rsa-sha1" is not allowed by the active policy.');

        (new SignaturePolicy())->assertSignatureAlgorithmAllowed(SignatureAlgorithm::RsaSha1);
    }

    public function testRejectsDisallowedDigestAlgorithm(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Digest algorithm "http://www.w3.org/2000/09/xmldsig#sha1" is not allowed by the active policy.');

        (new SignaturePolicy())->assertDigestAlgorithmAllowed(DigestAlgorithm::Sha1);
    }
}

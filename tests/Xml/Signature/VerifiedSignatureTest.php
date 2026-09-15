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

use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\VerifiedSignature;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(VerifiedSignature::class)]
final class VerifiedSignatureTest extends TestCase
{
    public function testExposesSignerAndAlgorithms(): void
    {
        $certificate = (new Keys())->rsaCertificate();
        $verified = new VerifiedSignature($certificate, SignatureAlgorithm::RsaSha256, DigestAlgorithm::Sha256);

        self::assertSame($certificate, $verified->signer);
        self::assertSame(SignatureAlgorithm::RsaSha256, $verified->signatureAlgorithm);
        self::assertSame(DigestAlgorithm::Sha256, $verified->digestAlgorithm);
    }
}

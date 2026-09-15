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

namespace Nexus\Cassini\Xml\Signature;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PublicKey;

/**
 * Outcome of a successful signature verification.
 *
 * @immutable
 */
final readonly class VerifiedSignature
{
    public function __construct(
        public Certificate|PublicKey $signer,
        public SignatureAlgorithm $signatureAlgorithm,
        public DigestAlgorithm $digestAlgorithm,
    ) {
    }
}

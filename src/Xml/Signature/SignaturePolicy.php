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

use Nexus\Cassini\Exception\UnsupportedAlgorithmException;

/**
 * Set of signature and digest algorithms a verifier accepts, SHA-2 only unless told otherwise.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §5.4.1
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-Algorithms
 */
final readonly class SignaturePolicy
{
    /**
     * @param non-empty-list<SignatureAlgorithm> $signatureAlgorithms
     * @param non-empty-list<DigestAlgorithm>    $digestAlgorithms
     */
    public function __construct(
        public array $signatureAlgorithms = [
            SignatureAlgorithm::RsaSha256,
            SignatureAlgorithm::RsaSha384,
            SignatureAlgorithm::RsaSha512,
            SignatureAlgorithm::EcdsaSha256,
            SignatureAlgorithm::EcdsaSha384,
            SignatureAlgorithm::EcdsaSha512,
        ],
        public array $digestAlgorithms = [
            DigestAlgorithm::Sha256,
            DigestAlgorithm::Sha384,
            DigestAlgorithm::Sha512,
        ],
    ) {
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    public function assertSignatureAlgorithmAllowed(SignatureAlgorithm $algorithm): void
    {
        if (! \in_array($algorithm, $this->signatureAlgorithms, true)) {
            throw new UnsupportedAlgorithmException(\sprintf(
                'Signature algorithm "%s" is not allowed by the active policy.',
                $algorithm->value,
            ));
        }
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    public function assertDigestAlgorithmAllowed(DigestAlgorithm $algorithm): void
    {
        if (! \in_array($algorithm, $this->digestAlgorithms, true)) {
            throw new UnsupportedAlgorithmException(\sprintf(
                'Digest algorithm "%s" is not allowed by the active policy.',
                $algorithm->value,
            ));
        }
    }
}

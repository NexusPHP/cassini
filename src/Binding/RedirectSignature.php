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

namespace Nexus\Cassini\Binding;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PublicKey;
use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignaturePolicy;
use Nexus\Cassini\Xml\Signature\VerifiedSignature;

/**
 * Signature over the query string of an HTTP-Redirect message.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.4.4.1
 */
final readonly class RedirectSignature
{
    /**
     * @param string $signedQuery Message, relay state and algorithm parameters as received, in signing order
     * @param string $value       Raw signature octets
     */
    public function __construct(
        public string $signedQuery,
        public string $value,
        public SignatureAlgorithm $algorithm,
    ) {
    }

    /**
     * @param iterable<Certificate|PublicKey> $trustedKeys
     *
     * @throws SignatureException
     * @throws UnsupportedAlgorithmException
     */
    public function verify(
        iterable $trustedKeys,
        SignaturePolicy $policy = new SignaturePolicy(),
    ): VerifiedSignature {
        $policy->assertSignatureAlgorithmAllowed($this->algorithm);
        $policy->assertDigestAlgorithmAllowed($this->algorithm->digest());

        foreach ($trustedKeys as $trustedKey) {
            $publicKey = $trustedKey instanceof Certificate ? $trustedKey->publicKey : $trustedKey;

            if ($this->algorithm->keyType() !== $publicKey->type) {
                continue;
            }

            if ($publicKey->verify($this->signedQuery, $this->value, $this->algorithm)) {
                return new VerifiedSignature($trustedKey, $this->algorithm, $this->algorithm->digest());
            }
        }

        throw new SignatureException('Signature on the query string was not produced by any trusted key.');
    }
}

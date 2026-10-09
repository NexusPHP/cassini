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

use Nexus\Cassini\Exception\BindingException;

/**
 * SAML artifact of type 0x0004, the only type defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.6.4
 */
final readonly class Artifact
{
    private const string TYPE_CODE = "\x00\x04";
    private const int LENGTH = 44;

    /**
     * @param int<0, 65535> $endpointIndex
     * @param string        $sourceId      20 bytes, the SHA-1 hash of the entity ID of the issuer
     * @param string        $messageHandle 20 bytes
     */
    private function __construct(
        public int $endpointIndex,
        public string $sourceId,
        public string $messageHandle,
    ) {
    }

    /**
     * Returns an artifact with a random message handle.
     *
     * @param int<0, 65535> $endpointIndex
     */
    public static function fromIssuer(string $entityId, int $endpointIndex): self
    {
        return new self($endpointIndex, sha1($entityId, true), random_bytes(20));
    }

    /**
     * @throws BindingException
     */
    public static function fromBase64(string $artifact): self
    {
        $bytes = base64_decode($artifact, true);

        if (\is_string($bytes) && \strlen($bytes) >= 2 && ! str_starts_with($bytes, self::TYPE_CODE)) {
            throw new BindingException(\sprintf(
                'Artifact type 0x%s is not supported.',
                bin2hex(substr($bytes, 0, 2)),
            ));
        }

        if (! \is_string($bytes) || \strlen($bytes) !== self::LENGTH) {
            throw new BindingException('The artifact must be the base64 text of 44 bytes.');
        }

        /** @var array{1: int<0, 65535>} $index */
        $index = unpack('n', $bytes, 2);

        return new self($index[1], substr($bytes, 4, 20), substr($bytes, 24));
    }

    public function isIssuedBy(string $entityId): bool
    {
        return hash_equals(sha1($entityId, true), $this->sourceId);
    }

    public function toBase64(): string
    {
        return base64_encode(self::TYPE_CODE.pack('n', $this->endpointIndex).$this->sourceId.$this->messageHandle);
    }
}

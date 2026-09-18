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

namespace Nexus\Cassini\Credential;

use Nexus\Cassini\Exception\CredentialException;

/**
 * ECDSA signature convertible between the XML-DSig raw `r || s` form and the DER `SEQUENCE` form.
 *
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-ECDSA
 */
final readonly class EcdsaSignature
{
    private function __construct(
        private string $r,
        private string $s,
    ) {
    }

    /**
     * @param positive-int $componentLength
     *
     * @throws CredentialException
     */
    public static function fromRaw(string $raw, int $componentLength): self
    {
        if (\strlen($raw) !== 2 * $componentLength) {
            throw new CredentialException(\sprintf(
                'Raw ECDSA signature must be %d bytes, got %d.',
                2 * $componentLength,
                \strlen($raw),
            ));
        }

        return new self(substr($raw, 0, $componentLength), substr($raw, $componentLength));
    }

    /**
     * @param positive-int $componentLength
     *
     * @throws CredentialException
     */
    public static function fromDer(string $der, int $componentLength): self
    {
        $reader = new DerReader($der);

        if ($reader->readByte() !== 0x30) {
            throw new CredentialException('ECDSA signature is not a DER SEQUENCE.');
        }

        if ($reader->readLength() !== $reader->remaining()) {
            throw new CredentialException('ECDSA signature has a malformed SEQUENCE length.');
        }

        $r = $reader->readInteger($componentLength);
        $s = $reader->readInteger($componentLength);

        if ($reader->remaining() !== 0) {
            throw new CredentialException('ECDSA signature has trailing data.');
        }

        return new self($r, $s);
    }

    public function toRaw(): string
    {
        return $this->r.$this->s;
    }

    public function toDer(): string
    {
        $r = $this->encodeInteger($this->r);
        $s = $this->encodeInteger($this->s);

        return "\x30".$this->encodeLength(\strlen($r) + \strlen($s)).$r.$s;
    }

    private function encodeInteger(string $unsigned): string
    {
        $magnitude = ltrim($unsigned, "\x00");

        if ('' === $magnitude) {
            $magnitude = "\x00";
        }

        if (0 !== (\ord($magnitude[0]) & 0x80)) {
            $magnitude = "\x00".$magnitude;
        }

        return "\x02".$this->encodeLength(\strlen($magnitude)).$magnitude;
    }

    private function encodeLength(int $length): string
    {
        return $length < 0x80 ? \chr($length) : "\x81".\chr($length);
    }
}

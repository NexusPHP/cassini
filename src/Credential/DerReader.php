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
 * Cursor over the DER encoding of an ECDSA signature, accepting only lengths below 256 bytes.
 *
 * @internal
 */
final class DerReader
{
    private int $offset = 0;

    public function __construct(private readonly string $bytes)
    {
    }

    public function remaining(): int
    {
        return \strlen($this->bytes) - $this->offset;
    }

    /**
     * @throws CredentialException
     */
    public function readByte(): int
    {
        if ($this->offset >= \strlen($this->bytes)) {
            throw new CredentialException('ECDSA signature is truncated.');
        }

        return \ord($this->bytes[$this->offset++]);
    }

    /**
     * @throws CredentialException
     */
    public function readLength(): int
    {
        $first = $this->readByte();

        if ($first < 0x80) {
            return $first;
        }

        if (0x81 !== $first) {
            throw new CredentialException('ECDSA signature uses an unsupported DER length encoding.');
        }

        $length = $this->readByte();

        if ($length < 0x80) {
            throw new CredentialException('ECDSA signature length is not minimally encoded.');
        }

        return $length;
    }

    /**
     * Reads a non-negative, minimally encoded INTEGER and returns it left-padded to `$componentLength` bytes.
     *
     * @param positive-int $componentLength
     *
     * @throws CredentialException
     */
    public function readInteger(int $componentLength): string
    {
        if ($this->readByte() !== 0x02) {
            throw new CredentialException('ECDSA signature component is not a DER INTEGER.');
        }

        $length = $this->readLength();

        if (0 === $length || $length > $this->remaining()) {
            throw new CredentialException('ECDSA signature component has a malformed length.');
        }

        $value = substr($this->bytes, $this->offset, $length);
        $this->offset += $length;

        if (0 !== (\ord($value[0]) & 0x80)) {
            throw new CredentialException('ECDSA signature component is negative.');
        }

        if ($length > 1 && "\x00" === $value[0] && 0 === (\ord($value[1]) & 0x80)) {
            throw new CredentialException('ECDSA signature component is not minimally encoded.');
        }

        $magnitude = ltrim($value, "\x00");

        if (\strlen($magnitude) > $componentLength) {
            throw new CredentialException('ECDSA signature component exceeds the curve size.');
        }

        return str_pad($magnitude, $componentLength, "\x00", \STR_PAD_LEFT);
    }
}

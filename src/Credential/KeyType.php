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
 * Asymmetric key family.
 */
enum KeyType
{
    case Rsa;
    case Ec;

    /**
     * Maps the `type` entry of `openssl_pkey_get_details()`.
     *
     * @throws CredentialException
     */
    public static function fromOpensslType(int $type): self
    {
        return match ($type) {
            \OPENSSL_KEYTYPE_RSA => self::Rsa,
            \OPENSSL_KEYTYPE_EC => self::Ec,
            default => throw new CredentialException('Only RSA and EC keys are supported.'),
        };
    }
}

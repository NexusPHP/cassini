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

use Nexus\Cassini\Credential\KeyType;

/**
 * XML-DSig signature algorithm.
 *
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-SignatureAlg
 * @see https://www.rfc-editor.org/rfc/rfc6931 RFC 6931 for the `xmldsig-more` identifiers
 */
enum SignatureAlgorithm: string
{
    case RsaSha1 = 'http://www.w3.org/2000/09/xmldsig#rsa-sha1';
    case RsaSha256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    case RsaSha384 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha384';
    case RsaSha512 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512';
    case EcdsaSha256 = 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256';
    case EcdsaSha384 = 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha384';
    case EcdsaSha512 = 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha512';

    public function keyType(): KeyType
    {
        return match ($this) {
            self::RsaSha1, self::RsaSha256, self::RsaSha384, self::RsaSha512 => KeyType::Rsa,
            self::EcdsaSha256, self::EcdsaSha384, self::EcdsaSha512 => KeyType::Ec,
        };
    }

    public function digest(): DigestAlgorithm
    {
        return match ($this) {
            self::RsaSha1 => DigestAlgorithm::Sha1,
            self::RsaSha256, self::EcdsaSha256 => DigestAlgorithm::Sha256,
            self::RsaSha384, self::EcdsaSha384 => DigestAlgorithm::Sha384,
            self::RsaSha512, self::EcdsaSha512 => DigestAlgorithm::Sha512,
        };
    }
}

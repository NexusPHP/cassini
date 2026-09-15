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

namespace Nexus\Cassini\Xml\Encryption;

use Nexus\Cassini\Credential\KeyType;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;

/**
 * XML Encryption key transport algorithm.
 *
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-Alg-KeyTransport
 */
enum KeyTransportAlgorithm: string
{
    case RsaOaepMgf1p = 'http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p';

    public const string MGF1_SHA1 = 'http://www.w3.org/2009/xmlenc11#mgf1sha1';

    public function keyType(): KeyType
    {
        return match ($this) {
            self::RsaOaepMgf1p => KeyType::Rsa,
        };
    }

    public function digestAlgorithm(): DigestAlgorithm
    {
        return match ($this) {
            self::RsaOaepMgf1p => DigestAlgorithm::Sha1,
        };
    }

    public function opensslPadding(): int
    {
        return match ($this) {
            self::RsaOaepMgf1p => \OPENSSL_PKCS1_OAEP_PADDING,
        };
    }
}

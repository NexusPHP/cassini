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

use Nexus\Cassini\Exception\UnsupportedAlgorithmException;

/**
 * Set of content and key transport algorithms a decryptor accepts, authenticated ciphers only unless told otherwise.
 *
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-Alg-Block
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-Alg-KeyTransport
 */
final readonly class EncryptionPolicy
{
    /**
     * @param non-empty-list<DataEncryptionAlgorithm> $dataAlgorithms
     * @param list<KeyTransportAlgorithm>             $keyTransportAlgorithms
     */
    public function __construct(
        public array $dataAlgorithms = [
            DataEncryptionAlgorithm::Aes128Gcm,
            DataEncryptionAlgorithm::Aes192Gcm,
            DataEncryptionAlgorithm::Aes256Gcm,
        ],
        public array $keyTransportAlgorithms = [
            KeyTransportAlgorithm::RsaOaepMgf1p,
        ],
    ) {
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    public function assertDataAlgorithmAllowed(DataEncryptionAlgorithm $algorithm): void
    {
        if (! \in_array($algorithm, $this->dataAlgorithms, true)) {
            throw new UnsupportedAlgorithmException(\sprintf(
                'Data encryption algorithm "%s" is not allowed by the active policy.',
                $algorithm->value,
            ));
        }
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    public function assertKeyTransportAlgorithmAllowed(KeyTransportAlgorithm $algorithm): void
    {
        if (! \in_array($algorithm, $this->keyTransportAlgorithms, true)) {
            throw new UnsupportedAlgorithmException(\sprintf(
                'Key transport algorithm "%s" is not allowed by the active policy.',
                $algorithm->value,
            ));
        }
    }
}

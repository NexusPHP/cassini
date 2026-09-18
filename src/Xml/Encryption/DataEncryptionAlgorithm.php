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

use Nexus\Cassini\Exception\EncryptionException;

/**
 * XML Encryption block cipher algorithm.
 *
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-Alg-Block
 */
enum DataEncryptionAlgorithm: string
{
    case Aes128Cbc = 'http://www.w3.org/2001/04/xmlenc#aes128-cbc';
    case Aes192Cbc = 'http://www.w3.org/2001/04/xmlenc#aes192-cbc';
    case Aes256Cbc = 'http://www.w3.org/2001/04/xmlenc#aes256-cbc';
    case Aes128Gcm = 'http://www.w3.org/2009/xmlenc11#aes128-gcm';
    case Aes192Gcm = 'http://www.w3.org/2009/xmlenc11#aes192-gcm';
    case Aes256Gcm = 'http://www.w3.org/2009/xmlenc11#aes256-gcm';

    /**
     * Message shared by every decryption failure.
     */
    public const string UNDECRYPTABLE = 'Encrypted content could not be decrypted.';

    private const int BLOCK_SIZE = 16;
    private const int GCM_IV_LENGTH = 12;
    private const int GCM_TAG_LENGTH = 16;

    /**
     * @return positive-int
     */
    public function keyLength(): int
    {
        return match ($this) {
            self::Aes128Cbc, self::Aes128Gcm => 16,
            self::Aes192Cbc, self::Aes192Gcm => 24,
            self::Aes256Cbc, self::Aes256Gcm => 32,
        };
    }

    public function isAuthenticated(): bool
    {
        return match ($this) {
            self::Aes128Gcm, self::Aes192Gcm, self::Aes256Gcm => true,
            self::Aes128Cbc, self::Aes192Cbc, self::Aes256Cbc => false,
        };
    }

    public function cipher(): string
    {
        return \sprintf('aes-%d-%s', $this->keyLength() * 8, $this->isAuthenticated() ? 'gcm' : 'cbc');
    }

    public function generateKey(): string
    {
        return random_bytes($this->keyLength());
    }

    /**
     * Returns the IV followed by the ciphertext and, for GCM, the authentication tag (XML Encryption 1.1 §5.2).
     *
     * @throws EncryptionException
     */
    public function encrypt(#[\SensitiveParameter] string $plaintext, #[\SensitiveParameter] string $key): string
    {
        $this->assertKeyLength($key);

        if ($this->isAuthenticated()) {
            $iv = random_bytes(self::GCM_IV_LENGTH);
            $ciphertext = openssl_encrypt(
                $plaintext,
                $this->cipher(),
                $key,
                \OPENSSL_RAW_DATA,
                $iv,
                $tag,
                '',
                self::GCM_TAG_LENGTH,
            );
            \assert(\is_string($ciphertext));

            return $iv.$ciphertext.$tag;
        }

        $iv = random_bytes(self::BLOCK_SIZE);
        $padding = self::BLOCK_SIZE - (\strlen($plaintext) % self::BLOCK_SIZE);
        $ciphertext = openssl_encrypt(
            $plaintext.str_repeat(\chr($padding), $padding),
            $this->cipher(),
            $key,
            \OPENSSL_RAW_DATA | \OPENSSL_ZERO_PADDING,
            $iv,
        );
        \assert(\is_string($ciphertext));

        return $iv.$ciphertext;
    }

    /**
     * @throws EncryptionException
     */
    public function decrypt(string $data, #[\SensitiveParameter] string $key): string
    {
        $this->assertKeyLength($key);

        if ($this->isAuthenticated()) {
            $ciphertextLength = \strlen($data) - self::GCM_IV_LENGTH - self::GCM_TAG_LENGTH;

            if ($ciphertextLength < 0) {
                throw new EncryptionException(self::UNDECRYPTABLE);
            }

            $plaintext = openssl_decrypt(
                substr($data, self::GCM_IV_LENGTH, $ciphertextLength),
                $this->cipher(),
                $key,
                \OPENSSL_RAW_DATA,
                substr($data, 0, self::GCM_IV_LENGTH),
                substr($data, self::GCM_IV_LENGTH + $ciphertextLength),
            );

            return false === $plaintext ? throw new EncryptionException(self::UNDECRYPTABLE) : $plaintext;
        }

        $ciphertextLength = \strlen($data) - self::BLOCK_SIZE;

        if ($ciphertextLength < self::BLOCK_SIZE || $ciphertextLength % self::BLOCK_SIZE !== 0) {
            throw new EncryptionException(self::UNDECRYPTABLE);
        }

        $padded = openssl_decrypt(
            substr($data, self::BLOCK_SIZE),
            $this->cipher(),
            $key,
            \OPENSSL_RAW_DATA | \OPENSSL_ZERO_PADDING,
            substr($data, 0, self::BLOCK_SIZE),
        );
        \assert(\is_string($padded));
        $padding = \ord($padded[-1]);

        if (
            $padding < 1
            || $padding > self::BLOCK_SIZE
            || ! hash_equals(str_repeat(\chr($padding), $padding), substr($padded, -$padding))
        ) {
            throw new EncryptionException(self::UNDECRYPTABLE);
        }

        return substr($padded, 0, -$padding);
    }

    /**
     * @throws EncryptionException
     */
    private function assertKeyLength(#[\SensitiveParameter] string $key): void
    {
        if (\strlen($key) !== $this->keyLength()) {
            throw new EncryptionException(self::UNDECRYPTABLE);
        }
    }
}

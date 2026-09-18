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
use Nexus\Cassini\Xml\Encryption\KeyTransportAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;

/**
 * RSA or EC private key.
 */
final readonly class PrivateKey
{
    public KeyType $type;
    public PublicKey $publicKey;

    /**
     * @throws CredentialException
     */
    public function __construct(#[\SensitiveParameter] private \OpenSSLAsymmetricKey $key)
    {
        $details = openssl_pkey_get_details($key);
        \assert(\is_array($details) && \is_string($details['key']));
        $this->publicKey = PublicKey::fromPem($details['key']);
        $this->type = $this->publicKey->type;
    }

    /**
     * @throws CredentialException
     */
    public static function fromPem(
        #[\SensitiveParameter]
        string $pem,
        #[\SensitiveParameter]
        ?string $passphrase = null,
    ): self {
        $key = openssl_pkey_get_private($pem, $passphrase);

        if (false === $key) {
            throw new CredentialException(\sprintf(
                'Loading private key failed: %s',
                (new OpensslErrorQueue())->drain(),
            ));
        }

        return new self($key);
    }

    /**
     * @throws CredentialException
     */
    public static function fromFile(string $path, #[\SensitiveParameter] ?string $passphrase = null): self
    {
        $pem = @file_get_contents($path);

        if (false === $pem) {
            throw new CredentialException(\sprintf('Private key file "%s" cannot be read.', $path));
        }

        return self::fromPem($pem, $passphrase);
    }

    /**
     * @throws CredentialException
     */
    public function sign(string $data, SignatureAlgorithm $algorithm): string
    {
        if ($algorithm->keyType() !== $this->type) {
            throw new CredentialException(\sprintf(
                'Algorithm "%s" cannot be used with a %s key.',
                $algorithm->value,
                $this->type->name,
            ));
        }

        $signed = openssl_sign($data, $signature, $this->key, $algorithm->digest()->hashName());
        \assert($signed && \is_string($signature));

        if (KeyType::Ec === $this->type) {
            return EcdsaSignature::fromDer($signature, $this->publicKey->componentLength)->toRaw();
        }

        return $signature;
    }

    /**
     * Returns null when the ciphertext does not decrypt under this key.
     *
     * @throws CredentialException
     */
    public function decrypt(string $ciphertext, KeyTransportAlgorithm $algorithm): ?string
    {
        if ($algorithm->keyType() !== $this->type) {
            throw new CredentialException(\sprintf(
                'Algorithm "%s" cannot be used with a %s key.',
                $algorithm->value,
                $this->type->name,
            ));
        }

        $decrypted = @openssl_private_decrypt($ciphertext, $plaintext, $this->key, $algorithm->opensslPadding());
        (new OpensslErrorQueue())->drain();

        if (! $decrypted) {
            return null;
        }

        \assert(\is_string($plaintext));

        return $plaintext;
    }
}

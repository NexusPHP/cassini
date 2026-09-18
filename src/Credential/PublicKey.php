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
 * RSA or EC public key.
 */
final readonly class PublicKey
{
    public KeyType $type;

    /**
     * Byte length of one ECDSA signature component, or of an RSA signature.
     *
     * @var positive-int
     */
    public int $componentLength;

    private string $pem;

    /**
     * @throws CredentialException
     */
    public function __construct(private \OpenSSLAsymmetricKey $key)
    {
        $details = openssl_pkey_get_details($key);
        \assert(
            \is_array($details)
            && \is_int($details['type'])
            && \is_int($details['bits'])
            && \is_string($details['key']),
        );
        $componentLength = intdiv($details['bits'] - 1, 8) + 1;
        \assert($componentLength > 0);

        $this->type = KeyType::fromOpensslType($details['type']);
        $this->componentLength = $componentLength;
        $this->pem = $details['key'];
    }

    /**
     * @throws CredentialException
     */
    public static function fromPem(string $pem): self
    {
        $key = openssl_pkey_get_public($pem);

        if (false === $key) {
            throw new CredentialException(\sprintf(
                'Loading public key failed: %s',
                (new OpensslErrorQueue())->drain(),
            ));
        }

        return new self($key);
    }

    /**
     * @throws CredentialException
     */
    public function verify(string $data, string $signature, SignatureAlgorithm $algorithm): bool
    {
        if ($algorithm->keyType() !== $this->type) {
            throw new CredentialException(\sprintf(
                'Algorithm "%s" cannot be verified with a %s key.',
                $algorithm->value,
                $this->type->name,
            ));
        }

        if (KeyType::Ec === $this->type) {
            if (\strlen($signature) !== 2 * $this->componentLength) {
                return false;
            }

            $signature = EcdsaSignature::fromRaw($signature, $this->componentLength)->toDer();
        }

        return openssl_verify($data, $signature, $this->key, $algorithm->digest()->hashName()) === 1;
    }

    /**
     * @throws CredentialException
     */
    public function encrypt(#[\SensitiveParameter] string $plaintext, KeyTransportAlgorithm $algorithm): string
    {
        if ($algorithm->keyType() !== $this->type) {
            throw new CredentialException(\sprintf(
                'Algorithm "%s" cannot be used with a %s key.',
                $algorithm->value,
                $this->type->name,
            ));
        }

        if (! openssl_public_encrypt($plaintext, $ciphertext, $this->key, $algorithm->opensslPadding())) {
            throw new CredentialException(\sprintf(
                'Key transport encryption failed: %s',
                (new OpensslErrorQueue())->drain(),
            ));
        }

        \assert(\is_string($ciphertext));

        return $ciphertext;
    }

    public function toPem(): string
    {
        return $this->pem;
    }
}

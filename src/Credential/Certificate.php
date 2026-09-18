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
 * X.509 certificate.
 */
final readonly class Certificate
{
    public PublicKey $publicKey;
    public \DateTimeImmutable $notBefore;
    public \DateTimeImmutable $notAfter;

    /**
     * @throws CredentialException
     */
    public function __construct(private \OpenSSLCertificate $certificate)
    {
        $publicKey = openssl_pkey_get_public($certificate);

        if (false === $publicKey) {
            throw new CredentialException(\sprintf(
                'Reading the public key of the certificate failed: %s',
                (new OpensslErrorQueue())->drain(),
            ));
        }

        $parsed = openssl_x509_parse($certificate);
        \assert(\is_array($parsed) && \is_int($parsed['validFrom_time_t']) && \is_int($parsed['validTo_time_t']));

        $this->publicKey = new PublicKey($publicKey);
        $this->notBefore = new \DateTimeImmutable(\sprintf('@%d', $parsed['validFrom_time_t']));
        $this->notAfter = new \DateTimeImmutable(\sprintf('@%d', $parsed['validTo_time_t']));
    }

    /**
     * @throws CredentialException
     */
    public static function fromPem(string $pem): self
    {
        $certificate = @openssl_x509_read($pem);

        if (false === $certificate) {
            throw new CredentialException(\sprintf(
                'Loading certificate failed: %s',
                (new OpensslErrorQueue())->drain(),
            ));
        }

        return new self($certificate);
    }

    /**
     * @throws CredentialException
     */
    public static function fromDer(string $der): self
    {
        return self::fromPem(\sprintf(
            "-----BEGIN CERTIFICATE-----\n%s\n-----END CERTIFICATE-----",
            base64_encode($der),
        ));
    }

    /**
     * @throws CredentialException
     */
    public static function fromFile(string $path): self
    {
        $pem = @file_get_contents($path);

        if (false === $pem) {
            throw new CredentialException(\sprintf('Certificate file "%s" cannot be read.', $path));
        }

        return self::fromPem($pem);
    }

    public function toPem(): string
    {
        $exported = openssl_x509_export($this->certificate, $pem);
        \assert($exported && \is_string($pem));

        return $pem;
    }

    public function toDer(): string
    {
        $der = base64_decode(preg_replace('/-----[A-Z ]+-----|\s+/', '', $this->toPem()) ?? '', true);
        \assert(\is_string($der));

        return $der;
    }

    public function toBase64(): string
    {
        return base64_encode($this->toDer());
    }

    /**
     * Returns the lowercase hexadecimal digest of the DER encoding.
     *
     * @throws CredentialException
     */
    public function fingerprint(string $hashAlgorithm = 'sha256'): string
    {
        $fingerprint = openssl_x509_fingerprint($this->certificate, $hashAlgorithm);

        if (false === $fingerprint) {
            throw new CredentialException(\sprintf(
                'Computing certificate fingerprint failed: %s',
                (new OpensslErrorQueue())->drain(),
            ));
        }

        return $fingerprint;
    }

    public function equals(self $other): bool
    {
        return hash_equals($this->fingerprint(), $other->fingerprint());
    }

    public function isValidAt(\DateTimeInterface $instant): bool
    {
        return $instant >= $this->notBefore && $instant <= $this->notAfter;
    }
}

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

namespace Nexus\Cassini\Tests\Fixtures;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PrivateKey;

/**
 * Accessor for the key material committed under `tests/Fixtures/keys`.
 */
final readonly class Keys
{
    public const string RSA_FINGERPRINT_SHA256 = '62766f4723c0c6a3442d2bab53cd6a469aa4c5504c33862c40618f11ab0ea2c7';
    public const string ENCRYPTED_KEY_PASSPHRASE = 'cassini';

    public function path(string $file): string
    {
        return \sprintf('%s/keys/%s', __DIR__, $file);
    }

    public function pem(string $file): string
    {
        $contents = file_get_contents($this->path($file));
        \assert(\is_string($contents));

        return $contents;
    }

    public function rsaPrivateKey(): PrivateKey
    {
        return PrivateKey::fromFile($this->path('rsa.key'));
    }

    public function rsaCertificate(): Certificate
    {
        return Certificate::fromFile($this->path('rsa.crt'));
    }

    public function otherRsaPrivateKey(): PrivateKey
    {
        return PrivateKey::fromFile($this->path('rsa-other.key'));
    }

    public function otherRsaCertificate(): Certificate
    {
        return Certificate::fromFile($this->path('rsa-other.crt'));
    }

    public function ec256PrivateKey(): PrivateKey
    {
        return PrivateKey::fromFile($this->path('ec256.key'));
    }

    public function ec256Certificate(): Certificate
    {
        return Certificate::fromFile($this->path('ec256.crt'));
    }

    public function ec521PrivateKey(): PrivateKey
    {
        return PrivateKey::fromFile($this->path('ec521.key'));
    }

    public function ec521Certificate(): Certificate
    {
        return Certificate::fromFile($this->path('ec521.crt'));
    }
}

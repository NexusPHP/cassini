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

/**
 * Reader of the OpenSSL error queue.
 *
 * @internal
 */
final readonly class OpensslErrorQueue
{
    /**
     * Empties the queue and returns its messages joined, or a placeholder when it was already empty.
     */
    public function drain(): string
    {
        $errors = [];
        $error = openssl_error_string();

        while (false !== $error) {
            $errors[] = $error;
            $error = openssl_error_string();
        }

        return [] === $errors ? 'unknown OpenSSL error' : implode(', ', $errors);
    }
}

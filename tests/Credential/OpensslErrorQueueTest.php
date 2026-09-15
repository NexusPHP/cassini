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

namespace Nexus\Cassini\Tests\Credential;

use Nexus\Cassini\Credential\OpensslErrorQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(OpensslErrorQueue::class)]
final class OpensslErrorQueueTest extends TestCase
{
    public function testDrainWithoutPendingErrors(): void
    {
        $queue = new OpensslErrorQueue();
        $queue->drain();

        self::assertSame('unknown OpenSSL error', $queue->drain());
    }

    public function testDrainEmptiesPendingErrors(): void
    {
        @openssl_pkey_get_public('not a key');
        @openssl_pkey_get_public('still not a key');

        $message = (new OpensslErrorQueue())->drain();

        self::assertStringStartsWith('error:', $message);
        self::assertStringContainsString(', error:', $message);
        self::assertFalse(openssl_error_string());
    }
}

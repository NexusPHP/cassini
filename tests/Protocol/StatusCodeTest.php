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

namespace Nexus\Cassini\Tests\Protocol;

use Nexus\Cassini\Protocol\StatusCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(StatusCode::class)]
final class StatusCodeTest extends TestCase
{
    public function testOnlyTheFourCodesOfTheSpecificationAreTopLevel(): void
    {
        $topLevel = array_values(array_filter(StatusCode::cases(), static fn(StatusCode $code): bool => $code->isTopLevel()));

        self::assertSame([StatusCode::Success, StatusCode::Requester, StatusCode::Responder, StatusCode::VersionMismatch], $topLevel);
    }
}

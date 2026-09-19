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

namespace Nexus\Cassini\Exception;

/**
 * Failure while carrying a SAML message over a protocol binding.
 */
final class BindingException extends \RuntimeException implements ExceptionInterface
{
}

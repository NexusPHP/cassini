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

namespace Nexus\Cassini\Binding;

use Nexus\Cassini\Exception\ExceptionInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Binding that sends a SAML protocol message through the user agent.
 */
interface MessageEncoderInterface
{
    /**
     * Returns the HTTP response that makes the user agent deliver the message to the destination.
     *
     * @param \DOMElement $message Document element of a finished message
     *
     * @throws ExceptionInterface
     */
    public function encode(\DOMElement $message, string $destination, ?string $relayState = null): ResponseInterface;
}

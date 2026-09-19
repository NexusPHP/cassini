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
use Psr\Http\Message\ServerRequestInterface;

/**
 * Binding that receives a SAML protocol message from the user agent.
 */
interface MessageDecoderInterface
{
    /**
     * Reads the message from the request alone, with no network access.
     *
     * @throws ExceptionInterface
     */
    public function decode(ServerRequestInterface $request): InboundMessage;
}

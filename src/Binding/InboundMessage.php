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

use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\Element;

/**
 * SAML protocol message received over a binding, not yet verified.
 */
final readonly class InboundMessage
{
    public function __construct(
        public Binding $binding,
        public Element $message,
        public ?string $relayState = null,
        public ?RedirectSignature $querySignature = null,
    ) {
    }
}

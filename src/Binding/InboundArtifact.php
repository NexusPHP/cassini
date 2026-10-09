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

/**
 * SAML artifact received over the HTTP-Artifact binding, not yet resolved.
 */
final readonly class InboundArtifact
{
    public function __construct(
        public Artifact $artifact,
        public ?string $relayState = null,
    ) {
    }
}

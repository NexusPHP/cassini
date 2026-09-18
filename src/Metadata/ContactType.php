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

namespace Nexus\Cassini\Metadata;

/**
 * Kind of contact an entity publishes.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.3.2.2
 */
enum ContactType: string
{
    case Technical = 'technical';
    case Support = 'support';
    case Administrative = 'administrative';
    case Billing = 'billing';
    case Other = 'other';
}

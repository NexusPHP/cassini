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

namespace Nexus\Cassini\Assertion;

/**
 * Subject confirmation method URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-profiles-2.0-os.pdf SAML profiles §3
 */
enum ConfirmationMethod: string
{
    case Bearer = 'urn:oasis:names:tc:SAML:2.0:cm:bearer';
    case HolderOfKey = 'urn:oasis:names:tc:SAML:2.0:cm:holder-of-key';
    case SenderVouches = 'urn:oasis:names:tc:SAML:2.0:cm:sender-vouches';
}

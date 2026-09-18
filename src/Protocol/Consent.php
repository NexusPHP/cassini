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

namespace Nexus\Cassini\Protocol;

/**
 * Consent identifier URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §8.4
 */
enum Consent: string
{
    case Unspecified = 'urn:oasis:names:tc:SAML:2.0:consent:unspecified';
    case Obtained = 'urn:oasis:names:tc:SAML:2.0:consent:obtained';
    case Prior = 'urn:oasis:names:tc:SAML:2.0:consent:prior';
    case CurrentImplicit = 'urn:oasis:names:tc:SAML:2.0:consent:current-implicit';
    case CurrentExplicit = 'urn:oasis:names:tc:SAML:2.0:consent:current-explicit';
    case Unavailable = 'urn:oasis:names:tc:SAML:2.0:consent:unavailable';
    case Inapplicable = 'urn:oasis:names:tc:SAML:2.0:consent:inapplicable';
}

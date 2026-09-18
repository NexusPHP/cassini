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
 * Attribute name format URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §8.2
 */
enum AttributeNameFormat: string
{
    case Unspecified = 'urn:oasis:names:tc:SAML:2.0:attrname-format:unspecified';
    case Uri = 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri';
    case Basic = 'urn:oasis:names:tc:SAML:2.0:attrname-format:basic';
}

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
 * Name identifier format URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §8.3
 */
enum NameIdFormat: string
{
    case Unspecified = 'urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified';
    case EmailAddress = 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress';
    case X509SubjectName = 'urn:oasis:names:tc:SAML:1.1:nameid-format:X509SubjectName';
    case WindowsDomainQualifiedName = 'urn:oasis:names:tc:SAML:1.1:nameid-format:WindowsDomainQualifiedName';
    case Kerberos = 'urn:oasis:names:tc:SAML:2.0:nameid-format:kerberos';
    case Entity = 'urn:oasis:names:tc:SAML:2.0:nameid-format:entity';
    case Persistent = 'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent';
    case Transient = 'urn:oasis:names:tc:SAML:2.0:nameid-format:transient';
    case Encrypted = 'urn:oasis:names:tc:SAML:2.0:nameid-format:encrypted';
}

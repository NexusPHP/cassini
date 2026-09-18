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
 * Status code URI defined by SAML 2.0, of which the first four are the permitted top-level codes.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.2.2.2
 */
enum StatusCode: string
{
    case Success = 'urn:oasis:names:tc:SAML:2.0:status:Success';
    case Requester = 'urn:oasis:names:tc:SAML:2.0:status:Requester';
    case Responder = 'urn:oasis:names:tc:SAML:2.0:status:Responder';
    case VersionMismatch = 'urn:oasis:names:tc:SAML:2.0:status:VersionMismatch';
    case AuthnFailed = 'urn:oasis:names:tc:SAML:2.0:status:AuthnFailed';
    case InvalidAttrNameOrValue = 'urn:oasis:names:tc:SAML:2.0:status:InvalidAttrNameOrValue';
    case InvalidNameIdPolicy = 'urn:oasis:names:tc:SAML:2.0:status:InvalidNameIDPolicy';
    case NoAuthnContext = 'urn:oasis:names:tc:SAML:2.0:status:NoAuthnContext';
    case NoAvailableIdp = 'urn:oasis:names:tc:SAML:2.0:status:NoAvailableIDP';
    case NoPassive = 'urn:oasis:names:tc:SAML:2.0:status:NoPassive';
    case NoSupportedIdp = 'urn:oasis:names:tc:SAML:2.0:status:NoSupportedIDP';
    case PartialLogout = 'urn:oasis:names:tc:SAML:2.0:status:PartialLogout';
    case ProxyCountExceeded = 'urn:oasis:names:tc:SAML:2.0:status:ProxyCountExceeded';
    case RequestDenied = 'urn:oasis:names:tc:SAML:2.0:status:RequestDenied';
    case RequestUnsupported = 'urn:oasis:names:tc:SAML:2.0:status:RequestUnsupported';
    case RequestVersionDeprecated = 'urn:oasis:names:tc:SAML:2.0:status:RequestVersionDeprecated';
    case RequestVersionTooHigh = 'urn:oasis:names:tc:SAML:2.0:status:RequestVersionTooHigh';
    case RequestVersionTooLow = 'urn:oasis:names:tc:SAML:2.0:status:RequestVersionTooLow';
    case ResourceNotRecognized = 'urn:oasis:names:tc:SAML:2.0:status:ResourceNotRecognized';
    case TooManyResponses = 'urn:oasis:names:tc:SAML:2.0:status:TooManyResponses';
    case UnknownAttrProfile = 'urn:oasis:names:tc:SAML:2.0:status:UnknownAttrProfile';
    case UnknownPrincipal = 'urn:oasis:names:tc:SAML:2.0:status:UnknownPrincipal';
    case UnsupportedBinding = 'urn:oasis:names:tc:SAML:2.0:status:UnsupportedBinding';

    public function isTopLevel(): bool
    {
        return \in_array($this, [self::Success, self::Requester, self::Responder, self::VersionMismatch], true);
    }
}

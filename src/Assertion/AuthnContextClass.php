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
 * Authentication context class URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-authn-context-2.0-os.pdf SAML authentication context §3.4
 */
enum AuthnContextClass: string
{
    case InternetProtocol = 'urn:oasis:names:tc:SAML:2.0:ac:classes:InternetProtocol';
    case InternetProtocolPassword = 'urn:oasis:names:tc:SAML:2.0:ac:classes:InternetProtocolPassword';
    case Kerberos = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Kerberos';
    case MobileOneFactorUnregistered = 'urn:oasis:names:tc:SAML:2.0:ac:classes:MobileOneFactorUnregistered';
    case MobileTwoFactorUnregistered = 'urn:oasis:names:tc:SAML:2.0:ac:classes:MobileTwoFactorUnregistered';
    case MobileOneFactorContract = 'urn:oasis:names:tc:SAML:2.0:ac:classes:MobileOneFactorContract';
    case MobileTwoFactorContract = 'urn:oasis:names:tc:SAML:2.0:ac:classes:MobileTwoFactorContract';
    case Password = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Password';
    case PasswordProtectedTransport = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport';
    case PreviousSession = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PreviousSession';
    case X509 = 'urn:oasis:names:tc:SAML:2.0:ac:classes:X509';
    case Pgp = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PGP';
    case Spki = 'urn:oasis:names:tc:SAML:2.0:ac:classes:SPKI';
    case XmlDsig = 'urn:oasis:names:tc:SAML:2.0:ac:classes:XMLDSig';
    case Smartcard = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Smartcard';
    case SmartcardPki = 'urn:oasis:names:tc:SAML:2.0:ac:classes:SmartcardPKI';
    case SoftwarePki = 'urn:oasis:names:tc:SAML:2.0:ac:classes:SoftwarePKI';
    case Telephony = 'urn:oasis:names:tc:SAML:2.0:ac:classes:Telephony';
    case NomadTelephony = 'urn:oasis:names:tc:SAML:2.0:ac:classes:NomadTelephony';
    case PersonalTelephony = 'urn:oasis:names:tc:SAML:2.0:ac:classes:PersonalTelephony';
    case AuthenticatedTelephony = 'urn:oasis:names:tc:SAML:2.0:ac:classes:AuthenticatedTelephony';
    case SecureRemotePassword = 'urn:oasis:names:tc:SAML:2.0:ac:classes:SecureRemotePassword';
    case TlsClient = 'urn:oasis:names:tc:SAML:2.0:ac:classes:TLSClient';
    case TimeSyncToken = 'urn:oasis:names:tc:SAML:2.0:ac:classes:TimeSyncToken';
    case Unspecified = 'urn:oasis:names:tc:SAML:2.0:ac:classes:unspecified';
}

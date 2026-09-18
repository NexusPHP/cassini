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
 * Protocol binding URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3
 */
enum Binding: string
{
    case Soap = 'urn:oasis:names:tc:SAML:2.0:bindings:SOAP';
    case Paos = 'urn:oasis:names:tc:SAML:2.0:bindings:PAOS';
    case HttpRedirect = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect';
    case HttpPost = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST';
    case HttpArtifact = 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Artifact';
    case Uri = 'urn:oasis:names:tc:SAML:2.0:bindings:URI';
}

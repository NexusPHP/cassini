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

use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Name of the query or form parameter that carries a SAML protocol message.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.4.4.1 and §3.5.4
 */
enum MessageParameter: string
{
    case Request = 'SAMLRequest';
    case Response = 'SAMLResponse';

    /**
     * @throws BindingException
     */
    public static function fromMessage(\DOMElement $message): self
    {
        $localName = XmlNamespace::Protocol->value === $message->namespaceURI ? $message->localName : null;

        return match ($localName) {
            'AssertionIDRequest',
            'SubjectQuery',
            'AuthnQuery',
            'AttributeQuery',
            'AuthzDecisionQuery',
            'AuthnRequest',
            'ArtifactResolve',
            'ManageNameIDRequest',
            'LogoutRequest',
            'NameIDMappingRequest' => self::Request,
            'Response',
            'ArtifactResponse',
            'ManageNameIDResponse',
            'LogoutResponse',
            'NameIDMappingResponse' => self::Response,
            default => throw new BindingException(
                \sprintf('Element <%s> is not a SAML protocol message.', $message->nodeName),
            ),
        };
    }
}

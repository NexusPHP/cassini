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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Proxying limits of an authentication request.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.4.1.2
 */
final readonly class Scoping
{
    /**
     * @param list<string> $requesterIds
     */
    public function __construct(
        public ?int $proxyCount = null,
        public ?IdpList $idpList = null,
        public array $requesterIds = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $idpList = $element->singleChild(XmlNamespace::Protocol, 'IDPList');

        return new self(
            $element->integerAttribute('ProxyCount'),
            null === $idpList ? null : IdpList::fromXml($idpList),
            $element->texts(XmlNamespace::Protocol, 'RequesterID'),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'Scoping')))
            ->attribute('ProxyCount', $this->proxyCount)
            ->append($this->idpList?->toXml($document))
            ->texts(XmlNamespace::Protocol, 'RequesterID', ...$this->requesterIds)
            ->node
        ;
    }
}

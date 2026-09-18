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
 * Identity providers a requester trusts.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.4.1.3
 */
final readonly class IdpList
{
    /**
     * @param non-empty-list<IdpEntry> $entries
     */
    public function __construct(
        public array $entries,
        public ?string $getComplete = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $entries = array_map(IdpEntry::fromXml(...), $element->children(XmlNamespace::Protocol, 'IDPEntry'));

        if ([] === $entries) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold at least one <samlp:IDPEntry>.',
                $element->node->nodeName,
            ));
        }

        return new self($entries, $element->singleChild(XmlNamespace::Protocol, 'GetComplete')?->requireText());
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'IDPList')))
            ->append(...array_map(
                static fn(IdpEntry $entry): \DOMElement => $entry->toXml($document),
                $this->entries,
            ))
            ->texts(XmlNamespace::Protocol, 'GetComplete', $this->getComplete)
            ->node
        ;
    }
}

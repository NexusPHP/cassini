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
        return new self(
            array_map(IdpEntry::fromXml(...), $element->requireChildren(XmlNamespace::Protocol, 'IDPEntry')),
            $element->singleChild(XmlNamespace::Protocol, 'GetComplete')?->requireText(),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $builder = ElementBuilder::appendTo($parent, XmlNamespace::Protocol, 'IDPList');

        foreach ($this->entries as $entry) {
            $entry->toXml($builder->node);
        }

        return $builder->text(XmlNamespace::Protocol, 'GetComplete', $this->getComplete)->node;
    }
}

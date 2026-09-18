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

namespace Nexus\Cassini\Metadata;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Organization responsible for an entity, with each text keyed by its `xml:lang`.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.3.2.1
 */
final readonly class Organization
{
    /**
     * @param array<string, string> $names
     * @param array<string, string> $displayNames
     * @param array<string, string> $urls
     * @param list<Element>         $extensions      Children of `<md:Extensions>`
     * @param array<string, string> $otherAttributes Values keyed by `{namespace}localName`
     */
    public function __construct(
        public array $names,
        public array $displayNames,
        public array $urls,
        public array $extensions = [],
        public array $otherAttributes = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->localizedTexts(XmlNamespace::Metadata, 'OrganizationName'),
            $element->localizedTexts(XmlNamespace::Metadata, 'OrganizationDisplayName'),
            $element->localizedTexts(XmlNamespace::Metadata, 'OrganizationURL'),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'Organization')))
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->localizedTexts(XmlNamespace::Metadata, 'OrganizationName', $this->names)
            ->localizedTexts(XmlNamespace::Metadata, 'OrganizationDisplayName', $this->displayNames)
            ->localizedTexts(XmlNamespace::Metadata, 'OrganizationURL', $this->urls)
            ->node
        ;
    }
}

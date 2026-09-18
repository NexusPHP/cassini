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
 * Service of a service provider and the attributes it asks for, with each text keyed by its `xml:lang`.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.4.1
 */
final readonly class AttributeConsumingService
{
    /**
     * @param array<string, string>    $names
     * @param list<RequestedAttribute> $requestedAttributes
     * @param array<string, string>    $descriptions
     */
    public function __construct(
        public int $index,
        public array $names,
        public array $requestedAttributes,
        public ?bool $isDefault = null,
        public array $descriptions = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->requireIntegerAttribute('index'),
            $element->localizedTexts(XmlNamespace::Metadata, 'ServiceName'),
            array_map(
                RequestedAttribute::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'RequestedAttribute'),
            ),
            $element->booleanAttribute('isDefault'),
            $element->localizedTexts(XmlNamespace::Metadata, 'ServiceDescription'),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'AttributeConsumingService')))
            ->attribute('index', $this->index)
            ->attribute('isDefault', $this->isDefault)
            ->localizedTexts(XmlNamespace::Metadata, 'ServiceName', $this->names)
            ->localizedTexts(XmlNamespace::Metadata, 'ServiceDescription', $this->descriptions)
            ->append(...array_map(
                static fn(RequestedAttribute $attribute): \DOMElement => $attribute->toXml($document),
                $this->requestedAttributes,
            ))
            ->node
        ;
    }
}

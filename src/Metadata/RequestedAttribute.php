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

use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Attribute a service provider asks for, where the values of the attribute name the only values it wants.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.4.2
 */
final readonly class RequestedAttribute
{
    public function __construct(
        public Attribute $attribute,
        public ?bool $isRequired = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(Attribute::fromXml($element), $element->booleanAttribute('isRequired'));
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $requested = $this->attribute->toXml($parent, XmlNamespace::Metadata, 'RequestedAttribute');

        return (new ElementBuilder($requested))->attribute('isRequired', $this->isRequired)->node;
    }
}

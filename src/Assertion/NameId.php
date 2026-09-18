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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Name identifier carried by `<saml:NameID>` and `<saml:Issuer>`.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.2.3
 */
final readonly class NameId
{
    public function __construct(
        public string $value,
        public null|NameIdFormat|string $format = null,
        public ?string $nameQualifier = null,
        public ?string $spNameQualifier = null,
        public ?string $spProvidedId = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->requireText(),
            $element->enumAttribute('Format', NameIdFormat::class),
            $element->attribute('NameQualifier'),
            $element->attribute('SPNameQualifier'),
            $element->attribute('SPProvidedID'),
        );
    }

    public function toXml(\DOMDocument $document, string $localName = 'NameID'): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, $localName, $this->value)))
            ->attribute('NameQualifier', $this->nameQualifier)
            ->attribute('SPNameQualifier', $this->spNameQualifier)
            ->attribute('Format', $this->format)
            ->attribute('SPProvidedID', $this->spProvidedId)
            ->node
        ;
    }
}

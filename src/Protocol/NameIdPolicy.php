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

use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Constraints on the name identifier an authentication request asks for.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.4.1.1
 */
final readonly class NameIdPolicy
{
    public function __construct(
        public null|NameIdFormat|string $format = null,
        public ?string $spNameQualifier = null,
        public ?bool $allowCreate = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->enumAttribute('Format', NameIdFormat::class),
            $element->attribute('SPNameQualifier'),
            $element->booleanAttribute('AllowCreate'),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'NameIDPolicy')))
            ->attribute('Format', $this->format)
            ->attribute('SPNameQualifier', $this->spNameQualifier)
            ->attribute('AllowCreate', $this->allowCreate)
            ->node
        ;
    }
}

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
 * Statement that the subject is associated with the given attributes.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.3
 */
final readonly class AttributeStatement
{
    /**
     * @param non-empty-list<Attribute> $attributes
     */
    public function __construct(public array $attributes)
    {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedAttribute', 'must be decrypted first');

        return new self(array_map(
            Attribute::fromXml(...),
            $element->requireChildren(XmlNamespace::Assertion, 'Attribute'),
        ));
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $statement = ElementBuilder::appendTo($parent, XmlNamespace::Assertion, 'AttributeStatement')->node;

        foreach ($this->attributes as $attribute) {
            $attribute->toXml($statement);
        }

        return $statement;
    }
}

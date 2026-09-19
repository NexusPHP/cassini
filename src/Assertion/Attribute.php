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
 * Named attribute of a subject, where a value is text, `null` for `xsi:nil`,
 * or the `<saml:AttributeValue>` element when its content is structured.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.3.1
 */
final readonly class Attribute
{
    /**
     * @param list<null|Element|string> $values
     * @param array<string, string>     $otherAttributes Values keyed by `{namespace}localName`
     */
    public function __construct(
        public string $name,
        public array $values = [],
        public null|AttributeNameFormat|string $nameFormat = null,
        public ?string $friendlyName = null,
        public array $otherAttributes = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->requireAttribute('Name'),
            array_map(
                static function (Element $value): null|Element|string {
                    $nil = $value->node->getAttributeNS(XmlNamespace::SchemaInstance->value, 'nil');

                    if (\in_array($nil, ['true', '1'], true)) {
                        if ('' !== $value->node->textContent || null !== $value->node->firstElementChild) {
                            throw new XmlException(\sprintf(
                                'Element <%s> is nil and must be empty.',
                                $value->node->nodeName,
                            ));
                        }

                        return null;
                    }

                    return null === $value->node->firstElementChild ? $value->text() : $value;
                },
                $element->children(XmlNamespace::Assertion, 'AttributeValue'),
            ),
            $element->enumAttribute('NameFormat', AttributeNameFormat::class),
            $element->attribute('FriendlyName'),
            $element->otherAttributes(),
        );
    }

    public function toXml(
        \DOMNode $parent,
        XmlNamespace $namespace = XmlNamespace::Assertion,
        string $localName = 'Attribute',
    ): \DOMElement {
        $builder = ElementBuilder::appendTo($parent, $namespace, $localName)
            ->attribute('Name', $this->name)
            ->attribute('NameFormat', $this->nameFormat)
            ->attribute('FriendlyName', $this->friendlyName)
            ->otherAttributes($this->otherAttributes)
        ;

        foreach ($this->values as $value) {
            if ($value instanceof Element) {
                $builder->import($value);

                continue;
            }

            $text = ElementBuilder::appendTo($builder->node, XmlNamespace::Assertion, 'AttributeValue', $value ?? '');

            if (null === $value) {
                $text->node->setAttributeNS(
                    XmlNamespace::SchemaInstance->value,
                    XmlNamespace::SchemaInstance->qualify('nil'),
                    'true',
                );
            }
        }

        return $builder->node;
    }
}

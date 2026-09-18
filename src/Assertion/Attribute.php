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
     */
    public function __construct(
        public string $name,
        public array $values = [],
        public null|AttributeNameFormat|string $nameFormat = null,
        public ?string $friendlyName = null,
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
                        return null;
                    }

                    return null === $value->node->firstElementChild ? $value->text() : $value;
                },
                $element->children(XmlNamespace::Assertion, 'AttributeValue'),
            ),
            $element->enumAttribute('NameFormat', AttributeNameFormat::class),
            $element->attribute('FriendlyName'),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'Attribute')))
            ->attribute('Name', $this->name)
            ->attribute('NameFormat', $this->nameFormat)
            ->attribute('FriendlyName', $this->friendlyName)
            ->append(...array_map(
                fn(null|Element|string $value): \DOMElement => $this->valueToXml($document, $value),
                $this->values,
            ))
            ->node
        ;
    }

    private function valueToXml(\DOMDocument $document, null|Element|string $value): \DOMElement
    {
        if ($value instanceof Element) {
            $imported = $document->importNode($value->node, true);
            \assert($imported instanceof \DOMElement);

            $this->declareTypePrefixes($value->node, $imported);

            return $imported;
        }

        $element = XmlNamespace::Assertion->element($document, 'AttributeValue', $value ?? '');

        if (null === $value) {
            $element->setAttributeNS(
                XmlNamespace::SchemaInstance->value,
                XmlNamespace::SchemaInstance->qualify('nil'),
                'true',
            );
        }

        return $element;
    }

    /**
     * Declares on `$imported` the prefixes that `xsi:type` values inside `$source` rely on,
     * which `importNode()` leaves behind on ancestors.
     */
    private function declareTypePrefixes(\DOMElement $source, \DOMElement $imported): void
    {
        foreach ([$source, ...$source->getElementsByTagName('*')] as $typed) {
            $prefix = strstr($typed->getAttributeNS(XmlNamespace::SchemaInstance->value, 'type'), ':', true);

            if (false === $prefix) {
                continue;
            }

            $namespace = $typed->lookupNamespaceURI($prefix);

            if (null !== $namespace) {
                $imported->setAttributeNS(
                    XmlNamespace::Xmlns->value,
                    XmlNamespace::Xmlns->qualify($prefix),
                    $namespace,
                );
            }
        }
    }
}

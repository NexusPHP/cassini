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

namespace Nexus\Cassini\Binding;

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * SOAP 1.1 envelope with one element in its body.
 *
 * @see https://www.w3.org/TR/2000/NOTE-SOAP-20000508/#_Toc478383494 SOAP 1.1 §4
 */
final readonly class SoapEnvelope
{
    public const string NEXT_ACTOR = 'http://schemas.xmlsoap.org/soap/actor/next';

    /**
     * @param list<Element> $headers Children of `<SOAP-ENV:Header>`
     */
    public function __construct(
        public Element $body,
        public array $headers = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->requireName(XmlNamespace::Soap, 'Envelope');
        $header = $element->singleChild(XmlNamespace::Soap, 'Header');
        $body = $element->requireChild(XmlNamespace::Soap, 'Body');
        $expected = null === $header ? [$body->node] : [$header->node, $body->node];
        $first = \array_slice($element->childElements(), 0, \count($expected));

        // SOAP 1.1 §4.1.1: the header comes first, and the body directly follows it.
        if (array_map(static fn(Element $child): \DOMElement => $child->node, $first) !== $expected) {
            throw new XmlException(\sprintf(
                'Element <%s> must start with its <SOAP-ENV:Header> and <SOAP-ENV:Body>.',
                $element->node->nodeName,
            ));
        }

        $children = $body->childElements();

        if (\count($children) !== 1 || trim($body->node->textContent) !== trim($children[0]->node->textContent)) {
            throw new XmlException(\sprintf('Element <%s> must hold exactly one element.', $body->node->nodeName));
        }

        return new self($children[0], $header?->childElements() ?? []);
    }

    /**
     * Header blocks that this node must understand (SOAP 1.1 §4.2.3).
     *
     * @return list<Element>
     */
    public function mandatoryHeaders(): array
    {
        return array_values(array_filter($this->headers, static function (Element $header): bool {
            $mustUnderstand = trim($header->node->getAttributeNS(XmlNamespace::Soap->value, 'mustUnderstand'));
            $actor = trim($header->node->getAttributeNS(XmlNamespace::Soap->value, 'actor'));
            $isMandatory = \in_array($mustUnderstand, ['1', 'true'], true);
            $isForThisNode = \in_array($actor, ['', self::NEXT_ACTOR], true);

            return $isMandatory && $isForThisNode;
        }));
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        return ElementBuilder::appendTo($parent, XmlNamespace::Soap, 'Envelope')
            ->wrap(XmlNamespace::Soap, 'Header', ...$this->headers)
            ->wrap(XmlNamespace::Soap, 'Body', $this->body)
            ->node
        ;
    }
}

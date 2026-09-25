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
 * SOAP 1.1 fault.
 *
 * @see https://www.w3.org/TR/2000/NOTE-SOAP-20000508/#_Toc478383507 SOAP 1.1 §4.4
 */
final readonly class SoapFault
{
    /**
     * @param SoapFaultCode|string $code   Code of SOAP 1.1, or the `faultcode` text of another node
     * @param ?Element             $detail Child of `<detail>`
     */
    public function __construct(
        public SoapFaultCode|string $code,
        public string $reason,
        public ?string $actor = null,
        public ?Element $detail = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->requireName(XmlNamespace::Soap, 'Fault');
        $texts = ['faultcode' => '', 'faultstring' => '', 'faultactor' => null];
        $detail = null;

        foreach ($element->childElements() as $child) {
            if (null !== $child->node->namespaceURI) {
                continue;
            }

            $name = (string) $child->node->localName;

            if ('detail' === $name) {
                $detail = $child->childElements()[0] ?? null;
            } elseif (\array_key_exists($name, $texts)) {
                $texts[$name] = $child->node->textContent;
            }
        }

        return new self($texts['faultcode'], $texts['faultstring'], $texts['faultactor'], $detail);
    }

    /**
     * Code and reason on one line, each cut to 200 characters, with control characters replaced.
     */
    public function summary(): string
    {
        $code = $this->code instanceof SoapFaultCode ? XmlNamespace::Soap->qualify($this->code->value) : $this->code;

        return \sprintf('%s: %s', $this->clean($code), $this->clean($this->reason));
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $fault = ElementBuilder::appendTo($parent, XmlNamespace::Soap, 'Fault');
        $code = $this->code instanceof SoapFaultCode ? XmlNamespace::Soap->qualify($this->code->value) : $this->code;
        $texts = ['faultcode' => $code, 'faultstring' => $this->reason, 'faultactor' => $this->actor];

        foreach ($texts as $name => $text) {
            if (null !== $text) {
                $this->appendText($fault->node, $name, $text);
            }
        }

        // SOAP 1.1 §4.4: a Client or Server fault about the body carries a detail element.
        if (null !== $this->detail || \in_array($this->code, [SoapFaultCode::Client, SoapFaultCode::Server], true)) {
            $document = $fault->node->ownerDocument;
            \assert(null !== $document);
            $detail = $document->createElement('detail');
            \assert($detail instanceof \DOMElement);
            $fault->node->appendChild($detail);
            (new ElementBuilder($detail))->import($this->detail);
        }

        return $fault->node;
    }

    private function appendText(\DOMElement $parent, string $name, string $text): void
    {
        $document = $parent->ownerDocument;
        \assert(null !== $document);
        $child = $document->createElement($name);
        \assert($child instanceof \DOMElement);
        $child->appendChild($document->createTextNode($text));
        $parent->appendChild($child);
    }

    private function clean(string $text): string
    {
        preg_match('/\A.{0,200}/su', $text, $match);

        return (string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $match[0] ?? '');
    }
}

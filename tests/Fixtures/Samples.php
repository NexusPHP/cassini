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

namespace Nexus\Cassini\Tests\Fixtures;

use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Builder of small SAML documents used across the XML layer tests.
 */
final readonly class Samples
{
    public const string RESPONSE_ID = '_response-1';
    public const string ASSERTION_ID = '_assertion-1';

    public function responseXml(): string
    {
        return <<<'XML'
            <samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_response-1" Version="2.0" IssueInstant="2026-09-15T12:00:00Z" Destination="https://sp.example.com/acs">
              <saml:Issuer>https://idp.example.com</saml:Issuer>
              <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
              <saml:Assertion xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" ID="_assertion-1" Version="2.0" IssueInstant="2026-09-15T12:00:00Z">
                <saml:Issuer>https://idp.example.com</saml:Issuer>
                <saml:Subject><saml:NameID Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">scott@example.org</saml:NameID></saml:Subject>
                <saml:AttributeStatement>
                  <saml:Attribute Name="mail"><saml:AttributeValue xsi:type="xs:string">scott@example.org</saml:AttributeValue></saml:Attribute>
                </saml:AttributeStatement>
              </saml:Assertion>
            </samlp:Response>
            XML;
    }

    public function response(): \DOMDocument
    {
        return (new DocumentLoader())->load($this->responseXml());
    }

    public function responseElement(\DOMDocument $document): \DOMElement
    {
        $element = $document->documentElement;
        \assert($element instanceof \DOMElement);

        return $element;
    }

    public function assertionElement(\DOMDocument $document): \DOMElement
    {
        $element = $document->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Assertion')->item(0);
        \assert($element instanceof \DOMElement);

        return $element;
    }

    /**
     * Parses a fragment with the `saml`, `samlp`, `md`, `ds`, `xsi` and `xs` prefixes already in scope.
     */
    public function element(string $fragment): Element
    {
        $document = (new DocumentLoader())->load(\sprintf(
            '<root xmlns:saml="%s" xmlns:samlp="%s" xmlns:md="%s" xmlns:ds="%s" xmlns:xsi="%s" xmlns:xs="%s">%s</root>',
            XmlNamespace::Assertion->value,
            XmlNamespace::Protocol->value,
            XmlNamespace::Metadata->value,
            XmlNamespace::Signature->value,
            XmlNamespace::SchemaInstance->value,
            XmlNamespace::Schema->value,
            $fragment,
        ));
        $element = $document->documentElement?->firstElementChild;
        \assert($element instanceof \DOMElement);

        return new Element($element);
    }

    /**
     * Removes the layout of an indented XML literal: the white space between tags and the line breaks inside a tag.
     */
    public function compact(string $xml): string
    {
        $withoutGaps = preg_replace('/>\s+</', '><', trim($xml));
        \assert(\is_string($withoutGaps));

        $singleLine = preg_replace('/\s*\n\s*/', ' ', $withoutGaps);
        \assert(\is_string($singleLine));

        return $singleLine;
    }

    public function serialize(\DOMElement $element): string
    {
        $xml = $element->ownerDocument?->saveXML($element);
        \assert(\is_string($xml));

        return $xml;
    }

    public function issuerElement(\DOMElement $parent): \DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && 'Issuer' === $child->localName) {
                return $child;
            }
        }

        throw new \LogicException('No <saml:Issuer> child.');
    }
}

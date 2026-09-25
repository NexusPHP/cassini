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

namespace Nexus\Cassini\Xml;

/**
 * XML namespace that the library reads and writes.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §1.2
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.1
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §1.2
 */
enum XmlNamespace: string
{
    case Assertion = 'urn:oasis:names:tc:SAML:2.0:assertion';
    case Protocol = 'urn:oasis:names:tc:SAML:2.0:protocol';
    case Metadata = 'urn:oasis:names:tc:SAML:2.0:metadata';
    case Signature = 'http://www.w3.org/2000/09/xmldsig#';
    case Encryption = 'http://www.w3.org/2001/04/xmlenc#';
    case Encryption11 = 'http://www.w3.org/2009/xmlenc11#';
    case ExclusiveCanonicalization = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    case Schema = 'http://www.w3.org/2001/XMLSchema';
    case SchemaInstance = 'http://www.w3.org/2001/XMLSchema-instance';
    case Xml = 'http://www.w3.org/XML/1998/namespace';
    case Xmlns = 'http://www.w3.org/2000/xmlns/';
    case Soap = 'http://schemas.xmlsoap.org/soap/envelope/';

    public function prefix(): string
    {
        return match ($this) {
            self::Assertion => 'saml',
            self::Protocol => 'samlp',
            self::Metadata => 'md',
            self::Signature => 'ds',
            self::Encryption => 'xenc',
            self::Encryption11 => 'xenc11',
            self::ExclusiveCanonicalization => 'ec',
            self::Schema => 'xs',
            self::SchemaInstance => 'xsi',
            self::Xml => 'xml',
            self::Xmlns => 'xmlns',
            self::Soap => 'SOAP-ENV',
        };
    }

    public function qualify(string $localName): string
    {
        return \sprintf('%s:%s', $this->prefix(), $localName);
    }

    public function element(\DOMDocument $document, string $localName, string $text = ''): \DOMElement
    {
        $element = $document->createElementNS($this->value, $this->qualify($localName));
        \assert($element instanceof \DOMElement);

        if ('' !== $text) {
            $element->appendChild($document->createTextNode($text));
        }

        return $element;
    }
}

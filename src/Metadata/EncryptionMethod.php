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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Encryption algorithm the holder of a key supports.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.1.1
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-EncryptionMethod XML Encryption §3.2
 */
final readonly class EncryptionMethod
{
    /**
     * @param ?int          $keySize    Size in bits
     * @param ?string       $oaepParams Base64 text
     * @param list<Element> $others
     */
    public function __construct(
        public string $algorithm,
        public ?int $keySize = null,
        public ?string $oaepParams = null,
        public array $others = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->requireAttribute('Algorithm'),
            $element->singleChild(XmlNamespace::Encryption, 'KeySize')?->integer(),
            $element->singleChild(XmlNamespace::Encryption, 'OAEPparams')?->requireText(),
            array_values(array_filter(
                $element->childElements(),
                static fn(Element $child): bool => XmlNamespace::Encryption->value !== $child->node->namespaceURI,
            )),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        return ElementBuilder::appendTo($parent, XmlNamespace::Metadata, 'EncryptionMethod')
            ->attribute('Algorithm', $this->algorithm)
            ->text(XmlNamespace::Encryption, 'KeySize', null === $this->keySize ? null : (string) $this->keySize)
            ->text(XmlNamespace::Encryption, 'OAEPparams', $this->oaepParams)
            ->importAll(...$this->others)
            ->node
        ;
    }
}

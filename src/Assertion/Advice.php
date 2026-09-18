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
 * Supporting information that a relying party may ignore.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.6.1
 */
final readonly class Advice
{
    /**
     * @param list<string>    $assertionIdRefs
     * @param list<string>    $assertionUriRefs
     * @param list<Assertion> $assertions
     * @param list<Element>   $encryptedAssertions
     * @param list<Element>   $others
     */
    public function __construct(
        public array $assertionIdRefs = [],
        public array $assertionUriRefs = [],
        public array $assertions = [],
        public array $encryptedAssertions = [],
        public array $others = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->texts(XmlNamespace::Assertion, 'AssertionIDRef'),
            $element->texts(XmlNamespace::Assertion, 'AssertionURIRef'),
            array_map(Assertion::fromXml(...), $element->children(XmlNamespace::Assertion, 'Assertion')),
            $element->children(XmlNamespace::Assertion, 'EncryptedAssertion'),
            array_values(array_filter(
                $element->childElements(),
                static fn(Element $child): bool => XmlNamespace::Assertion->value !== $child->node->namespaceURI,
            )),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'Advice')))
            ->texts(XmlNamespace::Assertion, 'AssertionIDRef', ...$this->assertionIdRefs)
            ->texts(XmlNamespace::Assertion, 'AssertionURIRef', ...$this->assertionUriRefs)
            ->append(...array_map(
                static fn(Assertion $assertion): \DOMElement => $assertion->toXml($document),
                $this->assertions,
            ))
            ->import(...$this->encryptedAssertions)
            ->import(...$this->others)
            ->node
        ;
    }
}

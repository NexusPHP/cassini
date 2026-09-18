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
 * Assertions that an authority relied on to make an authorization decision.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.4.3
 */
final readonly class Evidence
{
    /**
     * @param list<string>    $assertionIdRefs
     * @param list<string>    $assertionUriRefs
     * @param list<Assertion> $assertions
     * @param list<Element>   $encryptedAssertions
     */
    public function __construct(
        public array $assertionIdRefs = [],
        public array $assertionUriRefs = [],
        public array $assertions = [],
        public array $encryptedAssertions = [],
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
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'Evidence')))
            ->texts(XmlNamespace::Assertion, 'AssertionIDRef', ...$this->assertionIdRefs)
            ->texts(XmlNamespace::Assertion, 'AssertionURIRef', ...$this->assertionUriRefs)
            ->append(...array_map(
                static fn(Assertion $assertion): \DOMElement => $assertion->toXml($document),
                $this->assertions,
            ))
            ->import(...$this->encryptedAssertions)
            ->node
        ;
    }
}

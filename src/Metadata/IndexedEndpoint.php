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
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Indexed protocol endpoint of a role, carried by elements such as `<md:AssertionConsumerService>`.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.2.3
 */
final readonly class IndexedEndpoint
{
    /**
     * @param list<Element>         $content
     * @param array<string, string> $otherAttributes Values keyed by `{namespace}localName`
     */
    public function __construct(
        public int $index,
        public Binding|string $binding,
        public string $location,
        public ?bool $isDefault = null,
        public ?string $responseLocation = null,
        public array $content = [],
        public array $otherAttributes = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->requireIntegerAttribute('index'),
            $element->requireEnumAttribute('Binding', Binding::class),
            $element->requireAttribute('Location'),
            $element->booleanAttribute('isDefault'),
            $element->attribute('ResponseLocation'),
            $element->childElements(),
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMDocument $document, string $localName): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, $localName)))
            ->attribute('Binding', $this->binding)
            ->attribute('Location', $this->location)
            ->attribute('ResponseLocation', $this->responseLocation)
            ->attribute('index', $this->index)
            ->attribute('isDefault', $this->isDefault)
            ->otherAttributes($this->otherAttributes)
            ->import(...$this->content)
            ->node
        ;
    }
}

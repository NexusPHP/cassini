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

/**
 * Indexed protocol endpoint of a role, carried by elements such as `<md:AssertionConsumerService>`.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.2.3
 */
final readonly class IndexedEndpoint extends Endpoint
{
    /**
     * @param int<0, 65535>         $index
     * @param list<Element>         $content
     * @param array<string, string> $otherAttributes Values keyed by `{namespace}localName`
     */
    public function __construct(
        public int $index,
        Binding|string $binding,
        string $location,
        public ?bool $isDefault = null,
        ?string $responseLocation = null,
        array $content = [],
        array $otherAttributes = [],
    ) {
        parent::__construct($binding, $location, $responseLocation, $content, $otherAttributes);
    }

    /**
     * @throws XmlException
     */
    #[\Override]
    public static function fromXml(Element $element): self
    {
        $index = $element->requireIntegerAttribute('index');

        // SAML metadata §2.2.3: the index is an xs:unsignedShort.
        if ($index > 65535) {
            throw new XmlException(\sprintf(
                'Attribute "index" of <%s> must not exceed 65535.',
                $element->node->nodeName,
            ));
        }

        return new self(
            $index,
            $element->requireEnumAttribute('Binding', Binding::class),
            $element->requireAttribute('Location'),
            $element->booleanAttribute('isDefault'),
            $element->attribute('ResponseLocation'),
            $element->childElements(),
            $element->otherAttributes(),
        );
    }

    #[\Override]
    public function toXml(\DOMNode $parent, string $localName): \DOMElement
    {
        return (new ElementBuilder(parent::toXml($parent, $localName)))
            ->attribute('index', $this->index)
            ->attribute('isDefault', $this->isDefault)
            ->node
        ;
    }
}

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
 * Group of entities that share name identifiers, as the entity that owns the group publishes it.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.5
 */
final readonly class AffiliationDescriptor
{
    /**
     * @param non-empty-list<string> $affiliateMembers
     * @param list<KeyDescriptor>    $keyDescriptors
     * @param list<Element>          $extensions       Children of `<md:Extensions>`
     * @param array<string, string>  $otherAttributes  Values keyed by `{namespace}localName`
     */
    public function __construct(
        public string $affiliationOwnerId,
        public array $affiliateMembers,
        public array $keyDescriptors = [],
        public ?string $id = null,
        public ?\DateTimeImmutable $validUntil = null,
        public ?\DateInterval $cacheDuration = null,
        public array $extensions = [],
        public array $otherAttributes = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->requireName(XmlNamespace::Metadata, 'AffiliationDescriptor');
        $affiliateMembers = $element->texts(XmlNamespace::Metadata, 'AffiliateMember');

        if ([] === $affiliateMembers) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold at least one <md:AffiliateMember>.',
                $element->node->nodeName,
            ));
        }

        return new self(
            $element->requireAttribute('affiliationOwnerID'),
            $affiliateMembers,
            array_values(array_filter(
                array_map(KeyDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'KeyDescriptor')),
                static fn(KeyDescriptor $keyDescriptor): bool => [] !== $keyDescriptor->certificates,
            )),
            $element->attribute('ID'),
            $element->dateTimeAttribute('validUntil'),
            $element->durationAttribute('cacheDuration'),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'AffiliationDescriptor')))
            ->attribute('affiliationOwnerID', $this->affiliationOwnerId)
            ->attribute('ID', $this->id)
            ->attribute('validUntil', $this->validUntil)
            ->attribute('cacheDuration', $this->cacheDuration)
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->texts(XmlNamespace::Metadata, 'AffiliateMember', ...$this->affiliateMembers)
            ->append(...array_map(
                static fn(KeyDescriptor $keyDescriptor): ?\DOMElement => [] === $keyDescriptor->certificates
                    ? null
                    : $keyDescriptor->toXml($document),
                $this->keyDescriptors,
            ))
            ->node
        ;
    }
}

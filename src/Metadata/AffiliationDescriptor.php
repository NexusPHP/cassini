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

        return new self(
            $element->requireAttribute('affiliationOwnerID'),
            $element->requireTexts(XmlNamespace::Metadata, 'AffiliateMember'),
            array_map(KeyDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'KeyDescriptor')),
            $element->attribute('ID'),
            $element->dateTimeAttribute('validUntil'),
            $element->durationAttribute('cacheDuration'),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $affiliation = ElementBuilder::appendTo($parent, XmlNamespace::Metadata, 'AffiliationDescriptor')
            ->attribute('affiliationOwnerID', $this->affiliationOwnerId)
            ->attribute('ID', $this->id)
            ->attribute('validUntil', $this->validUntil)
            ->attribute('cacheDuration', $this->cacheDuration)
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->texts(XmlNamespace::Metadata, 'AffiliateMember', ...$this->affiliateMembers)
            ->node
        ;

        foreach ($this->keyDescriptors as $keyDescriptor) {
            $keyDescriptor->toXml($affiliation);
        }

        return $affiliation;
    }
}

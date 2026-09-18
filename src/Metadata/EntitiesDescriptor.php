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
 * Named group of entities and of nested groups, as a federation publishes it.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.3.1
 */
final readonly class EntitiesDescriptor
{
    /**
     * @param list<EntityDescriptor> $entities
     * @param list<self>             $groups
     * @param list<Element>          $extensions Children of `<md:Extensions>`
     */
    public function __construct(
        public array $entities = [],
        public array $groups = [],
        public ?string $name = null,
        public ?string $id = null,
        public ?\DateTimeImmutable $validUntil = null,
        public ?\DateInterval $cacheDuration = null,
        public array $extensions = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $element->requireName(XmlNamespace::Metadata, 'EntitiesDescriptor');

        return new self(
            array_map(EntityDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'EntityDescriptor')),
            array_map(self::fromXml(...), $element->children(XmlNamespace::Metadata, 'EntitiesDescriptor')),
            $element->attribute('Name'),
            $element->attribute('ID'),
            $element->dateTimeAttribute('validUntil'),
            $element->durationAttribute('cacheDuration'),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
        );
    }

    /**
     * Returns the entity with the identifier from this group or a nested group, which must not hold it more than once.
     *
     * @throws XmlException
     */
    public function entity(string $entityId): ?EntityDescriptor
    {
        $matches = $this->entitiesWithId($entityId);

        if (\count($matches) > 1) {
            throw new XmlException(\sprintf('Entity "%s" occurs more than once in the group.', $entityId));
        }

        return $matches[0] ?? null;
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'EntitiesDescriptor')))
            ->attribute('ID', $this->id)
            ->attribute('validUntil', $this->validUntil)
            ->attribute('cacheDuration', $this->cacheDuration)
            ->attribute('Name', $this->name)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->append(...array_map(
                static fn(EntityDescriptor $entity): \DOMElement => $entity->toXml($document),
                $this->entities,
            ))
            ->append(...array_map(
                static fn(self $group): \DOMElement => $group->toXml($document),
                $this->groups,
            ))
            ->node
        ;
    }

    /**
     * @return list<EntityDescriptor>
     */
    private function entitiesWithId(string $entityId): array
    {
        $matches = array_values(array_filter(
            $this->entities,
            static fn(EntityDescriptor $entity): bool => $entity->entityId === $entityId,
        ));

        foreach ($this->groups as $group) {
            $matches = [...$matches, ...$group->entitiesWithId($entityId)];
        }

        return $matches;
    }
}

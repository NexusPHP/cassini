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
 * Metadata of one SAML entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.3.2
 */
final readonly class EntityDescriptor
{
    /**
     * @param list<IdpSsoDescriptor>             $idpSsoDescriptors
     * @param list<SpSsoDescriptor>              $spSsoDescriptors
     * @param list<AuthnAuthorityDescriptor>     $authnAuthorityDescriptors
     * @param list<AttributeAuthorityDescriptor> $attributeAuthorityDescriptors
     * @param list<PdpDescriptor>                $pdpDescriptors
     * @param list<Element>                      $otherRoleDescriptors          Roles of an extension type
     * @param list<ContactPerson>                $contactPersons
     * @param list<AdditionalMetadataLocation>   $additionalMetadataLocations
     * @param list<Element>                      $extensions                    Children of `<md:Extensions>`
     * @param array<string, string>              $otherAttributes               Values keyed by `{namespace}localName`
     */
    public function __construct(
        public string $entityId,
        public array $idpSsoDescriptors = [],
        public array $spSsoDescriptors = [],
        public array $authnAuthorityDescriptors = [],
        public array $attributeAuthorityDescriptors = [],
        public array $pdpDescriptors = [],
        public array $otherRoleDescriptors = [],
        public ?AffiliationDescriptor $affiliationDescriptor = null,
        public ?Organization $organization = null,
        public array $contactPersons = [],
        public array $additionalMetadataLocations = [],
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
        $element->requireName(XmlNamespace::Metadata, 'EntityDescriptor');
        $organization = $element->singleChild(XmlNamespace::Metadata, 'Organization');
        $affiliation = $element->singleChild(XmlNamespace::Metadata, 'AffiliationDescriptor');

        return new self(
            $element->requireAttribute('entityID'),
            array_map(IdpSsoDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'IDPSSODescriptor')),
            array_map(SpSsoDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'SPSSODescriptor')),
            array_map(
                AuthnAuthorityDescriptor::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AuthnAuthorityDescriptor'),
            ),
            array_map(
                AttributeAuthorityDescriptor::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AttributeAuthorityDescriptor'),
            ),
            array_map(PdpDescriptor::fromXml(...), $element->children(XmlNamespace::Metadata, 'PDPDescriptor')),
            $element->children(XmlNamespace::Metadata, 'RoleDescriptor'),
            null === $affiliation ? null : AffiliationDescriptor::fromXml($affiliation),
            null === $organization ? null : Organization::fromXml($organization),
            array_map(ContactPerson::fromXml(...), $element->children(XmlNamespace::Metadata, 'ContactPerson')),
            array_map(
                AdditionalMetadataLocation::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AdditionalMetadataLocation'),
            ),
            $element->attribute('ID'),
            $element->dateTimeAttribute('validUntil'),
            $element->durationAttribute('cacheDuration'),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMNode $parent): \DOMElement
    {
        $entity = ElementBuilder::appendTo($parent, XmlNamespace::Metadata, 'EntityDescriptor')
            ->attribute('entityID', $this->entityId)
            ->attribute('ID', $this->id)
            ->attribute('validUntil', $this->validUntil)
            ->attribute('cacheDuration', $this->cacheDuration)
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->importAll(...$this->otherRoleDescriptors)
            ->node
        ;
        $roles = [
            ...$this->idpSsoDescriptors,
            ...$this->spSsoDescriptors,
            ...$this->authnAuthorityDescriptors,
            ...$this->attributeAuthorityDescriptors,
            ...$this->pdpDescriptors,
        ];

        foreach ($roles as $role) {
            $role->toXml($entity);
        }

        $this->affiliationDescriptor?->toXml($entity);
        $this->organization?->toXml($entity);

        foreach ([...$this->contactPersons, ...$this->additionalMetadataLocations] as $member) {
            $member->toXml($entity);
        }

        return $entity;
    }
}

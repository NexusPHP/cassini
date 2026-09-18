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
     * @param list<ContactPerson>                $contactPersons
     * @param list<Element>                      $extensions                    Children of `<md:Extensions>`
     * @param list<AuthnAuthorityDescriptor>     $authnAuthorityDescriptors
     * @param list<AttributeAuthorityDescriptor> $attributeAuthorityDescriptors
     * @param list<PdpDescriptor>                $pdpDescriptors
     * @param list<Element>                      $roleDescriptors               Roles of an extension type
     * @param list<AdditionalMetadataLocation>   $additionalMetadataLocations
     * @param array<string, string>              $otherAttributes               Values keyed by `{namespace}localName`
     */
    public function __construct(
        public string $entityId,
        public array $idpSsoDescriptors = [],
        public array $spSsoDescriptors = [],
        public ?Organization $organization = null,
        public array $contactPersons = [],
        public ?string $id = null,
        public ?\DateTimeImmutable $validUntil = null,
        public ?\DateInterval $cacheDuration = null,
        public array $extensions = [],
        public array $authnAuthorityDescriptors = [],
        public array $attributeAuthorityDescriptors = [],
        public array $pdpDescriptors = [],
        public array $roleDescriptors = [],
        public ?AffiliationDescriptor $affiliationDescriptor = null,
        public array $additionalMetadataLocations = [],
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
            null === $organization ? null : Organization::fromXml($organization),
            array_map(ContactPerson::fromXml(...), $element->children(XmlNamespace::Metadata, 'ContactPerson')),
            $element->attribute('ID'),
            $element->dateTimeAttribute('validUntil'),
            $element->durationAttribute('cacheDuration'),
            $element->singleChild(XmlNamespace::Metadata, 'Extensions')?->childElements() ?? [],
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
            array_map(
                AdditionalMetadataLocation::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AdditionalMetadataLocation'),
            ),
            $element->otherAttributes(),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'EntityDescriptor')))
            ->attribute('entityID', $this->entityId)
            ->attribute('ID', $this->id)
            ->attribute('validUntil', $this->validUntil)
            ->attribute('cacheDuration', $this->cacheDuration)
            ->otherAttributes($this->otherAttributes)
            ->wrap(XmlNamespace::Metadata, 'Extensions', ...$this->extensions)
            ->import(...$this->roleDescriptors)
            ->append(...array_map(
                static fn(AbstractRoleDescriptor $role): \DOMElement => $role->toXml($document),
                [
                    ...$this->idpSsoDescriptors,
                    ...$this->spSsoDescriptors,
                    ...$this->authnAuthorityDescriptors,
                    ...$this->attributeAuthorityDescriptors,
                    ...$this->pdpDescriptors,
                ],
            ))
            ->append($this->affiliationDescriptor?->toXml($document), $this->organization?->toXml($document))
            ->append(...array_map(
                static fn(ContactPerson $person): \DOMElement => $person->toXml($document),
                $this->contactPersons,
            ))
            ->append(...array_map(
                static fn(AdditionalMetadataLocation $location): \DOMElement => $location->toXml($document),
                $this->additionalMetadataLocations,
            ))
            ->node
        ;
    }
}

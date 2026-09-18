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

use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Identity provider role of an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.3
 */
final readonly class IdpSsoDescriptor extends AbstractSsoDescriptor
{
    /**
     * @param non-empty-list<Endpoint>  $singleSignOnServices
     * @param list<KeyDescriptor>       $keyDescriptors
     * @param list<Endpoint>            $singleLogoutServices
     * @param list<IndexedEndpoint>     $artifactResolutionServices
     * @param list<NameIdFormat|string> $nameIdFormats
     * @param non-empty-list<string>    $protocolSupportEnumeration
     * @param list<Endpoint>            $manageNameIdServices
     * @param list<Element>             $extensions                 Children of `<md:Extensions>`
     * @param list<ContactPerson>       $contactPersons
     * @param array<string, string>     $otherAttributes            Values keyed by `{namespace}localName`
     * @param list<Endpoint>            $nameIdMappingServices
     * @param list<Endpoint>            $assertionIdRequestServices
     * @param list<string>              $attributeProfiles
     * @param list<Attribute>           $attributes
     */
    public function __construct(
        public array $singleSignOnServices,
        array $keyDescriptors = [],
        array $singleLogoutServices = [],
        array $artifactResolutionServices = [],
        array $nameIdFormats = [],
        array $protocolSupportEnumeration = [XmlNamespace::Protocol->value],
        ?string $id = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateInterval $cacheDuration = null,
        ?string $errorUrl = null,
        array $manageNameIdServices = [],
        array $extensions = [],
        ?Organization $organization = null,
        array $contactPersons = [],
        array $otherAttributes = [],
        public ?bool $wantAuthnRequestsSigned = null,
        public array $nameIdMappingServices = [],
        public array $assertionIdRequestServices = [],
        public array $attributeProfiles = [],
        public array $attributes = [],
    ) {
        parent::__construct(
            $keyDescriptors,
            $singleLogoutServices,
            $artifactResolutionServices,
            $nameIdFormats,
            $protocolSupportEnumeration,
            $id,
            $validUntil,
            $cacheDuration,
            $errorUrl,
            $manageNameIdServices,
            $extensions,
            $organization,
            $contactPersons,
            $otherAttributes,
        );
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $role = self::readSsoRole($element, 'IDPSSODescriptor');
        $singleSignOnServices = array_map(
            Endpoint::fromXml(...),
            $element->children(XmlNamespace::Metadata, 'SingleSignOnService'),
        );

        if ([] === $singleSignOnServices) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold at least one <md:SingleSignOnService>.',
                $element->node->nodeName,
            ));
        }

        return new self(
            $singleSignOnServices,
            ...$role,
            wantAuthnRequestsSigned: $element->booleanAttribute('WantAuthnRequestsSigned'),
            nameIdMappingServices: array_map(
                Endpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'NameIDMappingService'),
            ),
            assertionIdRequestServices: array_map(
                Endpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AssertionIDRequestService'),
            ),
            attributeProfiles: $element->texts(XmlNamespace::Metadata, 'AttributeProfile'),
            attributes: array_map(
                Attribute::fromXml(...),
                $element->children(XmlNamespace::Assertion, 'Attribute'),
            ),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildSsoRole($document, 'IDPSSODescriptor')
            ->attribute('WantAuthnRequestsSigned', $this->wantAuthnRequestsSigned)
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml($document, 'SingleSignOnService'),
                $this->singleSignOnServices,
            ))
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml($document, 'NameIDMappingService'),
                $this->nameIdMappingServices,
            ))
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml(
                    $document,
                    'AssertionIDRequestService',
                ),
                $this->assertionIdRequestServices,
            ))
            ->texts(XmlNamespace::Metadata, 'AttributeProfile', ...$this->attributeProfiles)
            ->append(...array_map(
                static fn(Attribute $attribute): \DOMElement => $attribute->toXml($document),
                $this->attributes,
            ))
            ->node
        ;
    }
}

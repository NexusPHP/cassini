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
 * Attribute authority role of an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.7
 */
final readonly class AttributeAuthorityDescriptor extends AbstractRoleDescriptor
{
    /**
     * @param non-empty-list<Endpoint>  $attributeServices
     * @param list<KeyDescriptor>       $keyDescriptors
     * @param non-empty-list<string>    $protocolSupportEnumeration
     * @param list<Element>             $extensions                 Children of `<md:Extensions>`
     * @param list<ContactPerson>       $contactPersons
     * @param array<string, string>     $otherAttributes            Values keyed by `{namespace}localName`
     * @param list<Endpoint>            $assertionIdRequestServices
     * @param list<NameIdFormat|string> $nameIdFormats
     * @param list<string>              $attributeProfiles
     * @param list<Attribute>           $attributes
     */
    public function __construct(
        public array $attributeServices,
        array $keyDescriptors = [],
        array $protocolSupportEnumeration = [XmlNamespace::Protocol->value],
        ?string $id = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateInterval $cacheDuration = null,
        ?string $errorUrl = null,
        array $extensions = [],
        ?Organization $organization = null,
        array $contactPersons = [],
        array $otherAttributes = [],
        public array $assertionIdRequestServices = [],
        public array $nameIdFormats = [],
        public array $attributeProfiles = [],
        public array $attributes = [],
    ) {
        parent::__construct(
            $keyDescriptors,
            $protocolSupportEnumeration,
            $id,
            $validUntil,
            $cacheDuration,
            $errorUrl,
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
        $role = self::readRole($element, 'AttributeAuthorityDescriptor');

        return new self(
            array_map(Endpoint::fromXml(...), $element->requireChildren(XmlNamespace::Metadata, 'AttributeService')),
            ...$role,
            assertionIdRequestServices: array_map(
                Endpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AssertionIDRequestService'),
            ),
            nameIdFormats: $element->enumTexts(XmlNamespace::Metadata, 'NameIDFormat', NameIdFormat::class),
            attributeProfiles: $element->texts(XmlNamespace::Metadata, 'AttributeProfile'),
            attributes: array_map(
                Attribute::fromXml(...),
                $element->children(XmlNamespace::Assertion, 'Attribute'),
            ),
        );
    }

    #[\Override]
    public function toXml(\DOMNode $parent): \DOMElement
    {
        $builder = $this->buildRole($parent, 'AttributeAuthorityDescriptor');

        foreach ($this->attributeServices as $endpoint) {
            $endpoint->toXml($builder->node, 'AttributeService');
        }

        foreach ($this->assertionIdRequestServices as $endpoint) {
            $endpoint->toXml($builder->node, 'AssertionIDRequestService');
        }

        $builder
            ->texts(XmlNamespace::Metadata, 'NameIDFormat', ...$this->nameIdFormats)
            ->texts(XmlNamespace::Metadata, 'AttributeProfile', ...$this->attributeProfiles)
        ;

        foreach ($this->attributes as $attribute) {
            $attribute->toXml($builder->node);
        }

        return $builder->node;
    }
}

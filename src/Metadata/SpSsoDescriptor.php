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

use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Service provider role of an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.4
 */
final readonly class SpSsoDescriptor extends AbstractSsoDescriptor
{
    /**
     * @param non-empty-list<IndexedEndpoint> $assertionConsumerServices
     * @param list<KeyDescriptor>             $keyDescriptors
     * @param list<IndexedEndpoint>           $artifactResolutionServices
     * @param list<Endpoint>                  $singleLogoutServices
     * @param list<Endpoint>                  $manageNameIdServices
     * @param list<NameIdFormat|string>       $nameIdFormats
     * @param non-empty-list<string>          $protocolSupportEnumeration
     * @param list<Element>                   $extensions                 Children of `<md:Extensions>`
     * @param list<ContactPerson>             $contactPersons
     * @param array<string, string>           $otherAttributes            Values keyed by `{namespace}localName`
     * @param list<AttributeConsumingService> $attributeConsumingServices
     */
    public function __construct(
        public array $assertionConsumerServices,
        array $keyDescriptors = [],
        array $artifactResolutionServices = [],
        array $singleLogoutServices = [],
        array $manageNameIdServices = [],
        array $nameIdFormats = [],
        array $protocolSupportEnumeration = [XmlNamespace::Protocol->value],
        ?string $id = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateInterval $cacheDuration = null,
        ?string $errorUrl = null,
        array $extensions = [],
        ?Organization $organization = null,
        array $contactPersons = [],
        array $otherAttributes = [],
        public ?bool $authnRequestsSigned = null,
        public ?bool $wantAssertionsSigned = null,
        public array $attributeConsumingServices = [],
    ) {
        parent::__construct(
            $keyDescriptors,
            $artifactResolutionServices,
            $singleLogoutServices,
            $manageNameIdServices,
            $nameIdFormats,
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
        $role = self::readSsoRole($element, 'SPSSODescriptor');

        return new self(
            array_map(
                IndexedEndpoint::fromXml(...),
                $element->requireChildren(XmlNamespace::Metadata, 'AssertionConsumerService'),
            ),
            ...$role,
            authnRequestsSigned: $element->booleanAttribute('AuthnRequestsSigned'),
            wantAssertionsSigned: $element->booleanAttribute('WantAssertionsSigned'),
            attributeConsumingServices: array_map(
                AttributeConsumingService::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'AttributeConsumingService'),
            ),
        );
    }

    /**
     * Returns the assertion consumer service with the index, or the default one when no index is given.
     *
     * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.2.3
     */
    public function assertionConsumerService(?int $index = null): ?IndexedEndpoint
    {
        if (null !== $index) {
            foreach ($this->assertionConsumerServices as $endpoint) {
                if ($endpoint->index === $index) {
                    return $endpoint;
                }
            }

            return null;
        }

        $firstWithoutFlag = null;

        foreach ($this->assertionConsumerServices as $endpoint) {
            if (true === $endpoint->isDefault) {
                return $endpoint;
            }

            if (null === $endpoint->isDefault) {
                $firstWithoutFlag ??= $endpoint;
            }
        }

        return $firstWithoutFlag ?? $this->assertionConsumerServices[0];
    }

    #[\Override]
    public function toXml(\DOMNode $parent): \DOMElement
    {
        $role = $this->buildSsoRole($parent, 'SPSSODescriptor')
            ->attribute('AuthnRequestsSigned', $this->authnRequestsSigned)
            ->attribute('WantAssertionsSigned', $this->wantAssertionsSigned)
            ->node
        ;

        foreach ($this->assertionConsumerServices as $endpoint) {
            $endpoint->toXml($role, 'AssertionConsumerService');
        }

        foreach ($this->attributeConsumingServices as $service) {
            $service->toXml($role);
        }

        return $role;
    }
}

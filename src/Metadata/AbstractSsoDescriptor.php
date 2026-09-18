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
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Base of the single sign-on roles of an entity.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.2
 */
abstract readonly class AbstractSsoDescriptor extends AbstractRoleDescriptor
{
    /**
     * @param list<KeyDescriptor>       $keyDescriptors
     * @param list<Endpoint>            $singleLogoutServices
     * @param list<IndexedEndpoint>     $artifactResolutionServices
     * @param list<NameIdFormat|string> $nameIdFormats
     * @param non-empty-list<string>    $protocolSupportEnumeration
     * @param list<Endpoint>            $manageNameIdServices
     * @param list<Element>             $extensions                 Children of `<md:Extensions>`
     * @param list<ContactPerson>       $contactPersons
     * @param array<string, string>     $otherAttributes            Values keyed by `{namespace}localName`
     */
    public function __construct(
        array $keyDescriptors = [],
        public array $singleLogoutServices = [],
        public array $artifactResolutionServices = [],
        public array $nameIdFormats = [],
        array $protocolSupportEnumeration = [XmlNamespace::Protocol->value],
        ?string $id = null,
        ?\DateTimeImmutable $validUntil = null,
        ?\DateInterval $cacheDuration = null,
        ?string $errorUrl = null,
        public array $manageNameIdServices = [],
        array $extensions = [],
        ?Organization $organization = null,
        array $contactPersons = [],
        array $otherAttributes = [],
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
     * @return array{
     *     keyDescriptors: list<KeyDescriptor>,
     *     singleLogoutServices: list<Endpoint>,
     *     artifactResolutionServices: list<IndexedEndpoint>,
     *     nameIdFormats: list<NameIdFormat|string>,
     *     protocolSupportEnumeration: non-empty-list<string>,
     *     id: ?string,
     *     validUntil: ?\DateTimeImmutable,
     *     cacheDuration: ?\DateInterval,
     *     errorUrl: ?string,
     *     manageNameIdServices: list<Endpoint>,
     *     extensions: list<Element>,
     *     organization: ?Organization,
     *     contactPersons: list<ContactPerson>,
     *     otherAttributes: array<string, string>,
     * }
     *
     * @throws XmlException
     */
    protected static function readSsoRole(Element $element, string $localName): array
    {
        return [
            ...self::readRole($element, $localName),
            'singleLogoutServices' => array_map(
                Endpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'SingleLogoutService'),
            ),
            'artifactResolutionServices' => array_map(
                IndexedEndpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'ArtifactResolutionService'),
            ),
            'nameIdFormats' => array_map(
                static fn(string $format): NameIdFormat|string => NameIdFormat::tryFrom($format) ?? $format,
                $element->texts(XmlNamespace::Metadata, 'NameIDFormat'),
            ),
            'manageNameIdServices' => array_map(
                Endpoint::fromXml(...),
                $element->children(XmlNamespace::Metadata, 'ManageNameIDService'),
            ),
        ];
    }

    protected function buildSsoRole(\DOMDocument $document, string $localName): ElementBuilder
    {
        return $this->buildRole($document, $localName)
            ->append(...array_map(
                static fn(IndexedEndpoint $endpoint): \DOMElement => $endpoint->toXml(
                    $document,
                    'ArtifactResolutionService',
                ),
                $this->artifactResolutionServices,
            ))
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml($document, 'SingleLogoutService'),
                $this->singleLogoutServices,
            ))
            ->append(...array_map(
                static fn(Endpoint $endpoint): \DOMElement => $endpoint->toXml($document, 'ManageNameIDService'),
                $this->manageNameIdServices,
            ))
            ->texts(XmlNamespace::Metadata, 'NameIDFormat', ...$this->nameIdFormats)
        ;
    }
}

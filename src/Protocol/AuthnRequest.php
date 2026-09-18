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

namespace Nexus\Cassini\Protocol;

use Nexus\Cassini\Assertion\Conditions;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Request message asking an identity provider to authenticate a principal.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.4.1
 */
final readonly class AuthnRequest extends AbstractMessage
{
    /**
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
        public ?bool $forceAuthn = null,
        public ?bool $isPassive = null,
        public null|Binding|string $protocolBinding = null,
        public ?int $assertionConsumerServiceIndex = null,
        public ?string $assertionConsumerServiceUrl = null,
        public ?int $attributeConsumingServiceIndex = null,
        public ?string $providerName = null,
        public ?Subject $subject = null,
        public ?NameIdPolicy $nameIdPolicy = null,
        public ?Conditions $conditions = null,
        public ?RequestedAuthnContext $requestedAuthnContext = null,
        public ?Scoping $scoping = null,
    ) {
        parent::__construct($id, $issueInstant, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readHeader($element, 'AuthnRequest');
        $subject = $element->singleChild(XmlNamespace::Assertion, 'Subject');
        $nameIdPolicy = $element->singleChild(XmlNamespace::Protocol, 'NameIDPolicy');
        $conditions = $element->singleChild(XmlNamespace::Assertion, 'Conditions');
        $requestedAuthnContext = $element->singleChild(XmlNamespace::Protocol, 'RequestedAuthnContext');
        $scoping = $element->singleChild(XmlNamespace::Protocol, 'Scoping');

        return new self(
            ...$header,
            forceAuthn: $element->booleanAttribute('ForceAuthn'),
            isPassive: $element->booleanAttribute('IsPassive'),
            protocolBinding: $element->enumAttribute('ProtocolBinding', Binding::class),
            assertionConsumerServiceIndex: $element->integerAttribute('AssertionConsumerServiceIndex'),
            assertionConsumerServiceUrl: $element->attribute('AssertionConsumerServiceURL'),
            attributeConsumingServiceIndex: $element->integerAttribute('AttributeConsumingServiceIndex'),
            providerName: $element->attribute('ProviderName'),
            subject: null === $subject ? null : Subject::fromXml($subject),
            nameIdPolicy: null === $nameIdPolicy ? null : NameIdPolicy::fromXml($nameIdPolicy),
            conditions: null === $conditions ? null : Conditions::fromXml($conditions),
            requestedAuthnContext: null === $requestedAuthnContext
                ? null
                : RequestedAuthnContext::fromXml($requestedAuthnContext),
            scoping: null === $scoping ? null : Scoping::fromXml($scoping),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildHeader($document, 'AuthnRequest')
            ->attribute('ForceAuthn', $this->forceAuthn)
            ->attribute('IsPassive', $this->isPassive)
            ->attribute('ProtocolBinding', $this->protocolBinding)
            ->attribute('AssertionConsumerServiceIndex', $this->assertionConsumerServiceIndex)
            ->attribute('AssertionConsumerServiceURL', $this->assertionConsumerServiceUrl)
            ->attribute('AttributeConsumingServiceIndex', $this->attributeConsumingServiceIndex)
            ->attribute('ProviderName', $this->providerName)
            ->append(
                $this->subject?->toXml($document),
                $this->nameIdPolicy?->toXml($document),
                $this->conditions?->toXml($document),
                $this->requestedAuthnContext?->toXml($document),
                $this->scoping?->toXml($document),
            )
            ->node
        ;
    }
}

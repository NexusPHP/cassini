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

use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Request message terminating the sessions of a principal.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.7.1
 */
final readonly class LogoutRequest extends AbstractMessage
{
    /**
     * @param list<Element> $extensions     Children of `<samlp:Extensions>`
     * @param list<string>  $sessionIndexes
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public ?NameId $nameId,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
        public array $sessionIndexes = [],
        public ?\DateTimeImmutable $notOnOrAfter = null,
        public ?string $reason = null,
        public ?Element $baseId = null,
    ) {
        parent::__construct($id, $issueInstant, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readHeader($element, 'LogoutRequest');
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedID', 'must be decrypted first');

        $nameId = $element->singleChild(XmlNamespace::Assertion, 'NameID');
        $baseId = $element->singleChild(XmlNamespace::Assertion, 'BaseID');

        if ((null === $nameId) === (null === $baseId)) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold either a <saml:NameID> or a <saml:BaseID>.',
                $element->node->nodeName,
            ));
        }

        return new self(
            ...$header,
            nameId: null === $nameId ? null : NameId::fromXml($nameId),
            sessionIndexes: $element->texts(XmlNamespace::Protocol, 'SessionIndex'),
            notOnOrAfter: $element->dateTimeAttribute('NotOnOrAfter'),
            reason: $element->attribute('Reason'),
            baseId: $baseId,
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildHeader($document, 'LogoutRequest')
            ->attribute('NotOnOrAfter', $this->notOnOrAfter)
            ->attribute('Reason', $this->reason)
            ->import($this->baseId)
            ->append($this->nameId?->toXml($document))
            ->texts(XmlNamespace::Protocol, 'SessionIndex', ...$this->sessionIndexes)
            ->node
        ;
    }
}

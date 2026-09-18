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
     * @param list<string> $sessionIndexes
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public NameId $nameId,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        public array $sessionIndexes = [],
        public ?\DateTimeImmutable $notOnOrAfter = null,
        public ?string $reason = null,
    ) {
        parent::__construct($id, $issueInstant, $issuer, $destination, $consent);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readHeader($element, 'LogoutRequest');
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedID', 'must be decrypted first');

        return new self(
            ...$header,
            nameId: NameId::fromXml($element->requireChild(XmlNamespace::Assertion, 'NameID')),
            sessionIndexes: $element->texts(XmlNamespace::Protocol, 'SessionIndex'),
            notOnOrAfter: $element->dateTimeAttribute('NotOnOrAfter'),
            reason: $element->attribute('Reason'),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildHeader($document, 'LogoutRequest')
            ->attribute('NotOnOrAfter', $this->notOnOrAfter)
            ->attribute('Reason', $this->reason)
            ->append($this->nameId->toXml($document))
            ->texts(XmlNamespace::Protocol, 'SessionIndex', ...$this->sessionIndexes)
            ->node
        ;
    }
}

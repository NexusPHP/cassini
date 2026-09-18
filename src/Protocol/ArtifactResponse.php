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
 * Response message carrying the protocol message that an artifact refers to.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.5.2
 */
final readonly class ArtifactResponse extends AbstractStatusResponse
{
    /**
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        Status $status,
        ?string $inResponseTo = null,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
        public ?Element $message = null,
    ) {
        parent::__construct($id, $issueInstant, $status, $inResponseTo, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readResponseHeader($element, 'ArtifactResponse');
        $message = $element->requireChild(XmlNamespace::Protocol, 'Status')->node->nextElementSibling;

        if (null !== $message?->nextElementSibling) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold no more than one protocol message.',
                $element->node->nodeName,
            ));
        }

        return new self(...$header, message: null === $message ? null : new Element($message));
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildResponseHeader($document, 'ArtifactResponse')->import($this->message)->node;
    }
}

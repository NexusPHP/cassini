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
 * Request message asking for the protocol message that an artifact refers to.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.5.1
 */
final readonly class ArtifactResolve extends AbstractMessage
{
    /**
     * @param string        $artifact   Base64 text
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public string $artifact,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
    ) {
        parent::__construct($id, $issueInstant, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            ...self::readHeader($element, 'ArtifactResolve'),
            artifact: $element->requireChild(XmlNamespace::Protocol, 'Artifact')->requireText(),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildHeader($document, 'ArtifactResolve')
            ->texts(XmlNamespace::Protocol, 'Artifact', $this->artifact)
            ->node
        ;
    }
}

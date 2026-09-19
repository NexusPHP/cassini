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
        $status = $element->requireChild(XmlNamespace::Protocol, 'Status');
        $messages = array_values(array_filter(
            $element->childElements(),
            static fn(Element $child): bool => ! $child->is(XmlNamespace::Assertion, 'Issuer')
                && ! $child->is(XmlNamespace::Signature, 'Signature')
                && ! $child->is(XmlNamespace::Protocol, 'Extensions')
                && ! $child->is(XmlNamespace::Protocol, 'Status'),
        ));

        if (\count($messages) > 1) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold no more than one protocol message.',
                $element->node->nodeName,
            ));
        }

        $next = $status->node->nextElementSibling;

        if ([] !== $messages && (null === $next || ! $messages[0]->node->isSameNode($next))) {
            throw new XmlException(\sprintf(
                'The protocol message of <%s> must follow its <samlp:Status>.',
                $element->node->nodeName,
            ));
        }

        return new self(...$header, message: $messages[0] ?? null);
    }

    #[\Override]
    public function toXml(\DOMNode $parent): \DOMElement
    {
        return $this->buildResponseHeader($parent, 'ArtifactResponse')->import($this->message)->node;
    }
}

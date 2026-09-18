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
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Query for the authentication statements about a subject.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.2.2
 */
final readonly class AuthnQuery extends AbstractSubjectQuery
{
    /**
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        Subject $subject,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
        public ?string $sessionIndex = null,
        public ?RequestedAuthnContext $requestedAuthnContext = null,
    ) {
        parent::__construct($id, $issueInstant, $subject, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readQueryHeader($element, 'AuthnQuery');
        $requestedAuthnContext = $element->singleChild(XmlNamespace::Protocol, 'RequestedAuthnContext');

        return new self(
            ...$header,
            sessionIndex: $element->attribute('SessionIndex'),
            requestedAuthnContext: null === $requestedAuthnContext
                ? null
                : RequestedAuthnContext::fromXml($requestedAuthnContext),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildQueryHeader($document, 'AuthnQuery')
            ->attribute('SessionIndex', $this->sessionIndex)
            ->append($this->requestedAuthnContext?->toXml($document))
            ->node
        ;
    }
}

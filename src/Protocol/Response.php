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

use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Response message carrying zero or more assertions.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.3
 */
final readonly class Response extends AbstractStatusResponse
{
    /**
     * @param list<Element>   $extensions Children of `<samlp:Extensions>`
     * @param list<Assertion> $assertions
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
        public array $assertions = [],
    ) {
        parent::__construct(
            $id,
            $issueInstant,
            $status,
            $inResponseTo,
            $issuer,
            $destination,
            $consent,
            $extensions,
        );
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $header = self::readResponseHeader($element, 'Response');
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedAssertion', 'must be decrypted first');

        return new self(
            ...$header,
            assertions: array_map(Assertion::fromXml(...), $element->children(XmlNamespace::Assertion, 'Assertion')),
        );
    }

    #[\Override]
    public function toXml(\DOMDocument $document): \DOMElement
    {
        return $this->buildResponseHeader($document, 'Response')
            ->append(...array_map(
                static fn(Assertion $assertion): \DOMElement => $assertion->toXml($document),
                $this->assertions,
            ))
            ->node
        ;
    }
}

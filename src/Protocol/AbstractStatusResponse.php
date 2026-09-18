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
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Status and request correlation common to every SAML response message.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.2.2
 */
abstract readonly class AbstractStatusResponse extends AbstractMessage
{
    /**
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public Status $status,
        public ?string $inResponseTo = null,
        ?NameId $issuer = null,
        ?string $destination = null,
        null|Consent|string $consent = null,
        array $extensions = [],
    ) {
        parent::__construct($id, $issueInstant, $issuer, $destination, $consent, $extensions);
    }

    /**
     * @return array{
     *     id: string,
     *     issueInstant: \DateTimeImmutable,
     *     issuer: ?NameId,
     *     destination: ?string,
     *     consent: null|Consent|string,
     *     extensions: list<Element>,
     *     status: Status,
     *     inResponseTo: ?string,
     * }
     *
     * @throws XmlException
     */
    protected static function readResponseHeader(Element $element, string $localName): array
    {
        return [
            ...self::readHeader($element, $localName),
            'status' => Status::fromXml($element->requireChild(XmlNamespace::Protocol, 'Status')),
            'inResponseTo' => $element->attribute('InResponseTo'),
        ];
    }

    protected function buildResponseHeader(\DOMDocument $document, string $localName): ElementBuilder
    {
        return $this->buildHeader($document, $localName)
            ->attribute('InResponseTo', $this->inResponseTo)
            ->append($this->status->toXml($document))
        ;
    }
}

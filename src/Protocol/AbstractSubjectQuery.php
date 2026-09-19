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
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Base of every query about one subject.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.3.2.1
 */
abstract readonly class AbstractSubjectQuery extends AbstractMessage
{
    /**
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public Subject $subject,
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
     *     subject: Subject,
     * }
     *
     * @throws XmlException
     */
    protected static function readQueryHeader(Element $element, string $localName): array
    {
        return [
            ...self::readHeader($element, $localName),
            'subject' => Subject::fromXml($element->requireChild(XmlNamespace::Assertion, 'Subject')),
        ];
    }

    protected function buildQueryHeader(\DOMNode $parent, string $localName): ElementBuilder
    {
        $builder = $this->buildHeader($parent, $localName);
        $this->subject->toXml($builder->node);

        return $builder;
    }
}

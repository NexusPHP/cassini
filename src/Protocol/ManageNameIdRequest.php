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
 * Request message changing or terminating the name identifier of a principal.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.6.1
 */
final readonly class ManageNameIdRequest extends AbstractMessage
{
    /**
     * @param ?string       $newId      New identifier, or `null` to terminate the use of the identifier
     * @param list<Element> $extensions Children of `<samlp:Extensions>`
     */
    public function __construct(
        string $id,
        \DateTimeImmutable $issueInstant,
        public NameId $nameId,
        public ?string $newId,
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
        $header = self::readHeader($element, 'ManageNameIDRequest');
        $element->forbidChild(XmlNamespace::Assertion, 'EncryptedID', 'must be decrypted first');
        $element->forbidChild(XmlNamespace::Protocol, 'NewEncryptedID', 'must be decrypted first');

        $newId = $element->singleChild(XmlNamespace::Protocol, 'NewID')?->requireText();
        $changes = null !== $newId;
        $terminates = $element->singleChild(XmlNamespace::Protocol, 'Terminate') instanceof Element;

        if ($changes === $terminates) {
            throw new XmlException(\sprintf(
                'Element <%s> must hold either a <samlp:NewID> or a <samlp:Terminate>.',
                $element->node->nodeName,
            ));
        }

        return new self(
            ...$header,
            nameId: NameId::fromXml($element->requireChild(XmlNamespace::Assertion, 'NameID')),
            newId: $newId,
        );
    }

    #[\Override]
    public function toXml(\DOMNode $parent): \DOMElement
    {
        $builder = $this->buildHeader($parent, 'ManageNameIDRequest');
        $this->nameId->toXml($builder->node);

        if (null === $this->newId) {
            ElementBuilder::appendTo($builder->node, XmlNamespace::Protocol, 'Terminate');
        }

        return $builder->text(XmlNamespace::Protocol, 'NewID', $this->newId)->node;
    }
}

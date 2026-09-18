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

use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Identity provider a requester trusts to authenticate the presenter.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.4.1.3.1
 */
final readonly class IdpEntry
{
    public function __construct(
        public string $providerId,
        public ?string $name = null,
        public ?string $location = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        return new self(
            $element->requireAttribute('ProviderID'),
            $element->attribute('Name'),
            $element->attribute('Loc'),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'IDPEntry')))
            ->attribute('ProviderID', $this->providerId)
            ->attribute('Name', $this->name)
            ->attribute('Loc', $this->location)
            ->node
        ;
    }
}

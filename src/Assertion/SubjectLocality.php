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

namespace Nexus\Cassini\Assertion;

use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Network location of the system from which the subject was authenticated.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §2.7.2.1
 */
final readonly class SubjectLocality
{
    public function __construct(
        public ?string $address = null,
        public ?string $dnsName = null,
    ) {
    }

    public static function fromXml(Element $element): self
    {
        return new self($element->attribute('Address'), $element->attribute('DNSName'));
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        return (new ElementBuilder(XmlNamespace::Assertion->element($document, 'SubjectLocality')))
            ->attribute('Address', $this->address)
            ->attribute('DNSName', $this->dnsName)
            ->node
        ;
    }
}

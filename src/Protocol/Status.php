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
 * Outcome of a request, as a top-level code with an optional second-level code and message.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §3.2.2.1
 */
final readonly class Status
{
    public function __construct(
        public StatusCode $code = StatusCode::Success,
        public null|StatusCode|string $subCode = null,
        public ?string $message = null,
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $codeElement = $element->requireChild(XmlNamespace::Protocol, 'StatusCode');
        $value = $codeElement->requireAttribute('Value');
        $subValue = $codeElement->singleChild(XmlNamespace::Protocol, 'StatusCode')?->requireAttribute('Value');
        $code = StatusCode::tryFrom($value);

        if (true !== $code?->isTopLevel()) {
            throw new XmlException(\sprintf('Status code "%s" is not a top-level code defined by SAML 2.0.', $value));
        }

        return new self(
            $code,
            null === $subValue ? null : StatusCode::tryFrom($subValue) ?? $subValue,
            $element->singleChild(XmlNamespace::Protocol, 'StatusMessage')?->text(),
        );
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        $code = (new ElementBuilder(XmlNamespace::Protocol->element($document, 'StatusCode')))
            ->attribute('Value', $this->code)
        ;

        if (null !== $this->subCode) {
            $subCode = (new ElementBuilder(XmlNamespace::Protocol->element($document, 'StatusCode')))
                ->attribute('Value', $this->subCode)
            ;
            $code->append($subCode->node);
        }

        return (new ElementBuilder(XmlNamespace::Protocol->element($document, 'Status')))
            ->append($code->node)
            ->texts(XmlNamespace::Protocol, 'StatusMessage', $this->message)
            ->node
        ;
    }
}

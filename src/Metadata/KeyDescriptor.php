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

namespace Nexus\Cassini\Metadata;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\ElementBuilder;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Certificates a role publishes for signing, for encryption, or for both when no use is given,
 * where each certificate is the first of its `<ds:X509Data>` and the rest of a published chain is not kept.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-metadata-2.0-os.pdf SAML metadata §2.4.1.1
 */
final readonly class KeyDescriptor
{
    /**
     * @param list<Certificate>      $certificates
     * @param list<EncryptionMethod> $encryptionMethods
     */
    public function __construct(
        public array $certificates,
        public ?KeyUse $use = null,
        public array $encryptionMethods = [],
    ) {
    }

    /**
     * @throws XmlException
     */
    public static function fromXml(Element $element): self
    {
        $use = $element->attribute('use');
        $keyInfo = $element->requireChild(XmlNamespace::Signature, 'KeyInfo');
        $certificates = [];

        foreach ($keyInfo->children(XmlNamespace::Signature, 'X509Data') as $data) {
            $leaf = $data->child(XmlNamespace::Signature, 'X509Certificate');

            if (null === $leaf) {
                continue;
            }

            try {
                $certificates[] = Certificate::fromDer($leaf->base64());
            } catch (CredentialException) {
                // A key that cannot be loaded is a key that is not trusted.
            }
        }

        return new self(
            $certificates,
            null === $use ? null : KeyUse::tryFrom($use) ?? throw new XmlException(
                \sprintf('Key use "%s" is not defined by SAML 2.0.', $use),
            ),
            array_map(EncryptionMethod::fromXml(...), $element->children(XmlNamespace::Metadata, 'EncryptionMethod')),
        );
    }

    public function isFor(KeyUse $use): bool
    {
        return null === $this->use || $use === $this->use;
    }

    public function toXml(\DOMDocument $document): \DOMElement
    {
        $keyInfo = new ElementBuilder(XmlNamespace::Signature->element($document, 'KeyInfo'));

        foreach ($this->certificates as $certificate) {
            $data = (new ElementBuilder(XmlNamespace::Signature->element($document, 'X509Data')))
                ->texts(XmlNamespace::Signature, 'X509Certificate', $certificate->toBase64())
            ;
            $keyInfo->append($data->node);
        }

        return (new ElementBuilder(XmlNamespace::Metadata->element($document, 'KeyDescriptor')))
            ->attribute('use', $this->use)
            ->append($keyInfo->node)
            ->append(...array_map(
                static fn(EncryptionMethod $method): \DOMElement => $method->toXml($document),
                $this->encryptionMethods,
            ))
            ->node
        ;
    }
}

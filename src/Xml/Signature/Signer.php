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

namespace Nexus\Cassini\Xml\Signature;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Producer of enveloped XML signatures in the SAML profile (core §5.4).
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §5.4
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-CoreGeneration
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-EnvelopedSignature
 */
final readonly class Signer
{
    public const string ENVELOPED_SIGNATURE_TRANSFORM = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';

    public DigestAlgorithm $digestAlgorithm;

    /**
     * @param list<string> $inclusivePrefixes
     */
    public function __construct(
        public SignatureAlgorithm $signatureAlgorithm = SignatureAlgorithm::RsaSha256,
        ?DigestAlgorithm $digestAlgorithm = null,
        public CanonicalizationMethod $canonicalizationMethod = CanonicalizationMethod::Exclusive,
        public array $inclusivePrefixes = [],
    ) {
        $this->digestAlgorithm = $digestAlgorithm ?? $signatureAlgorithm->digest();
    }

    /**
     * Inserts a `<ds:Signature>` and returns it. A null `$insertBefore` places it after `<saml:Issuer>`,
     * or first in an element that has no issuer.
     *
     * @throws SignatureException
     * @throws XmlException
     */
    public function sign(
        \DOMElement $element,
        #[\SensitiveParameter]
        PrivateKey $key,
        ?Certificate $certificate = null,
        ?\DOMNode $insertBefore = null,
        string $idAttribute = 'ID',
    ): \DOMElement {
        if ($this->signatureAlgorithm->keyType() !== $key->type) {
            throw new SignatureException(\sprintf(
                'Algorithm "%s" cannot be used with a %s key.',
                $this->signatureAlgorithm->value,
                $key->type->name,
            ));
        }

        $signed = new Element($element);

        if ($signed->child(XmlNamespace::Signature, 'Signature') instanceof Element) {
            throw new SignatureException(\sprintf('Element <%s> is already signed.', $element->nodeName));
        }

        if ($insertBefore instanceof \DOMNode && $insertBefore->parentNode !== $element) {
            throw new SignatureException('The insertion point must be a child of the element being signed.');
        }

        $digestValue = base64_encode($this->digestAlgorithm->hash(
            $this->canonicalizationMethod->canonicalize($element, $this->inclusivePrefixes),
        ));
        $id = $signed->requireIdentifier($idAttribute);

        $document = $signed->document();
        $signature = XmlNamespace::Signature->element($document, 'Signature');
        $signedInfo = XmlNamespace::Signature->element($document, 'SignedInfo');
        $signature->appendChild($signedInfo);
        $signedInfo->appendChild(
            $this->algorithmElement($document, 'CanonicalizationMethod', $this->canonicalizationMethod->value),
        );
        $signedInfo->appendChild(
            $this->algorithmElement($document, 'SignatureMethod', $this->signatureAlgorithm->value),
        );

        $reference = XmlNamespace::Signature->element($document, 'Reference');
        $reference->setAttribute('URI', \sprintf('#%s', $id));
        $signedInfo->appendChild($reference);
        $transforms = XmlNamespace::Signature->element($document, 'Transforms');
        $reference->appendChild($transforms);
        $transforms->appendChild($this->algorithmElement($document, 'Transform', self::ENVELOPED_SIGNATURE_TRANSFORM));
        $canonicalizationTransform = $this->algorithmElement(
            $document,
            'Transform',
            $this->canonicalizationMethod->value,
        );
        $transforms->appendChild($canonicalizationTransform);

        if ([] !== $this->inclusivePrefixes) {
            $inclusiveNamespaces = XmlNamespace::ExclusiveCanonicalization->element($document, 'InclusiveNamespaces');
            $inclusiveNamespaces->setAttribute('PrefixList', implode(' ', $this->inclusivePrefixes));
            $canonicalizationTransform->appendChild($inclusiveNamespaces);
        }

        $reference->appendChild($this->algorithmElement($document, 'DigestMethod', $this->digestAlgorithm->value));
        $reference->appendChild(XmlNamespace::Signature->element($document, 'DigestValue', $digestValue));
        $signatureValue = XmlNamespace::Signature->element($document, 'SignatureValue');
        $signature->appendChild($signatureValue);

        if ($certificate instanceof Certificate) {
            $keyInfo = XmlNamespace::Signature->element($document, 'KeyInfo');
            $x509Data = XmlNamespace::Signature->element($document, 'X509Data');
            $x509Data->appendChild(
                XmlNamespace::Signature->element($document, 'X509Certificate', $certificate->toBase64()),
            );
            $keyInfo->appendChild($x509Data);
            $signature->appendChild($keyInfo);
        }

        $issuer = $signed->child(XmlNamespace::Assertion, 'Issuer');
        $afterIssuer = $issuer instanceof Element ? $issuer->node->nextSibling : $element->firstChild;
        $element->insertBefore($signature, $insertBefore ?? $afterIssuer);

        $signatureValue->textContent = base64_encode($key->sign(
            $this->canonicalizationMethod->canonicalize($signedInfo),
            $this->signatureAlgorithm,
        ));

        return $signature;
    }

    private function algorithmElement(\DOMDocument $document, string $localName, string $algorithm): \DOMElement
    {
        $element = XmlNamespace::Signature->element($document, $localName);
        $element->setAttribute('Algorithm', $algorithm);

        return $element;
    }
}

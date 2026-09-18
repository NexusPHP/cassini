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
use Nexus\Cassini\Credential\PublicKey;
use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Verifier of enveloped XML signatures in the SAML profile (core §5.4).
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §5.4
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-CoreValidation
 * @see https://www.w3.org/TR/xmldsig-core1/#sec-EnvelopedSignature
 */
final readonly class SignatureVerifier
{
    public function __construct(private SignaturePolicy $policy = new SignaturePolicy())
    {
    }

    public function isSigned(\DOMElement $element): bool
    {
        return (new Element($element))->child(XmlNamespace::Signature, 'Signature') instanceof Element;
    }

    /**
     * Verifies the signature that is a direct child of `$element` against trusted keys, never against `<ds:KeyInfo>`.
     *
     * @param iterable<Certificate|PublicKey> $trustedKeys
     *
     * @throws SignatureException
     * @throws UnsupportedAlgorithmException
     * @throws XmlException
     */
    public function verify(\DOMElement $element, iterable $trustedKeys, string $idAttribute = 'ID'): VerifiedSignature
    {
        $signed = new Element($element);
        $signature = $this->singleSignature($signed);
        $signedInfo = $signature->requireChild(XmlNamespace::Signature, 'SignedInfo');

        $canonicalizationElement = $signedInfo->requireChild(XmlNamespace::Signature, 'CanonicalizationMethod');
        $canonicalization = $this->canonicalizationMethod($canonicalizationElement->requireAttribute('Algorithm'));
        $signatureAlgorithm = $this->signatureAlgorithm(
            $signedInfo->requireChild(XmlNamespace::Signature, 'SignatureMethod'),
        );

        $reference = $this->singleReference($signedInfo);
        $id = $signed->requireIdentifier($idAttribute);
        $this->assertReferenceTargets($reference, $id);

        [$referenceCanonicalization, $referencePrefixes] = $this->readTransforms($reference);
        $digestAlgorithm = $this->digestAlgorithm($reference->requireChild(XmlNamespace::Signature, 'DigestMethod'));
        $expectedDigest = $reference->requireChild(XmlNamespace::Signature, 'DigestValue')->base64();

        $actualDigest = $digestAlgorithm->hash(
            $this->canonicalizeWithoutSignature($signed, $referenceCanonicalization, $referencePrefixes),
        );

        if (! hash_equals($expectedDigest, $actualDigest)) {
            throw new SignatureException(\sprintf(
                'Digest of <%s> does not match the signed digest.',
                $element->nodeName,
            ));
        }

        $canonicalSignedInfo = $canonicalization->canonicalize(
            $signedInfo->node,
            $this->readInclusivePrefixes($canonicalizationElement),
        );
        $signatureValue = $signature->requireChild(XmlNamespace::Signature, 'SignatureValue')->base64();

        foreach ($trustedKeys as $trustedKey) {
            $publicKey = $trustedKey instanceof Certificate ? $trustedKey->publicKey : $trustedKey;

            if ($signatureAlgorithm->keyType() !== $publicKey->type) {
                continue;
            }

            if ($publicKey->verify($canonicalSignedInfo, $signatureValue, $signatureAlgorithm)) {
                return new VerifiedSignature($trustedKey, $signatureAlgorithm, $digestAlgorithm);
            }
        }

        throw new SignatureException(\sprintf(
            'Signature on <%s> was not produced by any trusted key.',
            $element->nodeName,
        ));
    }

    /**
     * @throws SignatureException
     */
    private function singleSignature(Element $signed): Element
    {
        $signatures = $signed->children(XmlNamespace::Signature, 'Signature');

        return match (\count($signatures)) {
            0 => throw new SignatureException(\sprintf('Element <%s> is not signed.', $signed->node->nodeName)),
            1 => $signatures[0],
            default => throw new SignatureException(\sprintf(
                'Element <%s> carries more than one signature.',
                $signed->node->nodeName,
            )),
        };
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    private function canonicalizationMethod(string $uri): CanonicalizationMethod
    {
        return CanonicalizationMethod::tryFrom($uri) ?? throw new UnsupportedAlgorithmException(
            \sprintf('Canonicalization method "%s" is not supported.', $uri),
        );
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    private function signatureAlgorithm(Element $signatureMethod): SignatureAlgorithm
    {
        $uri = $signatureMethod->requireAttribute('Algorithm');
        $algorithm = SignatureAlgorithm::tryFrom($uri) ?? throw new UnsupportedAlgorithmException(
            \sprintf('Signature algorithm "%s" is not supported.', $uri),
        );
        $this->policy->assertSignatureAlgorithmAllowed($algorithm);

        return $algorithm;
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    private function digestAlgorithm(Element $digestMethod): DigestAlgorithm
    {
        $uri = $digestMethod->requireAttribute('Algorithm');
        $algorithm = DigestAlgorithm::tryFrom($uri) ?? throw new UnsupportedAlgorithmException(
            \sprintf('Digest algorithm "%s" is not supported.', $uri),
        );
        $this->policy->assertDigestAlgorithmAllowed($algorithm);

        return $algorithm;
    }

    /**
     * SAML core §5.4.2: exactly one same-document reference.
     *
     * @throws SignatureException
     */
    private function singleReference(Element $signedInfo): Element
    {
        $references = $signedInfo->children(XmlNamespace::Signature, 'Reference');

        if (\count($references) !== 1) {
            throw new SignatureException(\sprintf(
                'Signature must contain exactly one <ds:Reference>, found %d.',
                \count($references),
            ));
        }

        return $references[0];
    }

    /**
     * @throws SignatureException
     */
    private function assertReferenceTargets(Element $reference, string $id): void
    {
        if ($reference->attribute('URI') !== \sprintf('#%s', $id)) {
            throw new SignatureException(\sprintf('Signature reference must target "#%s".', $id));
        }
    }

    /**
     * SAML core §5.4.4: the enveloped-signature transform first, then at most one canonicalization transform.
     *
     * @return array{CanonicalizationMethod, list<string>}
     *
     * @throws SignatureException
     * @throws UnsupportedAlgorithmException
     */
    private function readTransforms(Element $reference): array
    {
        $container = $reference->child(XmlNamespace::Signature, 'Transforms');
        $transforms = $container?->children(XmlNamespace::Signature, 'Transform') ?? [];
        $canonicalization = null;
        $prefixes = [];

        foreach ($transforms as $index => $transform) {
            $uri = $transform->requireAttribute('Algorithm');

            if (Signer::ENVELOPED_SIGNATURE_TRANSFORM === $uri) {
                if (0 !== $index) {
                    throw new SignatureException('The enveloped-signature transform must be the first transform.');
                }

                continue;
            }

            $method = CanonicalizationMethod::tryFrom($uri);

            if (! $method instanceof CanonicalizationMethod || $canonicalization instanceof CanonicalizationMethod) {
                throw new UnsupportedAlgorithmException(\sprintf(
                    'Transform "%s" is not allowed in a SAML signature.',
                    $uri,
                ));
            }

            $canonicalization = $method;
            $prefixes = $this->readInclusivePrefixes($transform);
        }

        $first = $transforms[0] ?? null;

        if ($first?->attribute('Algorithm') !== Signer::ENVELOPED_SIGNATURE_TRANSFORM) {
            throw new SignatureException('Signature reference lacks the enveloped-signature transform.');
        }

        return [$canonicalization ?? CanonicalizationMethod::Inclusive, $prefixes];
    }

    /**
     * @return list<string>
     */
    private function readInclusivePrefixes(Element $parent): array
    {
        $inclusiveNamespaces = $parent->child(XmlNamespace::ExclusiveCanonicalization, 'InclusiveNamespaces');
        $prefixList = $inclusiveNamespaces?->attribute('PrefixList') ?? '';
        $prefixes = preg_split('/\s+/', $prefixList, -1, \PREG_SPLIT_NO_EMPTY);
        \assert(\is_array($prefixes));

        return $prefixes;
    }

    /**
     * Canonicalizes a copy of the element with its signature removed, leaving the caller's document untouched.
     *
     * @param list<string> $prefixes
     *
     * @throws XmlException
     */
    private function canonicalizeWithoutSignature(
        Element $signed,
        CanonicalizationMethod $method,
        array $prefixes,
    ): string {
        $document = $signed->document();
        $position = null;

        foreach ($document->getElementsByTagName('*') as $index => $candidate) {
            if ($candidate === $signed->node) {
                $position = $index;
            }
        }

        \assert(\is_int($position));
        $copy = $document->cloneNode(true);
        \assert($copy instanceof \DOMDocument);
        $copied = $copy->getElementsByTagName('*')->item($position);
        \assert($copied instanceof \DOMElement);
        $copied->removeChild((new Element($copied))->requireChild(XmlNamespace::Signature, 'Signature')->node);

        return $method->canonicalize($copied, $prefixes);
    }
}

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

namespace Nexus\Cassini\Tests\Xml\Signature;

use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignaturePolicy;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(SignatureVerifier::class)]
final class SignatureVerifierTest extends TestCase
{
    private const string DS = 'http://www.w3.org/2000/09/xmldsig#';

    public function testIsSigned(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        $verifier = new SignatureVerifier();

        self::assertFalse($verifier->isSigned($response));

        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());

        self::assertTrue($verifier->isSigned($response));
    }

    #[DataProvider('provideRoundTripAfterSerializationCases')]
    public function testRoundTripAfterSerialization(Signer $signer, PrivateKey $key, DigestAlgorithm $digest): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $signer->sign($response, $key, null, (new Samples())->issuerElement($response)->nextSibling);

        $reloaded = (new Samples())->responseElement((new DocumentLoader())->load((string) $document->saveXML()));
        $verified = (new SignatureVerifier())->verify($reloaded, [(new Keys())->otherRsaCertificate(), (new Keys())->ec256Certificate(), $key->publicKey]);

        self::assertSame($key->publicKey, $verified->signer);
        self::assertSame($signer->signatureAlgorithm, $verified->signatureAlgorithm);
        self::assertSame($digest, $verified->digestAlgorithm);
        self::assertSame('https://idp.example.com', (new Samples())->issuerElement($reloaded)->textContent);
    }

    /**
     * @return iterable<string, array{Signer, PrivateKey, DigestAlgorithm}>
     */
    public static function provideRoundTripAfterSerializationCases(): iterable
    {
        yield 'rsa-sha256 exclusive' => [new Signer(), (new Keys())->rsaPrivateKey(), DigestAlgorithm::Sha256];

        yield 'rsa-sha512 with sha384 digest' => [new Signer(SignatureAlgorithm::RsaSha512, DigestAlgorithm::Sha384), (new Keys())->rsaPrivateKey(), DigestAlgorithm::Sha384];

        yield 'ecdsa-sha512 on P-521' => [new Signer(SignatureAlgorithm::EcdsaSha512), (new Keys())->ec521PrivateKey(), DigestAlgorithm::Sha512];

        yield 'exclusive with comments' => [new Signer(canonicalizationMethod: CanonicalizationMethod::ExclusiveWithComments), (new Keys())->rsaPrivateKey(), DigestAlgorithm::Sha256];

        yield 'inclusive' => [new Signer(canonicalizationMethod: CanonicalizationMethod::Inclusive), (new Keys())->rsaPrivateKey(), DigestAlgorithm::Sha256];

        yield 'inclusive with comments' => [new Signer(canonicalizationMethod: CanonicalizationMethod::InclusiveWithComments), (new Keys())->rsaPrivateKey(), DigestAlgorithm::Sha256];

        yield 'prefix list' => [new Signer(inclusivePrefixes: ['xs', 'xsi', '#default']), (new Keys())->rsaPrivateKey(), DigestAlgorithm::Sha256];
    }

    public function testVerifiesSignedAssertionInsideSignedResponse(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $assertion = (new Samples())->assertionElement($document);
        (new Signer(SignatureAlgorithm::EcdsaSha256))->sign($assertion, (new Keys())->ec256PrivateKey(), (new Keys())->ec256Certificate(), (new Samples())->issuerElement($assertion)->nextSibling);
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), (new Keys())->rsaCertificate(), (new Samples())->issuerElement($response)->nextSibling);

        $reloaded = (new DocumentLoader())->load((string) $document->saveXML());
        $verifier = new SignatureVerifier();

        $rsa = (new Keys())->rsaCertificate();
        $ec = (new Keys())->ec256Certificate();
        self::assertSame($rsa, $verifier->verify((new Samples())->responseElement($reloaded), [$rsa, $ec])->signer);
        self::assertSame($ec, $verifier->verify((new Samples())->assertionElement($reloaded), [$rsa, $ec])->signer);
    }

    /**
     * Signatures in the default namespace under a root that binds `ds:` are reshaped by PHP on reinsertion, which verification must never trigger.
     */
    #[DataProvider('provideVerifiesUnprefixedSignatureWithoutMutatingTheDocumentCases')]
    public function testVerifiesUnprefixedSignatureWithoutMutatingTheDocument(string $rootOpen): void
    {
        $document = $this->documentWithUnprefixedSignature($rootOpen);
        $root = $document->documentElement;
        \assert($root instanceof \DOMElement);
        $before = $document->saveXML();

        $verified = (new SignatureVerifier())->verify($root, [(new Keys())->rsaCertificate()]);

        self::assertSame(SignatureAlgorithm::RsaSha256, $verified->signatureAlgorithm);
        self::assertSame($before, $document->saveXML());
        self::assertSame('Signature', $document->getElementsByTagNameNS(self::DS, 'Signature')->item(0)?->nodeName);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideVerifiesUnprefixedSignatureWithoutMutatingTheDocumentCases(): iterable
    {
        yield 'root without ds binding' => ['<Root ID="_r">'];

        yield 'root binding ds' => [\sprintf('<Root xmlns:ds="%s" ID="_r">', self::DS)];
    }

    public function testVerifiesWithCustomIdAttribute(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $response->removeAttribute('ID');
        $response->setAttribute('Id', 'custom');
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), idAttribute: 'Id');

        $verified = (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()], 'Id');

        self::assertSame(SignatureAlgorithm::RsaSha256, $verified->signatureAlgorithm);
    }

    public function testVerificationLeavesTheDocumentIntact(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $signature = (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), null, (new Samples())->issuerElement($response)->nextSibling);
        $before = $document->saveXML();

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);

        self::assertSame($before, $document->saveXML());
        self::assertSame($signature, (new Samples())->issuerElement($response)->nextSibling);
    }

    public function testRejectsUnsignedElement(): void
    {
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is not signed.');

        (new SignatureVerifier())->verify((new Samples())->responseElement((new Samples())->response()), [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsUntrustedKey(): void
    {
        $response = $this->signedResponse();

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature on <samlp:Response> was not produced by any trusted key.');

        (new SignatureVerifier())->verify($response, [(new Keys())->otherRsaCertificate(), (new Keys())->ec256Certificate()]);
    }

    public function testRejectsEmptyTrustSet(): void
    {
        $response = $this->signedResponse();

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('was not produced by any trusted key');

        (new SignatureVerifier())->verify($response, []);
    }

    public function testRejectsTamperedContent(): void
    {
        $response = $this->signedResponse();
        (new Samples())->issuerElement($response)->textContent = 'https://evil.example.com';

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Digest of <samlp:Response> does not match the signed digest.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsTamperedSignedInfo(): void
    {
        $response = $this->signedResponse();
        $this->signatureChild($response, 'SignedInfo')->setAttribute('Id', 'x');

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('was not produced by any trusted key');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsSha1ByDefaultAndAcceptsItWhenAllowed(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer(SignatureAlgorithm::RsaSha1))->sign($response, (new Keys())->rsaPrivateKey());

        $permissive = new SignaturePolicy(SignatureAlgorithm::cases(), DigestAlgorithm::cases());
        self::assertSame(DigestAlgorithm::Sha1, (new SignatureVerifier($permissive))->verify($response, [(new Keys())->rsaCertificate()])->digestAlgorithm);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Signature algorithm "http://www.w3.org/2000/09/xmldsig#rsa-sha1" is not allowed by the active policy.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsSha1DigestByPolicy(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer(SignatureAlgorithm::RsaSha256, DigestAlgorithm::Sha1))->sign($response, (new Keys())->rsaPrivateKey());

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Digest algorithm "http://www.w3.org/2000/09/xmldsig#sha1" is not allowed by the active policy.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    #[DataProvider('provideRejectsUnknownAlgorithmCases')]
    public function testRejectsUnknownAlgorithm(string $localName, string $message): void
    {
        $response = $this->signedResponse();
        $this->signatureChild($response, $localName)->setAttribute('Algorithm', 'urn:bogus');

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage($message);

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRejectsUnknownAlgorithmCases(): iterable
    {
        yield 'canonicalization' => ['CanonicalizationMethod', 'Canonicalization method "urn:bogus" is not supported.'];

        yield 'signature' => ['SignatureMethod', 'Signature algorithm "urn:bogus" is not supported.'];

        yield 'digest' => ['DigestMethod', 'Digest algorithm "urn:bogus" is not supported.'];
    }

    #[DataProvider('provideAnUnknownAlgorithmIsQuotedWithoutControlCharactersCases')]
    public function testAnUnknownAlgorithmIsQuotedWithoutControlCharacters(string $localName, string $message): void
    {
        $response = $this->signedResponse();
        $algorithm = "urn:x\n2026-10-24 CRIT forged\x01";

        if ('Transform' === $localName) {
            $this->appendTransform($response, $algorithm);
        } else {
            $this->signatureChild($response, $localName)->setAttribute('Algorithm', $algorithm);
        }

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage($message);

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAnUnknownAlgorithmIsQuotedWithoutControlCharactersCases(): iterable
    {
        $quoted = 'urn:x\n2026-10-24 CRIT forged\001';

        yield 'canonicalization' => ['CanonicalizationMethod', \sprintf('Canonicalization method "%s" is not supported.', $quoted)];

        yield 'signature' => ['SignatureMethod', \sprintf('Signature algorithm "%s" is not supported.', $quoted)];

        yield 'digest' => ['DigestMethod', \sprintf('Digest algorithm "%s" is not supported.', $quoted)];

        yield 'transform' => ['Transform', \sprintf('Transform "%s" is not allowed in a SAML signature.', $quoted)];
    }

    public function testRejectsMultipleSignatures(): void
    {
        $response = $this->signedResponse();
        $clone = $this->signatureChild($response, 'Signature')->cloneNode(true);
        \assert($clone instanceof \DOMElement);
        $response->appendChild($clone);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Element <samlp:Response> carries more than one signature.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsMultipleReferences(): void
    {
        $response = $this->signedResponse();
        $reference = $this->signatureChild($response, 'Reference');
        $clone = $reference->cloneNode(true);
        \assert($clone instanceof \DOMElement);
        $reference->parentNode?->appendChild($clone);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature must contain exactly one <ds:Reference>, found 2.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsReferenceToAnotherElement(): void
    {
        $response = $this->signedResponse();
        $this->signatureChild($response, 'Reference')->setAttribute('URI', \sprintf('#%s', Samples::ASSERTION_ID));

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature reference must target "#_response-1".');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsWholeDocumentReference(): void
    {
        $response = $this->signedResponse();
        $this->signatureChild($response, 'Reference')->setAttribute('URI', '');

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature reference must target "#_response-1".');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsMissingIdentifier(): void
    {
        $response = $this->signedResponse();
        $response->removeAttribute('ID');

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> lacks a valid "ID" identifier attribute.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsSignatureWrappingViaDuplicateIdentifier(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), null, (new Samples())->issuerElement($response)->nextSibling);

        $wrapper = $document->createElementNS('urn:evil', 'evil:Wrapper');
        \assert($wrapper instanceof \DOMElement);
        $wrapper->setAttribute('ID', Samples::RESPONSE_ID);
        $wrapper->appendChild($document->createTextNode('decoy'));
        (new Samples())->assertionElement($document)->appendChild($wrapper);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Identifier "_response-1" is not unique within the document.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsMissingEnvelopedTransform(): void
    {
        $response = $this->signedResponse();
        $transforms = $this->signatureChild($response, 'Transforms');
        $transforms->removeChild($transforms->firstChild ?? throw new \LogicException());

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature reference lacks the enveloped-signature transform.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsMissingTransformsElement(): void
    {
        $response = $this->signedResponse();
        $transforms = $this->signatureChild($response, 'Transforms');
        $transforms->parentNode?->removeChild($transforms);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Signature reference lacks the enveloped-signature transform.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    /**
     * XML-DSig transforms are ordered, so canonicalizing before removing the signature is not the same chain.
     */
    public function testRejectsEnvelopedTransformAfterCanonicalization(): void
    {
        $response = $this->signedResponse();
        $transforms = $this->signatureChild($response, 'Transforms');
        $transforms->appendChild($transforms->firstChild ?? throw new \LogicException());
        $this->resign($response, CanonicalizationMethod::Exclusive);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('The enveloped-signature transform must be the first transform.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsSecondEnvelopedTransform(): void
    {
        $response = $this->signedResponse();
        $this->appendTransform($response, Signer::ENVELOPED_SIGNATURE_TRANSFORM);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('The enveloped-signature transform must be the first transform.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    #[DataProvider('provideRejectsForeignTransformCases')]
    public function testRejectsForeignTransform(string $algorithm): void
    {
        $response = $this->signedResponse();
        $this->appendTransform($response, $algorithm);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage(\sprintf('Transform "%s" is not allowed in a SAML signature.', $algorithm));

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsForeignTransformCases(): iterable
    {
        yield 'xpath' => ['http://www.w3.org/TR/1999/REC-xpath-19991116'];

        yield 'xslt' => ['http://www.w3.org/TR/1999/REC-xslt-19991116'];

        yield 'second canonicalization' => [CanonicalizationMethod::Inclusive->value];
    }

    public function testDefaultsToInclusiveCanonicalizationWithoutTransform(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        (new Signer(canonicalizationMethod: CanonicalizationMethod::Inclusive))->sign($response, (new Keys())->rsaPrivateKey());
        $transforms = $this->signatureChild($response, 'Transforms');
        $transforms->removeChild($transforms->lastChild ?? throw new \LogicException());
        $this->resign($response, CanonicalizationMethod::Inclusive);

        self::assertSame(SignatureAlgorithm::RsaSha256, (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()])->signatureAlgorithm);
    }

    public function testHonoursInclusiveNamespacesOnCanonicalizationMethod(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());
        $this->addInclusiveNamespaces($response, ' saml  samlp ');
        $this->resign($response, CanonicalizationMethod::Exclusive, ['saml', 'samlp']);

        self::assertSame(SignatureAlgorithm::RsaSha256, (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()])->signatureAlgorithm);
    }

    public function testRejectsSignedInfoCanonicalizedWithOtherPrefixes(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());
        $this->addInclusiveNamespaces($response, 'saml');
        $this->resign($response, CanonicalizationMethod::Exclusive, ['samlp']);

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('was not produced by any trusted key');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testIgnoresEmptyPrefixList(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());
        $this->addInclusiveNamespaces($response, '  ');
        $this->resign($response, CanonicalizationMethod::Exclusive);

        self::assertSame(SignatureAlgorithm::RsaSha256, (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()])->signatureAlgorithm);
    }

    public function testRejectsMalformedSignatureValue(): void
    {
        $response = $this->signedResponse();
        $this->signatureChild($response, 'SignatureValue')->textContent = base64_encode('short');

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('was not produced by any trusted key');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    public function testRejectsMissingSignedInfo(): void
    {
        $response = $this->signedResponse();
        $signedInfo = $this->signatureChild($response, 'SignedInfo');
        $signedInfo->parentNode?->removeChild($signedInfo);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <ds:Signature> is missing the required <ds:SignedInfo> child.');

        (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()]);
    }

    private function signedResponse(): \DOMElement
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), (new Keys())->rsaCertificate(), (new Samples())->issuerElement($response)->nextSibling);

        return $response;
    }

    private function signatureChild(\DOMElement $signed, string $localName): \DOMElement
    {
        $element = $signed->getElementsByTagNameNS(self::DS, $localName)->item(0);
        \assert($element instanceof \DOMElement);

        return $element;
    }

    private function appendTransform(\DOMElement $signed, string $algorithm): void
    {
        $document = $signed->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $transform = $document->createElementNS(self::DS, 'ds:Transform');
        \assert($transform instanceof \DOMElement);
        $transform->setAttribute('Algorithm', $algorithm);
        $this->signatureChild($signed, 'Transforms')->appendChild($transform);
    }

    private function addInclusiveNamespaces(\DOMElement $signed, string $prefixList): void
    {
        $document = $signed->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $inclusive = $document->createElementNS('http://www.w3.org/2001/10/xml-exc-c14n#', 'ec:InclusiveNamespaces');
        \assert($inclusive instanceof \DOMElement);
        $inclusive->setAttribute('PrefixList', $prefixList);
        $this->signatureChild($signed, 'CanonicalizationMethod')->appendChild($inclusive);
    }

    /**
     * @param list<string> $prefixes
     */
    private function resign(\DOMElement $signed, CanonicalizationMethod $method, array $prefixes = []): void
    {
        $canonical = $method->canonicalize($this->signatureChild($signed, 'SignedInfo'), $prefixes);
        $this->signatureChild($signed, 'SignatureValue')->textContent = base64_encode((new Keys())->rsaPrivateKey()->sign($canonical, SignatureAlgorithm::RsaSha256));
    }

    private function documentWithUnprefixedSignature(string $rootOpen): \DOMDocument
    {
        $loader = new DocumentLoader();
        $plain = $loader->load(\sprintf('%s<Child>v</Child></Root>', $rootOpen))->documentElement;
        \assert($plain instanceof \DOMElement);
        $digest = base64_encode(hash('sha256', CanonicalizationMethod::Exclusive->canonicalize($plain), true));
        $template = \sprintf(
            '%s<Signature xmlns="%s"><SignedInfo><CanonicalizationMethod Algorithm="%s"/><SignatureMethod Algorithm="%s"/><Reference URI="#_r"><Transforms><Transform Algorithm="%s"/><Transform Algorithm="%s"/></Transforms><DigestMethod Algorithm="%s"/><DigestValue>%s</DigestValue></Reference></SignedInfo><SignatureValue>%%s</SignatureValue></Signature><Child>v</Child></Root>',
            $rootOpen,
            self::DS,
            CanonicalizationMethod::Exclusive->value,
            SignatureAlgorithm::RsaSha256->value,
            Signer::ENVELOPED_SIGNATURE_TRANSFORM,
            CanonicalizationMethod::Exclusive->value,
            DigestAlgorithm::Sha256->value,
            $digest,
        );
        $signedInfo = $loader->load(\sprintf($template, ''))->getElementsByTagNameNS(self::DS, 'SignedInfo')->item(0);
        \assert($signedInfo instanceof \DOMElement);
        $value = base64_encode((new Keys())->rsaPrivateKey()->sign(CanonicalizationMethod::Exclusive->canonicalize($signedInfo), SignatureAlgorithm::RsaSha256));

        return $loader->load(\sprintf($template, $value));
    }
}

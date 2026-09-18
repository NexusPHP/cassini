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

use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nexus\Cassini\Xml\Signature\Signer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Signer::class)]
final class SignerTest extends TestCase
{
    public function testDefaultsDeriveDigestFromSignatureAlgorithm(): void
    {
        $signer = new Signer();

        self::assertSame(SignatureAlgorithm::RsaSha256, $signer->signatureAlgorithm);
        self::assertSame(DigestAlgorithm::Sha256, $signer->digestAlgorithm);
        self::assertSame(CanonicalizationMethod::Exclusive, $signer->canonicalizationMethod);
        self::assertSame([], $signer->inclusivePrefixes);
        self::assertSame(DigestAlgorithm::Sha512, (new Signer(SignatureAlgorithm::RsaSha512))->digestAlgorithm);
        self::assertSame(DigestAlgorithm::Sha1, (new Signer(SignatureAlgorithm::RsaSha256, DigestAlgorithm::Sha1))->digestAlgorithm);
    }

    public function testSignsAfterIssuerWithCertificate(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $issuer = (new Samples())->issuerElement($response);

        $signature = (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), (new Keys())->rsaCertificate());

        self::assertSame($signature, $issuer->nextSibling);
        self::assertSame($issuer, $response->firstElementChild);
        self::assertSame('ds:Signature', $signature->nodeName);

        $xml = $document->saveXML($signature);
        self::assertIsString($xml);
        self::assertStringContainsString('<ds:CanonicalizationMethod Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>', $xml);
        self::assertStringContainsString('<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"/>', $xml);
        self::assertStringContainsString('<ds:Reference URI="#_response-1">', $xml);
        self::assertStringContainsString('<ds:Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"/>', $xml);
        self::assertStringContainsString('<ds:Transform Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>', $xml);
        self::assertStringContainsString('<ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>', $xml);
        self::assertStringContainsString(\sprintf('<ds:X509Certificate>%s</ds:X509Certificate>', (new Keys())->rsaCertificate()->toBase64()), $xml);
        self::assertStringNotContainsString('InclusiveNamespaces', $xml);
        self::assertSame(DigestAlgorithm::Sha256, (new SignatureVerifier())->verify($response, [(new Keys())->rsaCertificate()])->digestAlgorithm);
    }

    public function testSignsWithoutKeyInfo(): void
    {
        $document = (new Samples())->response();
        $assertion = (new Samples())->assertionElement($document);

        $signature = (new Signer(SignatureAlgorithm::EcdsaSha256))->sign($assertion, (new Keys())->ec256PrivateKey());

        self::assertSame($signature, (new Samples())->issuerElement($assertion)->nextSibling);
        self::assertSame(0, $signature->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'KeyInfo')->length);
        self::assertSame(SignatureAlgorithm::EcdsaSha256, (new SignatureVerifier())->verify($assertion, [(new Keys())->ec256Certificate()])->signatureAlgorithm);
    }

    public function testSignsAfterAnIssuerThatIsTheOnlyChild(): void
    {
        $request = (new DocumentLoader())->load(
            '<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_request-1"><saml:Issuer>https://sp.example.com</saml:Issuer></samlp:AuthnRequest>',
        )->documentElement;
        self::assertInstanceOf(\DOMElement::class, $request);

        $signature = (new Signer())->sign($request, (new Keys())->rsaPrivateKey());

        self::assertSame('saml:Issuer', $request->firstChild?->nodeName);
        self::assertSame($signature, $request->lastChild);
        self::assertCount(2, $request->childNodes);
    }

    public function testSignsAsFirstChildWithoutIssuer(): void
    {
        $descriptor = (new DocumentLoader())->load(
            '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_metadata-1"><md:Extensions><saml:Issuer>nested</saml:Issuer></md:Extensions></md:EntityDescriptor>',
        )->documentElement;
        self::assertInstanceOf(\DOMElement::class, $descriptor);

        $signature = (new Signer())->sign($descriptor, (new Keys())->rsaPrivateKey());

        self::assertSame($signature, $descriptor->firstChild);
    }

    public function testExplicitInsertionPointWinsOverTheIssuer(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $assertion = (new Samples())->assertionElement($document);

        $signature = (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), insertBefore: $assertion);

        self::assertSame($signature, $assertion->previousSibling);
        self::assertNotSame($signature, (new Samples())->issuerElement($response)->nextSibling);
    }

    public function testWritesInclusiveNamespacesPrefixList(): void
    {
        $document = (new Samples())->response();
        $assertion = (new Samples())->assertionElement($document);

        $signature = (new Signer(inclusivePrefixes: ['xs', 'xsi']))->sign($assertion, (new Keys())->rsaPrivateKey());

        $inclusive = $signature->getElementsByTagNameNS('http://www.w3.org/2001/10/xml-exc-c14n#', 'InclusiveNamespaces')->item(0);
        self::assertInstanceOf(\DOMElement::class, $inclusive);
        self::assertSame('xs xsi', $inclusive->getAttribute('PrefixList'));
        self::assertSame('ds:Transform', $inclusive->parentNode?->nodeName);
        self::assertSame(SignatureAlgorithm::RsaSha256, (new SignatureVerifier())->verify($assertion, [(new Keys())->rsaCertificate()])->signatureAlgorithm);
    }

    public function testSignsWithCustomIdAttribute(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $response->removeAttribute('ID');
        $response->setAttribute('Id', 'custom-1');

        $signature = (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), idAttribute: 'Id');

        self::assertSame('#custom-1', $signature->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'Reference')->item(0)?->attributes?->getNamedItem('URI')?->nodeValue);
    }

    public function testRejectsKeyTypeMismatch(): void
    {
        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Algorithm "http://www.w3.org/2001/04/xmldsig-more#rsa-sha256" cannot be used with a Ec key.');

        (new Signer())->sign((new Samples())->responseElement((new Samples())->response()), (new Keys())->ec256PrivateKey());
    }

    public function testRejectsAlreadySignedElement(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Element <samlp:Response> is already signed.');

        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());
    }

    public function testRejectsForeignInsertionPoint(): void
    {
        $document = (new Samples())->response();
        $response = (new Samples())->responseElement($document);
        $assertionIssuer = (new Samples())->issuerElement((new Samples())->assertionElement($document));

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('The insertion point must be a child of the element being signed.');

        (new Signer())->sign($response, (new Keys())->rsaPrivateKey(), insertBefore: $assertionIssuer);
    }

    public function testRejectsDuplicateIdentifier(): void
    {
        $document = (new Samples())->response();
        (new Samples())->assertionElement($document)->setAttribute('ID', Samples::RESPONSE_ID);

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Identifier "_response-1" is not unique within the document.');

        (new Signer())->sign((new Samples())->responseElement($document), (new Keys())->rsaPrivateKey());
    }

    public function testRejectsDetachedElement(): void
    {
        $detached = (new Samples())->response()->createElementNS('urn:x', 'x:Assertion');
        \assert($detached instanceof \DOMElement);
        $detached->setAttribute('ID', '_detached');

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Node <x:Assertion> is not attached to a document.');

        (new Signer())->sign($detached, (new Keys())->rsaPrivateKey());
    }

    public function testRejectsMissingIdentifier(): void
    {
        $response = (new Samples())->responseElement((new Samples())->response());
        $response->removeAttribute('ID');

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <samlp:Response> lacks a valid "ID" identifier attribute.');

        (new Signer())->sign($response, (new Keys())->rsaPrivateKey());
    }
}

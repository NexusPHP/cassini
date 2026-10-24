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

namespace Nexus\Cassini\Tests\Xml\Encryption;

use Nexus\Cassini\Exception\EncryptionException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;
use Nexus\Cassini\Xml\Encryption\Decryptor;
use Nexus\Cassini\Xml\Encryption\EncryptionPolicy;
use Nexus\Cassini\Xml\Encryption\Encryptor;
use Nexus\Cassini\Xml\Encryption\KeyTransportAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Decryptor::class)]
final class DecryptorTest extends TestCase
{
    private const string XENC = 'http://www.w3.org/2001/04/xmlenc#';
    private const string DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const string UNDECRYPTABLE = 'Encrypted content could not be decrypted.';

    #[DataProvider('provideRoundTripAfterSerializationCases')]
    public function testRoundTripAfterSerialization(DataEncryptionAlgorithm $algorithm): void
    {
        $document = (new Samples())->response();
        $assertion = (new Samples())->assertionElement($document);
        $expected = CanonicalizationMethod::InclusiveWithComments->canonicalize($assertion);
        $encryptedData = (new Encryptor($algorithm))->encrypt($assertion, (new Keys())->rsaCertificate());
        $assertion->parentNode?->replaceChild($encryptedData, $assertion);

        $reloaded = (new DocumentLoader())->load((string) $document->saveXML());
        $reloadedEncryptedData = $reloaded->getElementsByTagNameNS(self::XENC, 'EncryptedData')->item(0);
        self::assertInstanceOf(\DOMElement::class, $reloadedEncryptedData);

        $decrypted = $this->permissiveDecryptor()->decrypt($reloadedEncryptedData, [(new Keys())->otherRsaPrivateKey(), (new Keys())->ec256PrivateKey(), (new Keys())->rsaPrivateKey()]);

        self::assertSame($reloaded, $decrypted->ownerDocument);
        self::assertNull($decrypted->parentNode);
        self::assertSame('saml:Assertion', $decrypted->nodeName);

        $reloadedEncryptedData->parentNode?->replaceChild($decrypted, $reloadedEncryptedData);
        self::assertSame($expected, CanonicalizationMethod::InclusiveWithComments->canonicalize($decrypted));
        self::assertSame('scott@example.org', $decrypted->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'AttributeValue')->item(0)?->textContent);
    }

    /**
     * @return iterable<string, array{DataEncryptionAlgorithm}>
     */
    public static function provideRoundTripAfterSerializationCases(): iterable
    {
        foreach (DataEncryptionAlgorithm::cases() as $algorithm) {
            yield $algorithm->name => [$algorithm];
        }
    }

    public function testDefaultPolicyRejectsCbc(): void
    {
        $encryptedData = $this->encryptedAssertion(DataEncryptionAlgorithm::Aes256Cbc);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Data encryption algorithm "http://www.w3.org/2001/04/xmlenc#aes256-cbc" is not allowed by the active policy.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsRsa15KeyTransport(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $this->child($this->encryptedKey($encryptedData), 'EncryptionMethod')->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmlenc#rsa-1_5');

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Key transport algorithm "http://www.w3.org/2001/04/xmlenc#rsa-1_5" is not supported.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testPolicyRejectsKeyTransportAlgorithm(): void
    {
        $encryptedData = $this->encryptedAssertion();

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Key transport algorithm "http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p" is not allowed by the active policy.');

        (new Decryptor(new EncryptionPolicy(keyTransportAlgorithms: [])))->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    /**
     * Every outcome after the content key is unwrapped must look the same, or the SP becomes a padding oracle.
     */
    public function testCbcTamperingYieldsOneIndistinguishableFailure(): void
    {
        $encryptedData = $this->encryptedAssertion(DataEncryptionAlgorithm::Aes128Cbc);
        $cipherValue = $this->child($this->child($encryptedData, 'CipherData'), 'CipherValue');
        $original = base64_decode($cipherValue->textContent, true);
        \assert(\is_string($original));
        $position = \strlen($original) - 17;
        $decryptor = $this->permissiveDecryptor();
        $successes = 0;

        for ($byte = 0; $byte < 256; ++$byte) {
            $tampered = $original;
            $tampered[$position] = \chr($byte);
            $cipherValue->textContent = base64_encode($tampered);

            try {
                $decryptor->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
                ++$successes;
            } catch (EncryptionException $e) {
                self::assertSame(self::UNDECRYPTABLE, $e->getMessage());
            }
        }

        self::assertLessThanOrEqual(1, $successes);
    }

    public function testRelabelledGcmMessageIsRejectedByDefault(): void
    {
        $encryptedData = $this->encryptedAssertion(DataEncryptionAlgorithm::Aes256Gcm);
        $this->child($encryptedData, 'EncryptionMethod')->setAttribute('Algorithm', DataEncryptionAlgorithm::Aes256Cbc->value);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('is not allowed by the active policy');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testResolvesPrefixesFromTheEncryptedDataContext(): void
    {
        $document = (new DocumentLoader())->load('<a xmlns="urn:a" xmlns:xs="urn:xs" xmlns:xsi="urn:xsi" xmlns:p="urn:p"><placeholder/></a>');
        $placeholder = $document->documentElement?->firstChild;
        \assert($placeholder instanceof \DOMElement);
        $encryptedData = (new Encryptor())->encrypt($placeholder, (new Keys())->rsaCertificate());
        $placeholder->parentNode?->replaceChild($encryptedData, $placeholder);
        $this->replaceCiphertext($encryptedData, '<b xsi:type="xs:string" p:q="1">t</b>');

        $decrypted = (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);

        self::assertSame('urn:a', $decrypted->namespaceURI);
        self::assertSame('xs:string', $decrypted->getAttributeNS('urn:xsi', 'type'));
        self::assertSame('1', $decrypted->getAttributeNS('urn:p', 'q'));

        $encryptedData->parentNode?->replaceChild($decrypted, $encryptedData);
        self::assertSame('urn:xs', $decrypted->lookupNamespaceURI('xs'));
    }

    public function testPreservesNamespaceContextOfTheEncryptedElement(): void
    {
        $document = (new DocumentLoader())->load('<a xmlns="urn:a" xmlns:xs="urn:xs" xmlns:xsi="urn:xsi"><b xsi:type="xs:string">t</b></a>');
        $b = $document->documentElement?->firstChild;
        \assert($b instanceof \DOMElement);
        $encryptedData = (new Encryptor())->encrypt($b, (new Keys())->rsaCertificate());

        $decrypted = (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);

        self::assertSame('urn:a', $decrypted->namespaceURI);
        self::assertSame('urn:xsi', $decrypted->attributes->item(0)?->namespaceURI);
        self::assertSame('xs:string', $decrypted->getAttributeNS('urn:xsi', 'type'));
        self::assertSame('urn:xs', $decrypted->lookupNamespaceURI('xs'));
    }

    public function testDecryptsWithDetachedEncryptedKeySibling(): void
    {
        [$encryptedAssertion, $encryptedData, $encryptedKey] = $this->encryptedAssertionWithDetachedKey();

        $decrypted = (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()], [$encryptedKey]);

        self::assertSame('saml:Assertion', $decrypted->nodeName);
        self::assertSame($encryptedAssertion->ownerDocument, $decrypted->ownerDocument);
    }

    public function testDecryptsWithRetrievalMethod(): void
    {
        [, $encryptedData, $encryptedKey] = $this->encryptedAssertionWithDetachedKey();
        $encryptedKey->setAttribute('Id', '_key-1');
        $decoy = $encryptedKey->cloneNode(true);
        \assert($decoy instanceof \DOMElement);
        $decoy->setAttribute('Id', '_key-0');
        $decoy->getElementsByTagNameNS(self::XENC, 'CipherValue')->item(0)?->replaceChildren(base64_encode('garbage'));
        $this->addRetrievalMethod($encryptedData, '#_key-1');

        $decrypted = (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()], [$decoy, $encryptedKey]);

        self::assertSame('saml:Assertion', $decrypted->nodeName);
    }

    /**
     * @param \Closure(self, \DOMElement, string): void $mutate
     */
    #[DataProvider('provideAPeerValueIsQuotedWithoutControlCharactersCases')]
    public function testAPeerValueIsQuotedWithoutControlCharacters(\Closure $mutate, string $message): void
    {
        $encryptedData = $this->encryptedAssertion();
        $mutate($this, $encryptedData, "urn:x\n2026-10-24 CRIT forged\x01");

        $this->expectExceptionMessage($message);

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    /**
     * @return iterable<string, array{\Closure(self, \DOMElement, string): void, string}>
     */
    public static function provideAPeerValueIsQuotedWithoutControlCharactersCases(): iterable
    {
        $quoted = 'urn:x\n2026-10-24 CRIT forged\001';

        yield 'type' => [
            static function (self $test, \DOMElement $data, string $value): void {
                $data->setAttribute('Type', $value);
            },
            \sprintf('Encrypted data of type "%s" is not supported.', $quoted),
        ];

        yield 'data encryption algorithm' => [
            static function (self $test, \DOMElement $data, string $value): void {
                $test->child($data, 'EncryptionMethod')->setAttribute('Algorithm', $value);
            },
            \sprintf('Data encryption algorithm "%s" is not supported.', $quoted),
        ];

        yield 'key transport algorithm' => [
            static function (self $test, \DOMElement $data, string $value): void {
                $test->child($test->encryptedKey($data), 'EncryptionMethod')->setAttribute('Algorithm', $value);
            },
            \sprintf('Key transport algorithm "%s" is not supported.', $quoted),
        ];

        yield 'OAEP digest' => [
            static function (self $test, \DOMElement $data, string $value): void {
                $test->child($test->child($test->encryptedKey($data), 'EncryptionMethod'), 'DigestMethod', self::DS)->setAttribute('Algorithm', $value);
            },
            \sprintf('OAEP digest "%s" is not supported.', $quoted),
        ];

        yield 'mask generation function' => [
            static function (self $test, \DOMElement $data, string $value): void {
                $mgf = $data->ownerDocument?->createElementNS('http://www.w3.org/2009/xmlenc11#', 'xenc11:MGF');
                \assert($mgf instanceof \DOMElement);
                $mgf->setAttribute('Algorithm', $value);
                $test->child($test->encryptedKey($data), 'EncryptionMethod')->appendChild($mgf);
            },
            \sprintf('OAEP mask generation function "%s" is not supported.', $quoted),
        ];
    }

    public function testAMissingKeyIdIsQuotedWithoutControlCharacters(): void
    {
        [, $encryptedData, $encryptedKey] = $this->encryptedAssertionWithDetachedKey();
        $this->addRetrievalMethod($encryptedData, "#_mis\nsing");

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('No <xenc:EncryptedKey> with Id "_mis\nsing" was supplied.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()], [$encryptedKey]);
    }

    public function testRejectsUnresolvableRetrievalMethod(): void
    {
        [, $encryptedData, $encryptedKey] = $this->encryptedAssertionWithDetachedKey();
        $this->addRetrievalMethod($encryptedData, '#_missing');

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('No <xenc:EncryptedKey> with Id "_missing" was supplied.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()], [$encryptedKey]);
    }

    public function testRejectsMissingEncryptedKey(): void
    {
        [, $encryptedData] = $this->encryptedAssertionWithDetachedKey();

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted data does not reference a usable <xenc:EncryptedKey>.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()], [$encryptedData]);
    }

    public function testRejectsAmbiguousDetachedKeys(): void
    {
        [, $encryptedData, $encryptedKey] = $this->encryptedAssertionWithDetachedKey();

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted data is ambiguous between several <xenc:EncryptedKey> elements.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()], [$encryptedKey, $encryptedKey]);
    }

    public function testRejectsForeignElement(): void
    {
        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Expected <xenc:EncryptedData>, found <samlp:Response>.');

        (new Decryptor())->decrypt((new Samples())->responseElement((new Samples())->response()), [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsContentType(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $encryptedData->setAttribute('Type', 'http://www.w3.org/2001/04/xmlenc#Content');

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Encrypted data of type "http://www.w3.org/2001/04/xmlenc#Content" is not supported.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testAcceptsMissingTypeAttribute(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $encryptedData->removeAttribute('Type');

        self::assertSame('saml:Assertion', (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()])->nodeName);
    }

    public function testRejectsUnknownDataAlgorithm(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $this->child($encryptedData, 'EncryptionMethod')->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmlenc#tripledes-cbc');

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Data encryption algorithm "http://www.w3.org/2001/04/xmlenc#tripledes-cbc" is not supported.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsOaepDigestOtherThanSha1(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $this->child($this->child($this->encryptedKey($encryptedData), 'EncryptionMethod'), 'DigestMethod', self::DS)->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmlenc#sha256');

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('OAEP digest "http://www.w3.org/2001/04/xmlenc#sha256" is not supported.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsMaskGenerationFunctionOtherThanMgf1Sha1(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $document = $encryptedData->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $method = $this->child($this->encryptedKey($encryptedData), 'EncryptionMethod');
        $mgf = $document->createElementNS('http://www.w3.org/2009/xmlenc11#', 'xenc11:MGF');
        \assert($mgf instanceof \DOMElement);
        $mgf->setAttribute('Algorithm', 'http://www.w3.org/2009/xmlenc11#mgf1sha256');
        $method->appendChild($mgf);

        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('OAEP mask generation function "http://www.w3.org/2009/xmlenc11#mgf1sha256" is not supported.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testAcceptsExplicitMgf1Sha1(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $document = $encryptedData->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $mgf = $document->createElementNS('http://www.w3.org/2009/xmlenc11#', 'xenc11:MGF');
        \assert($mgf instanceof \DOMElement);
        $mgf->setAttribute('Algorithm', KeyTransportAlgorithm::MGF1_SHA1);
        $this->child($this->encryptedKey($encryptedData), 'EncryptionMethod')->appendChild($mgf);

        self::assertSame('saml:Assertion', (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()])->nodeName);
    }

    public function testRejectsWhenNoKeyUnwrapsTheContentKey(): void
    {
        $encryptedData = $this->encryptedAssertion();

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage(self::UNDECRYPTABLE);

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->ec256PrivateKey(), (new Keys())->otherRsaPrivateKey()]);
    }

    public function testRejectsContentKeyOfWrongLength(): void
    {
        $encryptedData = $this->encryptedAssertion(DataEncryptionAlgorithm::Aes128Gcm);
        $this->child($encryptedData, 'EncryptionMethod')->setAttribute('Algorithm', DataEncryptionAlgorithm::Aes256Gcm->value);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage(self::UNDECRYPTABLE);

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsTamperedCipherValue(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $this->child($this->child($encryptedData, 'CipherData'), 'CipherValue')->textContent = base64_encode(random_bytes(64));

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage(self::UNDECRYPTABLE);

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsCipherReference(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $cipherData = $this->child($encryptedData, 'CipherData');
        $cipherData->replaceChildren();
        $document = $encryptedData->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $reference = $document->createElementNS(self::XENC, 'xenc:CipherReference');
        \assert($reference instanceof \DOMElement);
        $cipherData->appendChild($reference);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage('Only <xenc:CipherValue> cipher data is supported.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    public function testRejectsMissingCipherData(): void
    {
        $encryptedData = $this->encryptedAssertion();
        $encryptedData->removeChild($this->child($encryptedData, 'CipherData'));

        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <xenc:EncryptedData> is missing the required <xenc:CipherData> child.');

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    #[DataProvider('provideRejectsUnusablePlaintextWithTheSharedMessageCases')]
    public function testRejectsUnusablePlaintextWithTheSharedMessage(string $plaintext): void
    {
        $encryptedData = $this->encryptedAssertion();
        $this->replaceCiphertext($encryptedData, $plaintext);

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage(self::UNDECRYPTABLE);

        (new Decryptor())->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsUnusablePlaintextWithTheSharedMessageCases(): iterable
    {
        yield 'two elements' => ['<x/><y/>'];

        yield 'no element' => ['text only'];

        yield 'malformed' => ['<x>'];

        yield 'doctype' => ['<!DOCTYPE x><x/>'];
    }

    public function testHonoursInjectedLoaderLimitWithTheSharedMessage(): void
    {
        $encryptedData = $this->encryptedAssertion();

        $this->expectException(EncryptionException::class);
        $this->expectExceptionMessage(self::UNDECRYPTABLE);

        (new Decryptor(loader: new DocumentLoader(100)))->decrypt($encryptedData, [(new Keys())->rsaPrivateKey()]);
    }

    private function permissiveDecryptor(): Decryptor
    {
        return new Decryptor(new EncryptionPolicy(DataEncryptionAlgorithm::cases()));
    }

    private function encryptedAssertion(DataEncryptionAlgorithm $algorithm = DataEncryptionAlgorithm::Aes256Gcm): \DOMElement
    {
        $document = (new Samples())->response();

        return (new Encryptor($algorithm))->encrypt((new Samples())->assertionElement($document), (new Keys())->rsaCertificate());
    }

    /**
     * @return array{\DOMElement, \DOMElement, \DOMElement}
     */
    private function encryptedAssertionWithDetachedKey(): array
    {
        $document = (new Samples())->response();
        $assertion = (new Samples())->assertionElement($document);
        $encryptedData = (new Encryptor())->encrypt($assertion, (new Keys())->rsaCertificate());
        $keyInfo = $this->child($encryptedData, 'KeyInfo', self::DS);
        $encryptedKey = $this->child($keyInfo, 'EncryptedKey');
        $encryptedData->removeChild($keyInfo);

        $encryptedAssertion = $document->createElementNS('urn:oasis:names:tc:SAML:2.0:assertion', 'saml:EncryptedAssertion');
        \assert($encryptedAssertion instanceof \DOMElement);
        $encryptedAssertion->appendChild($encryptedData);
        $encryptedAssertion->appendChild($encryptedKey);
        $assertion->parentNode?->replaceChild($encryptedAssertion, $assertion);

        return [$encryptedAssertion, $encryptedData, $encryptedKey];
    }

    private function replaceCiphertext(\DOMElement $encryptedData, string $plaintext): void
    {
        $key = DataEncryptionAlgorithm::Aes256Gcm->generateKey();
        $this->child($this->child($this->encryptedKey($encryptedData), 'CipherData'), 'CipherValue')->textContent = base64_encode((new Keys())->rsaCertificate()->publicKey->encrypt($key, KeyTransportAlgorithm::RsaOaepMgf1p));
        $this->child($this->child($encryptedData, 'CipherData'), 'CipherValue')->textContent = base64_encode(DataEncryptionAlgorithm::Aes256Gcm->encrypt($plaintext, $key));
    }

    private function encryptedKey(\DOMElement $encryptedData): \DOMElement
    {
        return $this->child($this->child($encryptedData, 'KeyInfo', self::DS), 'EncryptedKey');
    }

    private function addRetrievalMethod(\DOMElement $encryptedData, string $uri): void
    {
        $document = $encryptedData->ownerDocument;
        \assert($document instanceof \DOMDocument);
        $keyInfo = $document->createElementNS(self::DS, 'ds:KeyInfo');
        \assert($keyInfo instanceof \DOMElement);
        $retrievalMethod = $document->createElementNS(self::DS, 'ds:RetrievalMethod');
        \assert($retrievalMethod instanceof \DOMElement);
        $retrievalMethod->setAttribute('URI', $uri);
        $keyInfo->appendChild($retrievalMethod);
        $encryptedData->insertBefore($keyInfo, $this->child($encryptedData, 'CipherData'));
    }

    private function child(\DOMElement $parent, string $localName, string $namespace = self::XENC): \DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === $namespace && $child->localName === $localName) {
                return $child;
            }
        }

        throw new \LogicException(\sprintf('No <%s> child.', $localName));
    }
}

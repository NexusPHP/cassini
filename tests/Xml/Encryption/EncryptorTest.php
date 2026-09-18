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

use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Exception\EncryptionException;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;
use Nexus\Cassini\Xml\Encryption\Encryptor;
use Nexus\Cassini\Xml\Encryption\KeyTransportAlgorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(Encryptor::class)]
final class EncryptorTest extends TestCase
{
    public function testDefaults(): void
    {
        $encryptor = new Encryptor();

        self::assertSame(DataEncryptionAlgorithm::Aes256Gcm, $encryptor->dataAlgorithm);
        self::assertSame(KeyTransportAlgorithm::RsaOaepMgf1p->value, $encryptor->keyTransportAlgorithm->value);
    }

    public function testProducesEncryptedDataWithInlineEncryptedKeyAndCertificate(): void
    {
        $document = (new Samples())->response();
        $assertion = (new Samples())->assertionElement($document);

        $encryptedData = (new Encryptor(DataEncryptionAlgorithm::Aes128Cbc))->encrypt($assertion, (new Keys())->rsaCertificate());

        self::assertSame($document, $encryptedData->ownerDocument);
        self::assertNull($encryptedData->parentNode);
        self::assertSame('xenc:EncryptedData', $encryptedData->nodeName);
        self::assertSame('http://www.w3.org/2001/04/xmlenc#Element', $encryptedData->getAttribute('Type'));

        $xml = (string) $document->saveXML($encryptedData);
        self::assertStringContainsString('<xenc:EncryptionMethod Algorithm="http://www.w3.org/2001/04/xmlenc#aes128-cbc"/>', $xml);
        self::assertStringContainsString('<xenc:EncryptionMethod Algorithm="http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p"><ds:DigestMethod Algorithm="http://www.w3.org/2000/09/xmldsig#sha1"/></xenc:EncryptionMethod>', $xml);
        self::assertStringContainsString(\sprintf('<ds:X509Certificate>%s</ds:X509Certificate>', (new Keys())->rsaCertificate()->toBase64()), $xml);
        self::assertSame(2, substr_count($xml, '<xenc:CipherValue>'));
        self::assertStringNotContainsString('scott@example.org', $xml);

        $encryptedKey = $encryptedData->getElementsByTagNameNS('http://www.w3.org/2001/04/xmlenc#', 'EncryptedKey')->item(0);
        self::assertInstanceOf(\DOMElement::class, $encryptedKey);
        self::assertSame('ds:KeyInfo', $encryptedKey->parentNode?->nodeName);
        self::assertSame($encryptedData, $encryptedKey->parentNode->parentNode);
    }

    public function testRejectsRecipientKeyThatCannotTransportTheContentKey(): void
    {
        $document = (new Samples())->response();

        try {
            (new Encryptor())->encrypt((new Samples())->assertionElement($document), (new Keys())->ec256Certificate());
            self::fail('An elliptic curve recipient must be rejected.');
        } catch (EncryptionException $e) {
            self::assertSame('Algorithm "http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p" cannot be used with a Ec key.', $e->getMessage());
            self::assertInstanceOf(CredentialException::class, $e->getPrevious());
        }
    }

    public function testOmitsCertificateForBarePublicKey(): void
    {
        $document = (new Samples())->response();
        $encryptedData = (new Encryptor())->encrypt((new Samples())->assertionElement($document), (new Keys())->rsaCertificate()->publicKey);

        self::assertSame(0, $encryptedData->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'X509Certificate')->length);
        self::assertSame(1, $encryptedData->getElementsByTagNameNS('http://www.w3.org/2000/09/xmldsig#', 'KeyInfo')->length);
    }
}

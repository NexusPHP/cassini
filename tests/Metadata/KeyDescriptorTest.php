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

namespace Nexus\Cassini\Tests\Metadata;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Metadata\EncryptionMethod;
use Nexus\Cassini\Metadata\KeyDescriptor;
use Nexus\Cassini\Metadata\KeyUse;
use Nexus\Cassini\Tests\Fixtures\Keys;
use Nexus\Cassini\Tests\Fixtures\Samples;
use Nexus\Cassini\Xml\XmlNamespace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(KeyDescriptor::class)]
#[CoversClass(EncryptionMethod::class)]
final class KeyDescriptorTest extends TestCase
{
    private const string FULL = <<<'XML'
        <md:KeyDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" use="encryption">
          <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
            <ds:X509Data>
              <ds:X509Certificate>%s</ds:X509Certificate>
            </ds:X509Data>
            <ds:X509Data>
              <ds:X509Certificate>%s</ds:X509Certificate>
            </ds:X509Data>
          </ds:KeyInfo>
          <md:EncryptionMethod Algorithm="http://www.w3.org/2009/xmlenc11#aes256-gcm"/>
          <md:EncryptionMethod Algorithm="http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p">
            <xenc:KeySize xmlns:xenc="http://www.w3.org/2001/04/xmlenc#">2048</xenc:KeySize>
            <xenc:OAEPparams xmlns:xenc="http://www.w3.org/2001/04/xmlenc#">9lWu3Q==</xenc:OAEPparams>
            <ds:DigestMethod xmlns:ds="http://www.w3.org/2000/09/xmldsig#" Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>
          </md:EncryptionMethod>
        </md:KeyDescriptor>
        XML;

    public function testFromXml(): void
    {
        $samples = new Samples();
        $descriptor = KeyDescriptor::fromXml($samples->element($this->full()));

        self::assertSame(KeyUse::Encryption, $descriptor->use);
        self::assertSame(
            [(new Keys())->rsaCertificate()->fingerprint(), (new Keys())->ec256Certificate()->fingerprint()],
            $this->fingerprints($descriptor),
        );

        [$dataEncryption, $keyTransport] = $descriptor->encryptionMethods;

        self::assertSame('http://www.w3.org/2009/xmlenc11#aes256-gcm', $dataEncryption->algorithm);
        self::assertNull($dataEncryption->keySize);
        self::assertNull($dataEncryption->oaepParams);
        self::assertSame([], $dataEncryption->others);
        self::assertSame('http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p', $keyTransport->algorithm);
        self::assertSame(2048, $keyTransport->keySize);
        self::assertSame('9lWu3Q==', $keyTransport->oaepParams);
        self::assertCount(1, $keyTransport->others);
        self::assertSame('DigestMethod', $keyTransport->others[0]->node->localName);
    }

    public function testToXml(): void
    {
        $descriptor = new KeyDescriptor(
            [(new Keys())->rsaCertificate(), (new Keys())->ec256Certificate()],
            KeyUse::Encryption,
            [
                new EncryptionMethod('http://www.w3.org/2009/xmlenc11#aes256-gcm'),
                new EncryptionMethod(
                    'http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p',
                    2048,
                    '9lWu3Q==',
                    [
                        (new Samples())->element(
                            '<ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>',
                        ),
                    ],
                ),
            ],
        );

        self::assertSame($this->full(), (new Samples())->serialize($descriptor->toXml(new \DOMDocument())));
    }

    public function testOnlyTheFirstCertificateOfAChainIsKept(): void
    {
        $keys = new Keys();
        $descriptor = KeyDescriptor::fromXml((new Samples())->element(\sprintf(
            <<<'XML'
                <md:KeyDescriptor>
                  <ds:KeyInfo>
                    <ds:KeyName>ignored</ds:KeyName>
                    <ds:X509Data>
                      <ds:X509SubjectName>CN=ignored</ds:X509SubjectName>
                      <ds:X509Certificate>%s</ds:X509Certificate>
                      <ds:X509Certificate>%s</ds:X509Certificate>
                    </ds:X509Data>
                    <ds:X509Data/>
                    <ds:X509Data>
                      <ds:X509Certificate>%s</ds:X509Certificate>
                      <ds:X509Certificate>%s</ds:X509Certificate>
                    </ds:X509Data>
                  </ds:KeyInfo>
                </md:KeyDescriptor>
                XML,
            $keys->rsaCertificate()->toBase64(),
            $keys->otherRsaCertificate()->toBase64(),
            $keys->ec256Certificate()->toBase64(),
            $keys->ec521Certificate()->toBase64(),
        )));

        self::assertNull($descriptor->use);
        self::assertSame(
            [$keys->rsaCertificate()->fingerprint(), $keys->ec256Certificate()->fingerprint()],
            $this->fingerprints($descriptor),
        );
        self::assertSame([], $descriptor->encryptionMethods);
    }

    public function testACertificateThatCannotBeLoadedIsNotKept(): void
    {
        $keys = new Keys();
        $descriptor = KeyDescriptor::fromXml((new Samples())->element(\sprintf(
            <<<'XML'
                <md:KeyDescriptor use="signing">
                  <ds:KeyInfo>
                    <ds:X509Data><ds:X509Certificate>QUJD</ds:X509Certificate></ds:X509Data>
                    <ds:X509Data><ds:X509Certificate>%s</ds:X509Certificate></ds:X509Data>
                  </ds:KeyInfo>
                </md:KeyDescriptor>
                XML,
            $keys->rsaCertificate()->toBase64(),
        )));

        self::assertSame([$keys->rsaCertificate()->fingerprint()], $this->fingerprints($descriptor));
    }

    public function testKeyInfoWithoutACertificateYieldsNoKey(): void
    {
        $descriptor = KeyDescriptor::fromXml((new Samples())->element(
            '<md:KeyDescriptor use="signing"><ds:KeyInfo><ds:KeyName>name</ds:KeyName></ds:KeyInfo></md:KeyDescriptor>',
        ));

        self::assertSame(KeyUse::Signing, $descriptor->use);
        self::assertSame([], $descriptor->certificates);
    }

    public function testTheKeyInfoThatWasReadIsWrittenAgain(): void
    {
        $samples = new Samples();
        $keys = new Keys();
        $xml = $samples->compact(\sprintf(
            <<<'XML'
                <md:KeyDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" use="signing">
                  <ds:KeyInfo xmlns:ds="http://www.w3.org/2000/09/xmldsig#">
                    <ds:KeyName>idp-2026</ds:KeyName>
                    <ds:X509Data>
                      <ds:X509SubjectName>CN=idp</ds:X509SubjectName>
                      <ds:X509Certificate>%s</ds:X509Certificate>
                      <ds:X509Certificate>%s</ds:X509Certificate>
                    </ds:X509Data>
                  </ds:KeyInfo>
                </md:KeyDescriptor>
                XML,
            $keys->rsaCertificate()->toBase64(),
            $keys->otherRsaCertificate()->toBase64(),
        ));
        $descriptor = KeyDescriptor::fromXml($samples->element($xml));

        self::assertSame([$keys->rsaCertificate()->fingerprint()], $this->fingerprints($descriptor));
        self::assertTrue($descriptor->keyInfo?->is(XmlNamespace::Signature, 'KeyInfo'));
        self::assertSame($xml, $samples->serialize($descriptor->toXml(new \DOMDocument())));
        self::assertNull((new KeyDescriptor([$keys->rsaCertificate()]))->keyInfo);
    }

    public function testKeyWithoutUseServesBothPurposes(): void
    {
        $either = new KeyDescriptor([]);
        $signing = new KeyDescriptor([], KeyUse::Signing);

        self::assertTrue($either->isFor(KeyUse::Signing));
        self::assertTrue($either->isFor(KeyUse::Encryption));
        self::assertTrue($signing->isFor(KeyUse::Signing));
        self::assertFalse($signing->isFor(KeyUse::Encryption));
    }

    public function testRequiresKeyInfo(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <md:KeyDescriptor> is missing the required <ds:KeyInfo> child.');

        KeyDescriptor::fromXml((new Samples())->element('<md:KeyDescriptor/>'));
    }

    public function testRejectsUnknownUse(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Key use "both" is not defined by SAML 2.0.');

        KeyDescriptor::fromXml((new Samples())->element('<md:KeyDescriptor use="both"><ds:KeyInfo/></md:KeyDescriptor>'));
    }

    #[DataProvider('provideRejectsEncryptionMethodCases')]
    public function testRejectsEncryptionMethod(string $method, string $message): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage($message);

        KeyDescriptor::fromXml((new Samples())->element(\sprintf(
            '<md:KeyDescriptor xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"><ds:KeyInfo/>%s</md:KeyDescriptor>',
            $method,
        )));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRejectsEncryptionMethodCases(): iterable
    {
        yield 'no algorithm' => [
            '<md:EncryptionMethod/>',
            'Element <md:EncryptionMethod> is missing the required "Algorithm" attribute.',
        ];

        yield 'key size that is not an integer' => [
            '<md:EncryptionMethod Algorithm="urn:a"><xenc:KeySize>large</xenc:KeySize></md:EncryptionMethod>',
            'Element <xenc:KeySize> does not contain a valid non-negative integer.',
        ];

        yield 'repeated key size' => [
            '<md:EncryptionMethod Algorithm="urn:a"><xenc:KeySize>1</xenc:KeySize><xenc:KeySize>2</xenc:KeySize></md:EncryptionMethod>',
            'Element <md:EncryptionMethod> has more than one <xenc:KeySize> child.',
        ];

        yield 'blank parameters' => [
            '<md:EncryptionMethod Algorithm="urn:a"><xenc:OAEPparams/></md:EncryptionMethod>',
            'Element <xenc:OAEPparams> must not be empty.',
        ];

        yield 'repeated parameters' => [
            '<md:EncryptionMethod Algorithm="urn:a"><xenc:OAEPparams>YQ==</xenc:OAEPparams><xenc:OAEPparams>Yg==</xenc:OAEPparams></md:EncryptionMethod>',
            'Element <md:EncryptionMethod> has more than one <xenc:OAEPparams> child.',
        ];
    }

    public function testEncryptionMethodKeepsNoUnknownElementOfTheEncryptionNamespace(): void
    {
        $method = EncryptionMethod::fromXml((new Samples())->element(
            '<md:EncryptionMethod Algorithm="urn:a"><xenc:Unknown xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"/></md:EncryptionMethod>',
        ));

        self::assertSame([], $method->others);
    }

    public function testEncryptionMethodWritesAKeySizeOfZero(): void
    {
        $samples = new Samples();
        $xml = $samples->serialize((new EncryptionMethod('urn:a', 0))->toXml(new \DOMDocument()));

        self::assertSame($samples->compact(<<<'XML'
            <md:EncryptionMethod xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata" Algorithm="urn:a">
              <xenc:KeySize xmlns:xenc="http://www.w3.org/2001/04/xmlenc#">0</xenc:KeySize>
            </md:EncryptionMethod>
            XML), $xml);
        self::assertSame(0, EncryptionMethod::fromXml($samples->element($xml))->keySize);
    }

    public function testRejectsACertificateThatIsNotBase64(): void
    {
        $this->expectException(XmlException::class);
        $this->expectExceptionMessage('Element <ds:X509Certificate> does not contain valid base64 content.');

        KeyDescriptor::fromXml((new Samples())->element(<<<'XML'
            <md:KeyDescriptor>
              <ds:KeyInfo>
                <ds:X509Data><ds:X509Certificate>-----BEGIN CERTIFICATE-----</ds:X509Certificate></ds:X509Data>
              </ds:KeyInfo>
            </md:KeyDescriptor>
            XML));
    }

    /**
     * @return list<string>
     */
    private function fingerprints(KeyDescriptor $descriptor): array
    {
        return array_map(
            static fn(Certificate $certificate): string => $certificate->fingerprint(),
            $descriptor->certificates,
        );
    }

    private function full(): string
    {
        return (new Samples())->compact(\sprintf(
            self::FULL,
            (new Keys())->rsaCertificate()->toBase64(),
            (new Keys())->ec256Certificate()->toBase64(),
        ));
    }
}

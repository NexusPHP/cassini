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

namespace Nexus\Cassini\Xml\Encryption;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PublicKey;
use Nexus\Cassini\Exception\CredentialException;
use Nexus\Cassini\Exception\EncryptionException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\CanonicalizationMethod;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Producer of `<xenc:EncryptedData>` elements wrapping a single XML element (core §6.1).
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §6
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-EncryptedData
 */
final readonly class Encryptor
{
    public const string TYPE_ELEMENT = 'http://www.w3.org/2001/04/xmlenc#Element';

    public function __construct(
        public DataEncryptionAlgorithm $dataAlgorithm = DataEncryptionAlgorithm::Aes256Gcm,
        public KeyTransportAlgorithm $keyTransportAlgorithm = KeyTransportAlgorithm::RsaOaepMgf1p,
    ) {
    }

    /**
     * Returns a detached `<xenc:EncryptedData>` owned by the element's document,
     * with the wrapped key inline in `<ds:KeyInfo>`.
     *
     * @throws EncryptionException
     * @throws XmlException
     */
    public function encrypt(\DOMElement $element, Certificate|PublicKey $recipient): \DOMElement
    {
        $document = (new Element($element))->document();
        $publicKey = $recipient instanceof Certificate ? $recipient->publicKey : $recipient;

        $contentKey = $this->dataAlgorithm->generateKey();
        $plaintext = CanonicalizationMethod::InclusiveWithComments->canonicalize($element);
        $ciphertext = $this->dataAlgorithm->encrypt($plaintext, $contentKey);

        try {
            $wrappedKey = $publicKey->encrypt($contentKey, $this->keyTransportAlgorithm);
        } catch (CredentialException $e) {
            throw new EncryptionException($e->getMessage(), previous: $e);
        }

        $encryptedData = XmlNamespace::Encryption->element($document, 'EncryptedData');
        $encryptedData->setAttribute('Type', self::TYPE_ELEMENT);
        $encryptedData->appendChild($this->encryptionMethod($document, $this->dataAlgorithm->value));

        $keyInfo = XmlNamespace::Signature->element($document, 'KeyInfo');
        $encryptedData->appendChild($keyInfo);
        $encryptedKey = XmlNamespace::Encryption->element($document, 'EncryptedKey');
        $keyInfo->appendChild($encryptedKey);
        $keyTransportMethod = $this->encryptionMethod($document, $this->keyTransportAlgorithm->value);
        $encryptedKey->appendChild($keyTransportMethod);
        $digestMethod = XmlNamespace::Signature->element($document, 'DigestMethod');
        $digestMethod->setAttribute('Algorithm', $this->keyTransportAlgorithm->digestAlgorithm()->value);
        $keyTransportMethod->appendChild($digestMethod);

        if ($recipient instanceof Certificate) {
            $recipientKeyInfo = XmlNamespace::Signature->element($document, 'KeyInfo');
            $x509Data = XmlNamespace::Signature->element($document, 'X509Data');
            $x509Data->appendChild(
                XmlNamespace::Signature->element($document, 'X509Certificate', $recipient->toBase64()),
            );
            $recipientKeyInfo->appendChild($x509Data);
            $encryptedKey->appendChild($recipientKeyInfo);
        }

        $encryptedKey->appendChild($this->cipherData($document, $wrappedKey));
        $encryptedData->appendChild($this->cipherData($document, $ciphertext));

        return $encryptedData;
    }

    private function encryptionMethod(\DOMDocument $document, string $algorithm): \DOMElement
    {
        $element = XmlNamespace::Encryption->element($document, 'EncryptionMethod');
        $element->setAttribute('Algorithm', $algorithm);

        return $element;
    }

    private function cipherData(\DOMDocument $document, string $bytes): \DOMElement
    {
        $cipherData = XmlNamespace::Encryption->element($document, 'CipherData');
        $cipherData->appendChild(XmlNamespace::Encryption->element($document, 'CipherValue', base64_encode($bytes)));

        return $cipherData;
    }
}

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

use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Exception\EncryptionException;
use Nexus\Cassini\Exception\UnsupportedAlgorithmException;
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;

/**
 * Consumer of `<xenc:EncryptedData>` elements wrapping a single XML element (core §6.1).
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §6
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-EncryptedData
 * @see https://www.w3.org/TR/xmlenc-core1/#sec-RSA-OAEP
 */
final readonly class Decryptor
{
    public function __construct(
        private EncryptionPolicy $policy = new EncryptionPolicy(),
        private DocumentLoader $loader = new DocumentLoader(),
    ) {
    }

    /**
     * Returns the decrypted element imported into the document of `$encryptedData`, without replacing anything.
     *
     * @param iterable<PrivateKey>  $keys
     * @param iterable<\DOMElement> $detachedEncryptedKeys `<xenc:EncryptedKey>` siblings that may carry the content key
     *
     * @throws EncryptionException
     * @throws UnsupportedAlgorithmException
     * @throws XmlException
     */
    public function decrypt(
        \DOMElement $encryptedData,
        #[\SensitiveParameter]
        iterable $keys,
        iterable $detachedEncryptedKeys = [],
    ): \DOMElement {
        $encrypted = new Element($encryptedData);

        if (! $encrypted->is(XmlNamespace::Encryption, 'EncryptedData')) {
            throw new EncryptionException(\sprintf(
                'Expected <xenc:EncryptedData>, found <%s>.',
                $encryptedData->nodeName,
            ));
        }

        $type = $encrypted->attribute('Type');

        if (null !== $type && Encryptor::TYPE_ELEMENT !== $type) {
            throw new EncryptionException(\sprintf(
                'Encrypted data of type "%s" is not supported.',
                addcslashes($type, "\0..\37\177"),
            ));
        }

        $dataAlgorithm = $this->dataAlgorithm($encrypted);
        $encryptedKey = $this->locateEncryptedKey($encrypted, $detachedEncryptedKeys);
        $contentKey = $this->unwrapContentKey($encryptedKey, $keys, $dataAlgorithm);
        $ciphertext = $this->readCipherValue($encrypted);

        try {
            return $this->parseFragment($dataAlgorithm->decrypt($ciphertext, $contentKey), $encrypted);
        } catch (XmlException) {
            throw new EncryptionException(DataEncryptionAlgorithm::UNDECRYPTABLE);
        }
    }

    /**
     * @throws UnsupportedAlgorithmException
     */
    private function dataAlgorithm(Element $encrypted): DataEncryptionAlgorithm
    {
        $uri = $encrypted->requireChild(XmlNamespace::Encryption, 'EncryptionMethod')->requireAttribute('Algorithm');
        $algorithm = DataEncryptionAlgorithm::tryFrom($uri) ?? throw new UnsupportedAlgorithmException(
            \sprintf('Data encryption algorithm "%s" is not supported.', addcslashes($uri, "\0..\37\177")),
        );
        $this->policy->assertDataAlgorithmAllowed($algorithm);

        return $algorithm;
    }

    /**
     * @param iterable<\DOMElement> $detachedEncryptedKeys
     *
     * @throws EncryptionException
     */
    private function locateEncryptedKey(Element $encrypted, iterable $detachedEncryptedKeys): Element
    {
        $keyInfo = $encrypted->child(XmlNamespace::Signature, 'KeyInfo');
        $inline = $keyInfo?->child(XmlNamespace::Encryption, 'EncryptedKey');

        if ($inline instanceof Element) {
            return $inline;
        }

        $candidates = [];

        foreach ($detachedEncryptedKeys as $candidate) {
            $element = new Element($candidate);

            if ($element->is(XmlNamespace::Encryption, 'EncryptedKey')) {
                $candidates[] = $element;
            }
        }

        $retrievalMethod = $keyInfo?->child(XmlNamespace::Signature, 'RetrievalMethod');

        if ($retrievalMethod instanceof Element) {
            $target = ltrim($retrievalMethod->requireAttribute('URI'), '#');

            foreach ($candidates as $candidate) {
                if ($candidate->attribute('Id') === $target) {
                    return $candidate;
                }
            }

            throw new EncryptionException(\sprintf(
                'No <xenc:EncryptedKey> with Id "%s" was supplied.',
                addcslashes($target, "\0..\37\177"),
            ));
        }

        return match (\count($candidates)) {
            0 => throw new EncryptionException('Encrypted data does not reference a usable <xenc:EncryptedKey>.'),
            1 => $candidates[0],
            default => throw new EncryptionException(
                'Encrypted data is ambiguous between several <xenc:EncryptedKey> elements.',
            ),
        };
    }

    /**
     * @param iterable<PrivateKey> $keys
     *
     * @throws EncryptionException
     * @throws UnsupportedAlgorithmException
     */
    private function unwrapContentKey(
        Element $encryptedKey,
        #[\SensitiveParameter]
        iterable $keys,
        DataEncryptionAlgorithm $dataAlgorithm,
    ): string {
        $keyTransport = $this->keyTransportAlgorithm(
            $encryptedKey->requireChild(XmlNamespace::Encryption, 'EncryptionMethod'),
        );
        $wrappedKey = $this->readCipherValue($encryptedKey);

        foreach ($keys as $key) {
            if ($keyTransport->keyType() !== $key->type) {
                continue;
            }

            $contentKey = $key->decrypt($wrappedKey, $keyTransport);

            if (null !== $contentKey && \strlen($contentKey) === $dataAlgorithm->keyLength()) {
                return $contentKey;
            }
        }

        throw new EncryptionException(DataEncryptionAlgorithm::UNDECRYPTABLE);
    }

    /**
     * XML Encryption §5.5.2: the OAEP digest and mask generation function default to SHA-1
     * and may be declared explicitly.
     *
     * @throws UnsupportedAlgorithmException
     */
    private function keyTransportAlgorithm(Element $encryptionMethod): KeyTransportAlgorithm
    {
        $uri = $encryptionMethod->requireAttribute('Algorithm');
        $algorithm = KeyTransportAlgorithm::tryFrom($uri) ?? throw new UnsupportedAlgorithmException(
            \sprintf('Key transport algorithm "%s" is not supported.', addcslashes($uri, "\0..\37\177")),
        );
        $this->policy->assertKeyTransportAlgorithmAllowed($algorithm);

        $digest = $encryptionMethod->child(XmlNamespace::Signature, 'DigestMethod')?->requireAttribute('Algorithm');

        if (null !== $digest && $algorithm->digestAlgorithm()->value !== $digest) {
            throw new UnsupportedAlgorithmException(\sprintf(
                'OAEP digest "%s" is not supported.',
                addcslashes($digest, "\0..\37\177"),
            ));
        }

        $maskGeneration = $encryptionMethod->child(XmlNamespace::Encryption11, 'MGF')?->requireAttribute('Algorithm');

        if (null !== $maskGeneration && KeyTransportAlgorithm::MGF1_SHA1 !== $maskGeneration) {
            throw new UnsupportedAlgorithmException(\sprintf(
                'OAEP mask generation function "%s" is not supported.',
                addcslashes($maskGeneration, "\0..\37\177"),
            ));
        }

        return $algorithm;
    }

    /**
     * @throws EncryptionException
     */
    private function readCipherValue(Element $parent): string
    {
        $cipherValue = $parent
            ->requireChild(XmlNamespace::Encryption, 'CipherData')
            ->child(XmlNamespace::Encryption, 'CipherValue')
        ;

        if (! $cipherValue instanceof Element) {
            throw new EncryptionException('Only <xenc:CipherValue> cipher data is supported.');
        }

        return $cipherValue->base64();
    }

    /**
     * @throws XmlException
     */
    private function parseFragment(#[\SensitiveParameter] string $plaintext, Element $context): \DOMElement
    {
        $wrapper = $this->loader->load(\sprintf(
            '<root%s>%s</root>',
            $this->inScopeNamespaceDeclarations($context),
            $plaintext,
        ))->documentElement;
        \assert($wrapper instanceof \DOMElement);
        $elements = [];

        foreach ($wrapper->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $elements[] = $child;
            }
        }

        if (\count($elements) !== 1) {
            throw new XmlException('Decrypted content is not a single XML element.');
        }

        $imported = $context->document()->importNode($elements[0], true);
        \assert($imported instanceof \DOMElement);

        return $imported;
    }

    private function inScopeNamespaceDeclarations(Element $context): string
    {
        $xpath = new \DOMXPath($context->document());
        $namespaces = $xpath->query('namespace::*', $context->node);
        \assert($namespaces instanceof \DOMNodeList);
        $declarations = [];

        foreach ($namespaces as $namespace) {
            \assert($namespace instanceof \DOMNameSpaceNode);

            if ('xml' === $namespace->prefix) {
                continue;
            }

            $attribute = '' === $namespace->prefix ? 'xmlns' : \sprintf('xmlns:%s', $namespace->prefix);
            $declarations[] = \sprintf(' %s="%s"', $attribute, htmlspecialchars($namespace->nodeValue ?? ''));
        }

        return implode('', $declarations);
    }
}

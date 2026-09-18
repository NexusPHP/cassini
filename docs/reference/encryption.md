# Encryption reference

Namespace: `Nexus\Cassini\Xml\Encryption`

The classes implement XML Encryption as SAML 2.0 uses it (core section 6). They support only encrypted data of the type `http://www.w3.org/2001/04/xmlenc#Element`.

## Encryptor

| Member | Description |
|---|---|
| `__construct(DataEncryptionAlgorithm $dataAlgorithm = Aes256Gcm, KeyTransportAlgorithm $keyTransportAlgorithm = RsaOaepMgf1p)` | |
| `encrypt(DOMElement $element, Certificate\|PublicKey $recipient): DOMElement` | Returns an `<xenc:EncryptedData>` element. The element is not attached. |

`encrypt()` makes a new content key for each call. It puts the `<xenc:EncryptedKey>` in the `<ds:KeyInfo>` of the result. If the recipient is a `Certificate`, the encrypted key contains the certificate.

`encrypt()` does not change the document.

## Decryptor

| Member | Description |
|---|---|
| `__construct(EncryptionPolicy $policy = new EncryptionPolicy(), DocumentLoader $loader = new DocumentLoader())` | |
| `decrypt(DOMElement $encryptedData, iterable $keys, iterable $detachedEncryptedKeys = []): DOMElement` | Returns the decrypted element. The element belongs to the document of `$encryptedData`, but it is not attached. |

`$keys` contains `PrivateKey` objects. The decryptor ignores keys that are not RSA keys.

`$detachedEncryptedKeys` contains `<xenc:EncryptedKey>` elements that are not inside `<xenc:EncryptedData>`.

`decrypt()` does not change the document.

`decrypt()` throws `EncryptionException`, `UnsupportedAlgorithmException` or `XmlException`.

These failures have the same message, `Encrypted content could not be decrypted.`:

- No key can decrypt the content key.
- The content key cannot decrypt the content.
- The decrypted content is not one XML element.

A failure in the structure of the XML, such as an absent `<xenc:CipherData>` or an algorithm that is not supported, has its own message. Such a failure does not depend on a key.

## EncryptionPolicy

| Member | Description |
|---|---|
| `__construct(array $dataAlgorithms, array $keyTransportAlgorithms)` | The default lists contain the three AES-GCM algorithms and `RsaOaepMgf1p`. |
| `assertDataAlgorithmAllowed(DataEncryptionAlgorithm $algorithm): void` | Throws `UnsupportedAlgorithmException`. |
| `assertKeyTransportAlgorithmAllowed(KeyTransportAlgorithm $algorithm): void` | Throws `UnsupportedAlgorithmException`. |

## DataEncryptionAlgorithm

| Case | URI | Authenticated |
|---|---|---|
| `Aes128Cbc` | `http://www.w3.org/2001/04/xmlenc#aes128-cbc` | No |
| `Aes192Cbc` | `http://www.w3.org/2001/04/xmlenc#aes192-cbc` | No |
| `Aes256Cbc` | `http://www.w3.org/2001/04/xmlenc#aes256-cbc` | No |
| `Aes128Gcm` | `http://www.w3.org/2009/xmlenc11#aes128-gcm` | Yes |
| `Aes192Gcm` | `http://www.w3.org/2009/xmlenc11#aes192-gcm` | Yes |
| `Aes256Gcm` | `http://www.w3.org/2009/xmlenc11#aes256-gcm` | Yes |

| Method | Description |
|---|---|
| `keyLength(): int` | The key length in bytes. |
| `isAuthenticated(): bool` | |
| `cipher(): string` | The OpenSSL cipher name. |
| `generateKey(): string` | A random key of the correct length. |
| `encrypt(string $plaintext, string $key): string` | Returns the initialization vector, the ciphertext, and the tag for AES-GCM. |
| `decrypt(string $data, string $key): string` | Throws `EncryptionException`. |

## KeyTransportAlgorithm

| Case | URI |
|---|---|
| `RsaOaepMgf1p` | `http://www.w3.org/2001/04/xmlenc#rsa-oaep-mgf1p` |

The algorithm uses SHA-1 for the OAEP digest and for the mask generation function. The decryptor rejects other values of `<ds:DigestMethod>` and `<xenc11:MGF>`.

The library does not support RSA PKCS#1 v1.5 key transport.

Methods: `keyType(): KeyType`, `digestAlgorithm(): DigestAlgorithm`, `opensslPadding(): int`.

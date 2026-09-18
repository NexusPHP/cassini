# Encrypt an element

You can encrypt an assertion, a name identifier, or an attribute for one recipient.

## Encrypt an assertion

1. Get the certificate or public key of the recipient. The key must be an RSA key.
2. Call `encrypt()`. It returns an `<xenc:EncryptedData>` element and does not change the document.
3. Put the result in the container element that SAML specifies, then replace the initial element.

```php
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Xml\Encryption\Encryptor;
use Nexus\Cassini\Xml\XmlNamespace;

$encryptedData = (new Encryptor())->encrypt($assertion, Certificate::fromFile('sp.crt'));

$container = XmlNamespace::Assertion->element($assertion->ownerDocument, 'EncryptedAssertion');
$container->appendChild($encryptedData);

$assertion->parentNode->replaceChild($container, $assertion);
```

The containers are `<saml:EncryptedAssertion>`, `<saml:EncryptedID>` and `<saml:EncryptedAttribute>`.

The default algorithms are AES-256-GCM for the content and RSA-OAEP for the content key. The encrypted key is inside `<ds:KeyInfo>` of the `<xenc:EncryptedData>` element.

## Encrypt for a recipient that does not support AES-GCM

Give the content algorithm to the constructor:

```php
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;

$encryptor = new Encryptor(DataEncryptionAlgorithm::Aes256Cbc);
```

Caution: AES-CBC has no integrity protection. Sign the message if you use AES-CBC.

## Sign and encrypt

1. Sign the assertion.
2. Encrypt the signed assertion.
3. Sign the response.

## Errors

| Condition | Exception |
|---|---|
| The recipient key is not an RSA key, or OpenSSL cannot encrypt the content key | `EncryptionException` |
| The element is not in a document | `XmlException` |

Refer to the [encryption reference](../reference/encryption.md).

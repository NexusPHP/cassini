# Decrypt an element

## Decrypt an assertion

1. Verify the signature of the response, if the response has one. Refer to [Verify a signature](verify-a-signature.md).
2. Find the `<xenc:EncryptedData>` element in the `<saml:EncryptedAssertion>` container.
3. Call `decrypt()` with your private keys. It returns the decrypted element and does not change the document.
4. Replace the container with the decrypted element.

```php
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\Encryption\Decryptor;
use Nexus\Cassini\Xml\XmlNamespace;

$container = (new Element($response))->requireChild(XmlNamespace::Assertion, 'EncryptedAssertion');
$encryptedData = $container->requireChild(XmlNamespace::Encryption, 'EncryptedData');

$assertion = (new Decryptor())->decrypt($encryptedData->node, [PrivateKey::fromFile('sp.key')]);

$response->replaceChild($assertion, $container->node);
```

The procedure is the same for `<saml:EncryptedID>` and `<saml:EncryptedAttribute>`.

During a key rollover, give the new key and the old key. The decryptor tries each RSA key.

## Decrypt when the encrypted key is a sibling

Some senders put `<xenc:EncryptedKey>` adjacent to `<xenc:EncryptedData>` in the container. Give these elements as the third argument:

```php
$encryptedKeys = array_map(
    static fn(Element $key): DOMElement => $key->node,
    $container->children(XmlNamespace::Encryption, 'EncryptedKey'),
);

$assertion = (new Decryptor())->decrypt($encryptedData->node, $keys, $encryptedKeys);
```

## Accept AES-CBC

The default policy accepts only AES-GCM. Some identity providers, such as Microsoft Entra ID, send AES-CBC. To accept all supported content algorithms, give a policy to the constructor:

```php
use Nexus\Cassini\Xml\Encryption\DataEncryptionAlgorithm;
use Nexus\Cassini\Xml\Encryption\EncryptionPolicy;

$decryptor = new Decryptor(new EncryptionPolicy(DataEncryptionAlgorithm::cases()));
```

Caution: AES-CBC has no integrity protection. Accept it only for the identity providers that need it, and verify a signature on the decrypted assertion.

## Errors

| Condition | Exception |
|---|---|
| The element is not `<xenc:EncryptedData>`, or its type is not an element | `EncryptionException` |
| The library does not support the algorithm, or the policy does not permit it | `UnsupportedAlgorithmException` |
| The encrypted key is absent or ambiguous | `EncryptionException` |
| No key can decrypt the content | `EncryptionException` |

Each failure that depends on the private key or on the decrypted content has the same message. Refer to the [security model](../explanation/security-model.md).

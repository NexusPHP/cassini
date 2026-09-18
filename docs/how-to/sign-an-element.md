# Sign an element

You can sign a protocol message or an assertion. The element must be in a document, and it must have an `ID` attribute.

## Sign with the default algorithms

```php
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Credential\PrivateKey;
use Nexus\Cassini\Xml\Signature\Signer;

$signature = (new Signer())->sign($element, PrivateKey::fromFile('sp.key'), Certificate::fromFile('sp.crt'));
```

The default algorithms are RSA with SHA-256, SHA-256 digests, and Exclusive Canonicalization.

If you give a certificate, the signature contains it in `<ds:KeyInfo>`. If you give `null`, the signature has no `<ds:KeyInfo>`.

The signer puts the signature immediately after the `<saml:Issuer>` child, as the SAML schema specifies. If the element has no `<saml:Issuer>` child, the signer puts the signature before the first child.

## Put the signature in a different position

Give the node that must follow the signature as the fourth argument. The node must be a child of the element.

```php
$signature = (new Signer())->sign($element, $key, $certificate, $nodeAfterSignature);
```

## Sign with an elliptic curve key

Give the signature algorithm to the constructor. The algorithm must agree with the type of the key.

```php
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;

$signer = new Signer(SignatureAlgorithm::EcdsaSha256);
```

## Sign an assertion and then the response

1. Sign the assertion first.
2. Sign the response last.

The response signature includes the assertion. If you sign the response first, the assertion signature changes the content and the response signature becomes incorrect.

## Errors

| Condition | Exception |
|---|---|
| The algorithm does not agree with the key type | `SignatureException` |
| The element already has a signature | `SignatureException` |
| The fourth argument is not a child of the element | `SignatureException` |
| The `ID` attribute is absent, not valid, or not unique in the document | `XmlException` |
| The element is not in a document | `XmlException` |

Refer to the [signature reference](../reference/signature.md).

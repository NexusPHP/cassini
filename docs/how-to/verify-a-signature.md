# Verify a signature

Warning: Verify the signature before you read the content of a message. Content that is not verified can come from an attacker.

## Verify an element

1. Load the XML with `DocumentLoader`.
2. Get the certificates or public keys that you trust for the sender. These usually come from the metadata of the sender.
3. Call `verify()` on the element that has the `<ds:Signature>` child.

```php
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;

$response = (new DocumentLoader())->load($xml)->documentElement;

$verified = (new SignatureVerifier())->verify($response, [
    Certificate::fromFile('idp-current.crt'),
    Certificate::fromFile('idp-next.crt'),
]);
```

`verify()` returns a `VerifiedSignature`. The `signer` property is the trusted key that made the signature.

If the signature is not valid, `verify()` throws an exception. It does not return `false`.

## Find which element has the signature

An identity provider can sign the response, the assertion, or the two. Use `isSigned()` to find the signature:

```php
$verifier = new SignatureVerifier();

if ($verifier->isSigned($response)) {
    $verifier->verify($response, $trustedKeys);
}
```

Only the element that you verify, and its content, is trusted. If only the assertion has a signature, do not trust the attributes of the response.

## Accept SHA-1 signatures

The default policy rejects SHA-1. Some old identity providers use only SHA-1. To accept all supported algorithms, give a policy to the constructor:

```php
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignaturePolicy;

$verifier = new SignatureVerifier(new SignaturePolicy(SignatureAlgorithm::cases(), DigestAlgorithm::cases()));
```

Caution: SHA-1 is weak. Use this policy only for the identity providers that need it.

## Errors

| Condition | Exception |
|---|---|
| The element has no signature, or has more than one | `SignatureException` |
| The signature does not refer to the `ID` of the element | `SignatureException` |
| The signature has a transform that the SAML profile does not permit | `UnsupportedAlgorithmException` |
| The policy does not permit the algorithm | `UnsupportedAlgorithmException` |
| The digest does not agree with the content | `SignatureException` |
| No trusted key made the signature | `SignatureException` |
| The `ID` is not unique in the document | `XmlException` |

Refer to the [signature reference](../reference/signature.md) and the [security model](../explanation/security-model.md).

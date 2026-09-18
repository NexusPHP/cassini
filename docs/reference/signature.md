# Signature reference

Namespace: `Nexus\Cassini\Xml\Signature`

The classes implement the XML Signature profile of SAML 2.0 (core section 5.4).

## Signer

| Member | Description |
|---|---|
| `__construct(SignatureAlgorithm $signatureAlgorithm = RsaSha256, ?DigestAlgorithm $digestAlgorithm = null, CanonicalizationMethod $canonicalizationMethod = Exclusive, array $inclusivePrefixes = [])` | If the digest algorithm is `null`, the signer uses the digest of the signature algorithm. |
| `sign(DOMElement $element, PrivateKey $key, ?Certificate $certificate = null, ?DOMNode $insertBefore = null, string $idAttribute = 'ID'): DOMElement` | Adds a `<ds:Signature>` child and returns it. |

`sign()` puts the signature before `$insertBefore`. If `$insertBefore` is `null`, it puts the signature immediately after the `<saml:Issuer>` child. If the element has no `<saml:Issuer>` child, it puts the signature before the first child.

`sign()` throws `SignatureException` or `XmlException`.

## SignatureVerifier

| Member | Description |
|---|---|
| `__construct(SignaturePolicy $policy = new SignaturePolicy())` | |
| `isSigned(DOMElement $element): bool` | `true` if the element has a direct `<ds:Signature>` child. |
| `verify(DOMElement $element, iterable $trustedKeys, string $idAttribute = 'ID'): VerifiedSignature` | `$trustedKeys` contains `Certificate` or `PublicKey` objects. |

`verify()` accepts a signature only if all these conditions are true:

- The element has one direct `<ds:Signature>` child.
- The signature has one `<ds:Reference>`, and its URI is `#` and the identifier of the element.
- The identifier is unique in the document.
- The first transform is the enveloped signature transform.
- A second transform, if there is one, is a canonicalization algorithm.
- The policy permits the signature algorithm and the digest algorithm.
- The digest agrees with the content of the element.
- One of the trusted keys made the signature value.

`verify()` does not use `<ds:KeyInfo>`. It does not change the document.

`verify()` throws `SignatureException`, `UnsupportedAlgorithmException` or `XmlException`.

## VerifiedSignature

| Property | Type |
|---|---|
| `signer` | `Certificate\|PublicKey` |
| `signatureAlgorithm` | `SignatureAlgorithm` |
| `digestAlgorithm` | `DigestAlgorithm` |

## SignaturePolicy

| Member | Description |
|---|---|
| `__construct(array $signatureAlgorithms, array $digestAlgorithms)` | The default lists contain the SHA-256, SHA-384 and SHA-512 algorithms. |
| `assertSignatureAlgorithmAllowed(SignatureAlgorithm $algorithm): void` | Throws `UnsupportedAlgorithmException`. |
| `assertDigestAlgorithmAllowed(DigestAlgorithm $algorithm): void` | Throws `UnsupportedAlgorithmException`. |

## SignatureAlgorithm

| Case | URI | Key type |
|---|---|---|
| `RsaSha1` | `http://www.w3.org/2000/09/xmldsig#rsa-sha1` | RSA |
| `RsaSha256` | `http://www.w3.org/2001/04/xmldsig-more#rsa-sha256` | RSA |
| `RsaSha384` | `http://www.w3.org/2001/04/xmldsig-more#rsa-sha384` | RSA |
| `RsaSha512` | `http://www.w3.org/2001/04/xmldsig-more#rsa-sha512` | RSA |
| `EcdsaSha256` | `http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256` | EC |
| `EcdsaSha384` | `http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha384` | EC |
| `EcdsaSha512` | `http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha512` | EC |

Methods: `keyType(): KeyType`, `digest(): DigestAlgorithm`.

## DigestAlgorithm

| Case | URI |
|---|---|
| `Sha1` | `http://www.w3.org/2000/09/xmldsig#sha1` |
| `Sha256` | `http://www.w3.org/2001/04/xmlenc#sha256` |
| `Sha384` | `http://www.w3.org/2001/04/xmldsig-more#sha384` |
| `Sha512` | `http://www.w3.org/2001/04/xmlenc#sha512` |

Methods: `hashName(): string`, `hash(string $data): string`. `hash()` returns binary data.

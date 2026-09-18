# Credentials reference

Namespace: `Nexus\Cassini\Credential`

All the classes use `ext-openssl`. The methods throw `CredentialException`.

## PrivateKey

| Member | Description |
|---|---|
| `fromPem(string $pem, ?string $passphrase = null): self` | |
| `fromFile(string $path, ?string $passphrase = null): self` | |
| `type` | `KeyType` |
| `publicKey` | `PublicKey` |
| `sign(string $data, SignatureAlgorithm $algorithm): string` | For ECDSA, returns the raw `r` and `s` form that XML Signature uses. |
| `decrypt(string $ciphertext, KeyTransportAlgorithm $algorithm): ?string` | Returns `null` if the key cannot decrypt the data. |

## PublicKey

| Member | Description |
|---|---|
| `fromPem(string $pem): self` | |
| `type` | `KeyType` |
| `componentLength` | The length in bytes of each ECDSA signature component. |
| `verify(string $data, string $signature, SignatureAlgorithm $algorithm): bool` | |
| `encrypt(string $plaintext, KeyTransportAlgorithm $algorithm): string` | Throws if the algorithm does not agree with the key type. |
| `toPem(): string` | |

## Certificate

| Member | Description |
|---|---|
| `fromPem(string $pem): self` | |
| `fromDer(string $der): self` | |
| `fromFile(string $path): self` | The file contains PEM. |
| `publicKey` | `PublicKey` |
| `notBefore`, `notAfter` | `DateTimeImmutable` |
| `toPem(): string` | |
| `toDer(): string` | |
| `toBase64(): string` | Base64 of the DER form, as `<ds:X509Certificate>` contains it. |
| `fingerprint(string $hashAlgorithm = 'sha256'): string` | Lowercase hexadecimal digest of the DER form. |
| `equals(Certificate $other): bool` | Compares the SHA-256 fingerprints. |
| `isValidAt(DateTimeInterface $instant): bool` | `true` from `notBefore` to `notAfter`, with the two limits included. |

The library does not build or examine certificate chains. A certificate is trusted only because you give it to `SignatureVerifier::verify()`.

## KeyType

Cases: `Rsa`, `Ec`.

## EcdsaSignature

Changes an ECDSA signature between the DER form of OpenSSL and the raw form of XML Signature.

| Member | Description |
|---|---|
| `fromRaw(string $raw, int $componentLength): self` | |
| `fromDer(string $der, int $componentLength): self` | Accepts only strict DER. |
| `toRaw(): string` | |
| `toDer(): string` | |

# Security model

A SAML message comes through the browser of the user. Thus an attacker can change each byte of the message before your application receives it. This page gives the attacks that the library prevents and the method for each.

## The sequence: load, verify, decrypt, read

1. `DocumentLoader` parses the XML.
2. `SignatureVerifier` verifies the signature on the DOM.
3. `Decryptor` decrypts the encrypted elements on the DOM.
4. `fromXml()` reads the DOM into models.

The models have no property for a signature. `fromXml()` throws if an encrypted element that holds a part of the message stays in the message. This makes it difficult to read content before steps 2 and 3 are complete.

Content that the schema leaves open is different. `Advice`, `Evidence`, extensions and an `ArtifactResponse` message stay as `Element` objects, and they can contain a signature or an encrypted element. The library does not verify or decrypt them. Do steps 2 and 3 on such an element before you trust it. Refer to [Message models](message-models.md#content-that-the-schema-leaves-open).

The signature applies to the canonical bytes of the DOM. A model that is written again does not always give the same bytes. Thus verification uses the DOM that the loader made.

## XML parser attacks

A document type declaration can define entities. Entities can read local files, send requests to other servers, or use all the memory.

`DocumentLoader` rejects each document that has a document type declaration. It examines the parsed document, not the text, because a text search does not find a declaration in a different encoding such as UTF-16. The loader also refuses network access and sets a limit on the input size.

## Trust in `<ds:KeyInfo>`

A signature can contain the certificate of the signer in `<ds:KeyInfo>`. An attacker can sign a false message with a private key of the attacker and put the related certificate in `<ds:KeyInfo>`. If a library verifies the signature with that certificate, the false message is accepted.

`SignatureVerifier` does not read `<ds:KeyInfo>`. It uses only the keys that you give to `verify()`.

## Signature wrapping

In a signature wrapping attack, the attacker keeps the signed element in the document but moves it. The attacker then adds a false element in the position that the application reads. The signature stays valid, but the application reads the false element.

The library prevents this attack with these rules:

- The signature must be a direct child of the element that you verify.
- The signature must have one reference, and the reference must point to the `ID` of that element.
- The `ID` must be unique in the document.
- The reference can have only the enveloped signature transform and one canonicalization transform.

The result is that a valid signature always applies to the element that you gave to `verify()`. Read only that element.

## Comments in text

An attacker can put an XML comment in a text value, for example `admin@example.com<!---->.evil.com`. Canonicalization without comments removes the comment, thus the signature stays valid. A library that reads only the first text node gets `admin@example.com`.

`Element::text()` joins all the text nodes and ignores comments. It throws if the element has child elements.

## Weak algorithms

`SignaturePolicy` rejects SHA-1 by default. You can permit SHA-1 for an identity provider that needs it.

The library does not support RSA PKCS#1 v1.5 key transport, because it permits the Bleichenbacher attack.

## Padding oracle on AES-CBC

AES-CBC has no integrity protection. Some services show different errors for incorrect padding and for incorrect XML. An attacker can send many changed messages to such a service and decrypt the content from the differences.

The library has two protections:

- `EncryptionPolicy` accepts only AES-GCM by default. AES-GCM rejects changed ciphertext.
- Each failure that depends on the private key or on the decrypted content has the same exception type and the same message. A failure in the structure of the XML has its own message, because it gives no data about the key or the content.

If you permit AES-CBC, show the same error to the sender for each failure. Do not send the exception message to the browser.

## Messages in a query string

The HTTP-Redirect binding does not put an XML signature in the query string. The sender signs the query string, and URL encoding has more than one correct form for the same value. If the receiver encodes the values again, the result can be different from the text that the sender signed.

`HttpRedirectBinding` reads the query string that the server received and keeps each value as it arrived. It reads the `QUERY_STRING` server parameter before the URI, because a PSR-7 URI can encode some characters again. `RedirectSignature` verifies those values in the sequence that the specification gives.

A query string can contain the same parameter two times. If one component verifies the first value and a different component uses the second, an attacker can put a changed message after a signed one. `decode()` refuses a repeated binding parameter.

PHP reads an encoded name, a name with a space before it, and a name with an array suffix as the same parameter. `decode()` refuses a binding parameter with such a name, so that PHP and the binding cannot read different values.

A message that kept its XML signature is a sign of a message that was made for a different binding. An attacker can send a signed HTTP-POST message again through HTTP-Redirect, without a query signature. `decode()` refuses a message that has a `<ds:Signature>` child.

A small compressed message can inflate to a very large document, and the XML parser uses much processor time for some large documents. The default size limit of the binding is 256 KiB, because the message must go into a URL. `decode()` refuses a message that inflates to more than the limit.

The exception messages of `decode()` do not contain the values of `SAMLEncoding` and `SigAlg`. An attacker controls these values, and they can contain line breaks that make false lines in a log.

`encode()` refuses a destination that is not an absolute `http` or `https` URL, or that has a fragment. A user agent does not send a fragment to the server, and a destination can come from the metadata of a peer.

`decode()` does not verify the signature, because the trusted keys depend on the issuer of the message. A message with no `querySignature` has no signed query string.

## What the library does not do

The models give the structure of a message. The library does not examine these items:

- Validity periods (`NotBefore`, `NotOnOrAfter`)
- Audience restrictions
- The `Recipient`, `Destination` and `InResponseTo` values
- Assertions that were used before

Your application must examine these items.

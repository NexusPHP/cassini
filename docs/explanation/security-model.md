# Security model

A SAML message comes through the browser of the user. Thus an attacker can change each byte of the message before your application receives it. This page gives the attacks prevented by the library and the method for each.

## The sequence: load, verify, decrypt, read

1. `DocumentLoader` parses the XML.
2. `SignatureVerifier` verifies the signature on the DOM.
3. `Decryptor` decrypts the encrypted elements on the DOM.
4. `fromXml()` reads the DOM into models.

The models have no property for a signature. `fromXml()` throws if an encrypted element that holds a part of the message stays in the message. This makes it difficult to read content before steps 2 and 3 are complete.

Content left open by the schema is different. `Advice`, `Evidence`, extensions and an `ArtifactResponse` message stay as `Element` objects, and they can contain a signature or an encrypted element. The library does not verify or decrypt them. Do steps 2 and 3 on such an element before you trust it. Refer to [Message models](message-models.md#content-left-open-by-the-schema).

The signature applies to the canonical bytes of the DOM. A model that is written again does not always give the same bytes. Thus verification uses the DOM made by the loader.

## XML parser attacks

A document type declaration can define entities. Entities can read local files, send requests to other servers, or use all the memory.

`DocumentLoader` rejects each document that has a document type declaration. It examines the parsed document, not the text, because a text search does not find a declaration in a different encoding such as UTF-16. The loader also refuses network access and sets a limit on the input size.

## Trust in `<ds:KeyInfo>`

A signature can contain the certificate of the signer in `<ds:KeyInfo>`. An attacker can sign a false message with a private key of the attacker and put the related certificate in `<ds:KeyInfo>`. If a library verifies the signature with that certificate, the false message is accepted.

`SignatureVerifier` does not read `<ds:KeyInfo>`. It uses only the keys given to `verify()`.

## Signature wrapping

In a signature wrapping attack, the attacker keeps the signed element in the document but moves it. The attacker then adds a false element in the position read by the application. The signature stays valid, but the application reads the false element.

The library prevents this attack with these rules:

- The signature must be a direct child of the verified element.
- The signature must have one reference, and the reference must point to the `ID` of that element.
- The `ID` must be unique in the document.
- The reference can have only the enveloped signature transform and one canonicalization transform.

The result is that a valid signature always applies to the element given to `verify()`. Read only that element.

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

The HTTP-Redirect binding does not put an XML signature in the query string. The sender signs the query string, and URL encoding has more than one correct form for the same value. If the receiver encodes the values again, the result can be different from the text signed by the sender.

`HttpRedirectBinding` reads the query string received by the server and keeps each value as it arrived. It reads the `QUERY_STRING` server parameter before the URI, because a PSR-7 URI can encode some characters again. `RedirectSignature` verifies those values in the sequence given by the specification.

A query string can contain the same parameter two times. If one component verifies the first value and a different component uses the second, an attacker can put a changed message after a signed one. `decode()` refuses a repeated binding parameter.

PHP reads an encoded name, a name with a space before it, and a name with an array suffix as the same parameter. `decode()` refuses a binding parameter with such a name, so that PHP and the binding cannot read different values.

A message that kept its XML signature is a sign of a message that was made for a different binding. An attacker can send a signed HTTP-POST message again through HTTP-Redirect, without a query signature. `decode()` refuses a message that has a `<ds:Signature>` child.

A small compressed message can inflate to a very large document, and the XML parser uses much processor time for some large documents. The default size limit of the binding is 256 KiB, because the message must go into a URL. `decode()` refuses a message that inflates to more than the limit.

The exception messages of `decode()` do not contain the values of `SAMLEncoding` and `SigAlg`. An attacker controls these values, and they can contain line breaks that make false lines in a log.

`encode()` refuses a destination that is not an absolute `http` or `https` URL, or that has a fragment. A user agent does not send a fragment to the server, and a destination can come from the metadata of a peer.

`decode()` does not verify the signature, because the trusted keys depend on the issuer of the message. A message with no `querySignature` has no signed query string.

## Messages in a form

The HTTP-POST binding sends a page that submits a form with a script. `HttpPostBinding` gives the page its own content security policy. The policy permits only the script of the page, by its hash.

The script is always the same, and thus its hash is a constant. An application that has its own policy adds `HttpPostBinding::SCRIPT_HASH` to it one time. A nonce does not give this. A user agent applies each policy of a response, and the application cannot know a nonce that changes for each response.

A user agent can block the script and continue to run scripts. It then does not show `<noscript>` content. The page shows its `Continue` button at all times, and the user is not left with an empty page.

The destination and the relay state go into attributes of the page. `encode()` escapes them, and a value cannot add markup to the page.

`encode()` refuses a destination that is not an absolute `http` or `https` URL. It also refuses a backslash, because a user agent reads a backslash as a slash and then sends the form to a host different from the one seen by PHP. These checks examine the form of the URL only. They do not show that the receiver is the correct one. Get the destination from the metadata of the receiver.

An HTML form cannot return a control character, a line break or text that is not UTF-8 without a change. `encode()` refuses such a relay state, because the receiver must get the value given by the sender.

When `decode()` reads the body, it uses the same rules as the HTTP-Redirect binding for a repeated control and for a name read by PHP as a different name. It does not use the form parser of PHP, which stops after a set number of controls. If the framework parsed the body, the controls are as PHP read them, and `decode()` refuses a control that is not one text value.

The XML parser uses much processor time for some large documents. A message of 1 MiB with many short attributes on one element uses approximately 40 seconds, and a message of 256 KiB approximately 2 seconds, before a signature check is possible. The default size limit of the binding is 256 KiB, and a message from an identity provider is usually smaller than 150 KiB. The limit applies to the decoded message. Set a limit for the size of the request body and for the time of the request in your server.

## Artifacts

The HTTP-Artifact binding sends a reference through the user agent, and the message goes over SOAP between the two parties. The user agent does not see the message, and the message does not need a signature for the transport. The security of the binding is in the artifact and in the resolution step (bindings section 3.6.5.2).

The message handle of an artifact is 20 bytes from `random_bytes()`. An attacker cannot guess a handle that is in use. `Artifact::fromIssuer()` makes the handle, and the constructor of `Artifact` is private, so the library gives no way to set the handle from other data.

The artifact is for one use. The issuer removes the message from its storage when it returns the message. The library does not have the storage, and your `take()` operation must be atomic, so that two resolution requests at the same time do not both get the message.

An artifact names its issuer with a hash of the entity ID. The receiver must accept only the known issuers, and must get the endpoint of the resolution service from their metadata. An unknown source ID gives an attacker a resolution endpoint of their choice, and the receiver would send a signed `ArtifactResolve` to it.

The issuer must authenticate the requester before it returns a message that is for one receiver. The XML signature of the `ArtifactResolve` or a TLS client certificate authenticates the requester. The issuer must return the status `Success` and no message when the artifact is not valid, is unknown or is used, so that a requester cannot find which handles are in use.

An artifact is a bearer reference. An attacker who gets an artifact can send it to the receiver from their own user agent before the user does, and the receiver then resolves it and signs the attacker in as the user. TLS on each connection of the user agent keeps the artifact secret (bindings section 3.6.5.2). The receiver records each received artifact before it resolves the artifact, and refuses a recorded artifact. The record also blocks an artifact whose resolution failed. The receiver records the canonical text from `toBase64()`, because `decode()` accepts more than one spelling of the same artifact.

The relay state travels beside the artifact without protection. An attacker who has two valid responses can swap their relay states (bindings section 3.6.5.2). Do not put sensitive state in the relay state, and bind the state to the message returned by the resolution.

`decode()` refuses an artifact that does not have the type `0x0004` and the length of 44 bytes, so that the source ID and the message handle always have the lengths given by the specification. `decode()` reads a query string and a form with the rules of the HTTP-Redirect and HTTP-POST bindings for a repeated parameter and for a name read by PHP as a different name, which includes a name with an encoded NUL character.

## Messages over SOAP

The SOAP binding has no user agent between the parties. The SOAP classes do not authenticate the peer. Two mechanisms authenticate it (bindings section 3.1.2.2): the XML signature of the message, or TLS with a certificate from the metadata of the peer. A server certificate authenticates a responder to a requester, and it never authenticates a requester. A SOAP endpoint of an identity provider is public.

The endpoint of a requester comes from the metadata of the responder. `send()` examines the form of the URL only. A PSR-18 client can follow a redirect and then send the SAML request to a different host. Configure the client so that it does not follow redirects.

A SOAP fault reports a failure of the SOAP layer, not of SAML. A responder that refuses a SAML request for a SAML reason returns a SAML response that has an error status, with the HTTP status `200`. A requester that maps a fault to a SAML result makes the two layers ambiguous.

The SAML SOAP binding defines no header. The library refuses a header marked `mustUnderstand` for this node by the sender, because it cannot obey the header. The library ignores a header for a different actor.

The fault text of a responder is peer content. `send()` puts a maximum of 200 characters of the code and of the text into the exception message. It replaces each control character and line separator with a space, so that a fault cannot add lines to a log. The reason given to `fault()` goes to each client of the endpoint. Do not put an exception message in it.

The size limit of the SOAP classes is 256 KiB for the same reason as the other bindings. It applies to the envelope read by the library. `send()` reads the HTTP response in parts, and it stops at the limit. Set a limit for the size of the request body and for the time of the request in your server. Set a time limit in your HTTP client. Limit the rate of requests for each client of the endpoint, because one envelope of 256 KiB can use approximately 2 seconds of processor time.

## Assertions by reference

The SAML URI binding returns an assertion for an ID. `resolve()` refuses an assertion that does not have the requested ID. `SignatureVerifier` refuses a signature that does not reference the assertion. Together they show that a signed assertion is the one named by the ID. An unsigned assertion has no such proof.

Bindings section 3.7.3 tells the requester to authenticate the responder and to rely on the integrity of the response. TLS with a server certificate from the metadata of the authority does both, and it also keeps the assertion confidential (bindings section 3.7.5.3). Use an `https` endpoint.

Without authentication, a responder returns each assertion to each requester that has its ID. An ID is not a secret: it occurs in messages, in logs and in the `Advice` of other assertions. The responder must authenticate the requester and decide if the requester can get the assertion. A TLS client certificate or HTTP Basic authentication authenticates the requester (conformance section 3.5).

If the responder decides permission for each assertion, the status codes `403` and `404` tell a requester whether an assertion exists. Decide permission before you find the assertion, or answer `404` for both conditions. The second method does not obey the `403` of bindings section 3.7.5.4.

`decode()` reads the query string with the rules of the HTTP-Redirect binding for a repeated parameter and for a name read by PHP as a different name. A gateway in front of the responder can read the first `ID` parameter, and PHP reads the last one. `decode()` refuses both forms, so the two components cannot read different IDs. It also refuses an ID that is not an NCName, so a wildcard or a line break cannot reach the storage or a log.

The size limit of `UriRequester` is 256 KiB for the same reason as the other bindings. It applies to the part of the body read by the library. A PSR-18 client can read the complete body before `resolve()` gets it. Set a time limit and a size limit for responses in your HTTP client.

## What the library does not do

The models give the structure of a message. The library does not examine these items:

- Validity periods (`NotBefore`, `NotOnOrAfter`)
- Audience restrictions
- The `Recipient`, `Destination` and `InResponseTo` values
- Assertions that were used before

Your application must examine these items.

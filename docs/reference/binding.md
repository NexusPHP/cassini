# Binding reference

Namespace: `Nexus\Cassini\Binding`

The bindings use the PSR-7 messages and the PSR-17 factories.

`MessageEncoderInterface` and `MessageDecoderInterface` are for the bindings that send a message through the user agent.

## MessageEncoderInterface

| Method | Returns | Description |
|---|---|---|
| `encode(DOMElement $message, string $destination, ?string $relayState = null)` | `ResponseInterface` | The HTTP response that makes the user agent deliver the message to `$destination`. `$message` is the document element of a finished message. Throws `ExceptionInterface`. |

## MessageDecoderInterface

| Method | Returns | Description |
|---|---|---|
| `decode(ServerRequestInterface $request)` | `InboundMessage` | The message of the request. `decode()` reads only the request and does not use the network. Throws `ExceptionInterface`. |

## HttpRedirectBinding

Bindings section 3.4, with the DEFLATE encoding of section 3.4.4.1. Implements `MessageEncoderInterface` and `MessageDecoderInterface`.

| Constructor parameter | Type | Default |
|---|---|---|
| `responseFactory` | `ResponseFactoryInterface` | |
| `signingKey` | `?PrivateKey` | `null` |
| `signatureAlgorithm` | `SignatureAlgorithm` | `SignatureAlgorithm::RsaSha256` |
| `loader` | `DocumentLoader` | `new DocumentLoader(HttpRedirectBinding::DEFAULT_MAX_BYTES)` |

| Constant | Value |
|---|---|
| `DEFLATE_ENCODING` | `urn:oasis:names:tc:SAML:2.0:bindings:URL-Encoding:DEFLATE` |
| `DEFAULT_MAX_BYTES` | `262144` |

The binding parameters are `SAMLRequest`, `SAMLResponse`, `RelayState`, `SigAlg`, `Signature` and `SAMLEncoding`.

### encode()

`encode()` returns a response with the status `302`. The response has the headers `Cache-Control: no-cache, no-store` and `Pragma: no-cache`.

The `Location` header contains the destination, then the binding parameters. If the destination has a query string, `encode()` adds the binding parameters to it.

`encode()` writes the binding parameters in this sequence:

| Parameter | Condition |
|---|---|
| `SAMLRequest` or `SAMLResponse` | Always. Refer to `MessageParameter`. |
| `RelayState` | `$relayState` is not `null` and is not empty. |
| `SigAlg` | The binding has a `signingKey`. |
| `Signature` | The binding has a `signingKey`. |

`encode()` does not change `$message`. It removes each `<ds:Signature>` child of the message from a copy. A signature deeper in the message, such as the signature of an assertion, stays in the query string.

If the binding has a `signingKey`, `encode()` signs the query string of each message. To sign for one peer and not for a different peer, make one binding for each peer.

`encode()` does not apply the 80-byte limit of section 3.4.3 to the relay state.

`encode()` throws in these conditions:

| Condition | Exception |
|---|---|
| `$message` is not a protocol message. Refer to `MessageParameter`. | `BindingException` |
| `$message` is not the document element | `BindingException` |
| `$destination` is not an absolute `http` or `https` URL, or it has a fragment, a backslash, a space, a control character or text that is not UTF-8 | `BindingException` |
| The query string of `$destination` has a binding parameter | `BindingException` |
| `$message` has a `<ds:Signature>` child and the binding has no `signingKey` | `BindingException` |
| The binding has a `signingKey` and the `Destination` attribute of `$message` is not equal to `$destination` (section 3.4.5.2) | `BindingException` |
| The `signingKey` cannot use the `signatureAlgorithm` | `CredentialException` |

### decode()

`decode()` reads the `QUERY_STRING` server parameter of the request. If that parameter is absent or empty, `decode()` reads the query string of the URI. It does not use the parsed query parameters.

`decode()` throws in these conditions:

| Condition | Exception |
|---|---|
| The method of the request is not `GET` | `BindingException` |
| A binding parameter occurs more than one time | `BindingException` |
| The name of a binding parameter is URL-encoded, starts with a space, or has an array suffix such as `[]` | `BindingException` |
| The query string has no message parameter, or has both | `BindingException` |
| `SAMLEncoding` is not the DEFLATE encoding | `BindingException` |
| The message is not valid base64 | `BindingException` |
| The message is not DEFLATE data, or the inflated message is larger than `maxBytes` of the loader | `BindingException` |
| The inflated message is not safe XML | `XmlException` |
| The inflated element is not a protocol message | `BindingException` |
| A response arrives in `SAMLRequest`, or a request arrives in `SAMLResponse` | `BindingException` |
| The message has a `<ds:Signature>` child | `XmlException` |
| Only one of `Signature` and `SigAlg` is present | `BindingException` |
| `Signature` is empty or is not valid base64 | `BindingException` |
| The library does not support the `SigAlg` value | `UnsupportedAlgorithmException` |

`decode()` does not verify the signature. Refer to `RedirectSignature`.

## HttpPostBinding

Bindings section 3.5. Implements `MessageEncoderInterface` and `MessageDecoderInterface`.

| Constructor parameter | Type | Default |
|---|---|---|
| `responseFactory` | `ResponseFactoryInterface` | |
| `streamFactory` | `StreamFactoryInterface` | |
| `loader` | `DocumentLoader` | `new DocumentLoader(HttpPostBinding::DEFAULT_MAX_BYTES)` |

| Constant | Value |
|---|---|
| `DEFAULT_MAX_BYTES` | `262144` |
| `SCRIPT_HASH` | `sha256-8lDeP0UDwCO6/RhblgeH/ctdBzjVpJxrXizsnIk3cEQ=` |

A `DocumentLoader` that you make has its own limit. `new DocumentLoader()` has a limit of 4 MiB, not the default of the binding.

### encode()

`encode()` returns a response with the status `200`. The body is a page with a form. The page is valid XHTML 1.0, and the response sends it as `text/html`. The `action` of the form is the destination, and the `method` is `post`.

A script in the page submits the form. The page also shows a `Continue` button, for a user agent that does not run the script. The text of the page is English, and you cannot change it.

The response has these headers:

| Header | Value |
|---|---|
| `Content-Type` | `text/html; charset=UTF-8` |
| `Content-Security-Policy` | `default-src 'none'; script-src 'sha256-8lDeP0UDwCO6/RhblgeH/ctdBzjVpJxrXizsnIk3cEQ='` |
| `Cache-Control` | `no-cache, no-store` |
| `Pragma` | `no-cache` |

`SCRIPT_HASH` is the content security policy source of the script. The script is always the same, and the hash does not change between responses.

The form has these hidden controls:

| Control | Condition |
|---|---|
| `SAMLRequest` or `SAMLResponse` | Always. The value is the base64 text of the message. Refer to `MessageParameter`. |
| `RelayState` | `$relayState` is not `null` and is not empty. |

`encode()` does not change `$message`. An XML signature stays in the element. Sign the element before you call `encode()`.

`encode()` does not apply the 80-byte limit of section 3.5.3 to the relay state.

`encode()` throws in these conditions:

| Condition | Exception |
|---|---|
| `$message` is not a protocol message. Refer to `MessageParameter`. | `BindingException` |
| `$message` is not the document element | `BindingException` |
| `$destination` is not an absolute `http` or `https` URL, or it has a fragment, a backslash, a space, a control character or text that is not UTF-8 | `BindingException` |
| `$message` has a `<ds:Signature>` child and its `Destination` attribute is not equal to `$destination` (section 3.5.5.2) | `BindingException` |
| `$relayState` has a control character, a line break or text that is not UTF-8. An HTML form cannot return such a value without a change. | `BindingException` |

A signed assertion in a message that has no signature does not make the `Destination` attribute necessary.

### decode()

`decode()` reads the parsed body of the request. If the parsed body is not an array, or is an empty array, `decode()` reads the body of the request as a form.

`decode()` ignores other controls. It permits white space in the base64 value, because a sender can wrap its lines.

The `maxBytes` value of the loader applies to the decoded message. It does not apply to the body of the request. `decode()` does not decode a control that is longer than two times `maxBytes`. Set a limit for the size of the request body in your server.

`decode()` throws in these conditions:

| Condition | Exception |
|---|---|
| The method of the request is not `POST` | `BindingException` |
| `SAMLRequest`, `SAMLResponse` or `RelayState` is not one text value | `BindingException` |
| `decode()` reads the body, and a control of the binding occurs more than one time, or its name is URL-encoded, starts with a space, or has an array suffix | `BindingException` |
| The form has no message control with a value, or has both | `BindingException` |
| The message control is longer than two times `maxBytes` of the loader | `BindingException` |
| The message is not valid base64 | `BindingException` |
| The message is larger than `maxBytes` of the loader, or is not safe XML | `XmlException` |
| The element is not a protocol message | `BindingException` |
| A response arrives in `SAMLRequest`, or a request arrives in `SAMLResponse` | `BindingException` |

If the framework parsed the body, the controls are as PHP read them. PHP keeps the last value of a repeated control.

`decode()` does not verify the XML signature of the message. Use `SignatureVerifier`.

## InboundMessage

A message that a binding received. The binding does not verify the message.

| Property | Type | Default |
|---|---|---|
| `binding` | `Binding` | |
| `message` | `Element` | |
| `relayState` | `?string` | `null` |
| `querySignature` | `?RedirectSignature` | `null` |

`binding` is the case of `Nexus\Cassini\Protocol\Binding` for the binding that received the message.

`relayState` is `null` if the binding received no relay state, or an empty one. `HttpRedirectBinding` reads the value with the form encoding, and a `+` in the value becomes a space. `HttpPostBinding` does the same when it reads the body. It does not change a value that the framework parsed.

`querySignature` is `null` if the query string has no `Signature` parameter. It is not the XML signature of the message. `HttpPostBinding` does not set it.

## RedirectSignature

The signature of the query string of an HTTP-Redirect message (bindings section 3.4.4.1).

| Property | Type | Description |
|---|---|---|
| `signedQuery` | `string` | The message, relay state and algorithm parameters in the signing sequence, with the values as received. An empty `RelayState` parameter stays in the text. |
| `value` | `string` | The signature octets. |
| `algorithm` | `SignatureAlgorithm` | |

| Method | Returns | Description |
|---|---|---|
| `verify(iterable $trustedKeys, SignaturePolicy $policy = new SignaturePolicy())` | `VerifiedSignature` | Finds the trusted `Certificate` or `PublicKey` that made the signature. |

`verify()` throws `UnsupportedAlgorithmException` if the policy does not permit the signature algorithm or its digest algorithm. It throws `SignatureException` if no trusted key made the signature.

## MessageParameter

The name of the parameter that contains the message (bindings sections 3.4.4.1 and 3.5.4).

| Case | Value | Elements of the protocol namespace |
|---|---|---|
| `Request` | `SAMLRequest` | `AssertionIDRequest`, `SubjectQuery`, `AuthnQuery`, `AttributeQuery`, `AuthzDecisionQuery`, `AuthnRequest`, `ArtifactResolve`, `ManageNameIDRequest`, `LogoutRequest`, `NameIDMappingRequest` |
| `Response` | `SAMLResponse` | `Response`, `ArtifactResponse`, `ManageNameIDResponse`, `LogoutResponse`, `NameIDMappingResponse` |

| Method | Returns | Description |
|---|---|---|
| `fromMessage(DOMElement $message)` | `MessageParameter` | The case for the element. Throws `BindingException` for each other element, which includes a message of a different namespace. |

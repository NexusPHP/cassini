# Binding reference

Namespace: `Nexus\Cassini\Binding`

The bindings use the PSR-7 messages and the PSR-17 factories. `SoapRequester` and `UriRequester` also use a PSR-18 client.

A binding that sends a message through the user agent is one class with the name `*Binding`, and it implements `MessageEncoderInterface` and `MessageDecoderInterface`. `HttpArtifactBinding` sends an artifact in place of the message, and it has `encode()`, `encodeForm()` and `decode()` without the interfaces. A binding without a user agent has one class for each role of the specification: `SoapRequester` and `SoapResponder`, and `UriRequester` and `UriResponder`.

## MessageEncoderInterface

| Method | Returns | Description |
|---|---|---|
| `encode(DOMElement $message, string $destination, string $relayState = '')` | `ResponseInterface` | The HTTP response that makes the user agent deliver the message to `$destination`. `$message` is the document element of a finished message. Throws `ExceptionInterface`. |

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
| `RelayState` | `$relayState` is not empty. |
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

Your own `DocumentLoader` has its own limit. `new DocumentLoader()` has a limit of 4 MiB, not the default of the binding.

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
| `RelayState` | `$relayState` is not empty. |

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

## HttpArtifactBinding

Bindings section 3.6. The binding carries an `Artifact`, not a message, and it does not implement the interfaces.

| Constructor parameter | Type | Default |
|---|---|---|
| `responseFactory` | `ResponseFactoryInterface` | |
| `streamFactory` | `StreamFactoryInterface` | |

| Constant | Value |
|---|---|
| `ARTIFACT` | `SAMLart` |
| `SCRIPT_HASH` | `sha256-8lDeP0UDwCO6/RhblgeH/ctdBzjVpJxrXizsnIk3cEQ=` |

The binding parameters are `SAMLart` and `RelayState`.

| Method | Returns | Description |
|---|---|---|
| `encode(Artifact $artifact, string $destination, string $relayState = '')` | `ResponseInterface` | A `302` response with the artifact in the query string of the `Location` header (section 3.6.3.2). |
| `encodeForm(Artifact $artifact, string $destination, string $relayState = '')` | `ResponseInterface` | A `200` response with a form that submits the artifact (section 3.6.3.3). |
| `decode(ServerRequestInterface $request)` | `InboundArtifact` | The artifact of a `GET` or a `POST` request. `decode()` reads only the request and does not resolve the artifact. |

### encode()

`encode()` writes the `Location` header as `HttpRedirectBinding` does, with `SAMLart` in place of the message parameter. The response has the headers `Cache-Control: no-cache, no-store` and `Pragma: no-cache`. `encode()` leaves `RelayState` out if `$relayState` is empty.

`encode()` throws `BindingException` if `$destination` is not an absolute `http` or `https` URL, or if it has a fragment, a backslash, a space, a control character, text that is not UTF-8, or a binding parameter.

`encode()` and `encodeForm()` do not apply the 80-byte limit of section 3.6.3.1 to the relay state.

### encodeForm()

`encodeForm()` returns the page and the headers of `HttpPostBinding::encode()`, with the hidden control `SAMLart` in place of the message control. `SCRIPT_HASH` is the same value as `HttpPostBinding::SCRIPT_HASH`.

`encodeForm()` throws `BindingException` in the conditions of `encode()`, with the exception of a binding parameter in the destination, and if `$relayState` has a control character, a line break or text that is not UTF-8.

### decode()

For a `GET` request, `decode()` reads the query string as `HttpRedirectBinding::decode()` does. It decodes `SAMLart` with the URL encoding, so a `+` not encoded by the sender stays a `+`, and it decodes `RelayState` with the form encoding, so a `+` becomes a space. For a `POST` request, it reads the form as `HttpPostBinding::decode()` does. `decode()` ignores other parameters.

`decode()` throws in these conditions:

| Condition | Exception |
|---|---|
| The method of the request is not `GET` or `POST` | `BindingException` |
| `decode()` reads a query string or the body, and a binding parameter occurs more than one time, or its name is URL-encoded, starts with a space, has an array suffix, or has a NUL character | `BindingException` |
| `SAMLart` or `RelayState` is not one text value in the parsed body | `BindingException` |
| The request has no `SAMLart` value | `BindingException` |
| The artifact is not the base64 text of 44 bytes, or its type code is not `0x0004`. Refer to `Artifact::fromBase64()`. | `BindingException` |

If the framework parsed the body, the controls are as PHP read them. PHP keeps the last value of a repeated control.

## Artifact

An artifact of type `0x0004` (bindings section 3.6.4), the type that SAML 2.0 defines.

| Property | Type | Description |
|---|---|---|
| `endpointIndex` | `int<0, 65535>` | The `index` of the `ArtifactResolutionService` of the issuer. |
| `sourceId` | `string` | 20 bytes, the SHA-1 hash of the entity ID of the issuer. |
| `messageHandle` | `string` | 20 bytes, the reference to the message. |

| Method | Returns | Description |
|---|---|---|
| `fromIssuer(string $entityId, int $endpointIndex)` | `Artifact` | An artifact with the `sourceId` of `$entityId` and a random `messageHandle` from `random_bytes()`. |
| `fromBase64(string $artifact)` | `Artifact` | The artifact of the base64 text, such as the text of `<samlp:Artifact>`. |
| `isIssuedBy(string $entityId)` | `bool` | `true` if `sourceId` is the hash of `$entityId`. |
| `toBase64()` | `string` | The base64 text of the artifact. |

The constructor is private. `fromIssuer()` and `fromBase64()` are the only ways to make an artifact, and the lengths of `sourceId` and `messageHandle` are always 20 bytes.

`fromBase64()` ignores white space in the text. It throws `BindingException` if the text is not valid base64, does not start with the type code `0x0004`, or does not decode to 44 bytes. It accepts more than one spelling of the same artifact, such as text without padding, and `toBase64()` returns the canonical text.

`fromIssuer()` does not check `$endpointIndex`. Give it the `index` of an `IndexedEndpoint`, which `fromXml()` limits to 65535.

## InboundArtifact

An artifact that `HttpArtifactBinding` received. The binding does not resolve the artifact.

| Property | Type | Default |
|---|---|---|
| `artifact` | `Artifact` | |
| `relayState` | `?string` | `null` |

`relayState` is `null` if the request had no relay state, or an empty one. The binding reads the value with the form encoding, and a `+` in a query string becomes a space.

## SoapRequester

The SAML requester of the SOAP binding (bindings section 3.2). It sends a request over PSR-18 and returns the response.

| Constructor parameter | Type | Default |
|---|---|---|
| `client` | `ClientInterface` | |
| `requestFactory` | `RequestFactoryInterface` | |
| `streamFactory` | `StreamFactoryInterface` | |
| `loader` | `DocumentLoader` | `new DocumentLoader(SoapRequester::DEFAULT_MAX_BYTES)` |

| Constant | Value |
|---|---|
| `DEFAULT_MAX_BYTES` | `262144` |

| Method | Returns | Description |
|---|---|---|
| `send(DOMElement $request, string $endpoint, Element ...$headers)` | `InboundMessage` | Sends `$request` in a SOAP envelope to `$endpoint` and returns the response of the responder. `$headers` are the children of `<SOAP-ENV:Header>`. |

`send()` sends a `POST` request with the headers `Content-Type: text/xml; charset=UTF-8`, `SOAPAction: "http://www.oasis-open.org/committees/security"`, `Cache-Control: no-cache, no-store` and `Pragma: no-cache`. The body is the SOAP envelope, with the request as the only element of `<SOAP-ENV:Body>`.

`send()` reads the HTTP response in parts, and it stops one byte after `maxBytes` of the loader. It does not check the `Content-Type` of the HTTP response.

`send()` does not verify the signature of the response. The `binding` of the result is `Binding::Soap`, and `relayState` and `querySignature` are `null`.

`send()` throws in these conditions:

| Condition | Exception |
|---|---|
| `$request` is not a SAML request, or is not the document element | `BindingException` |
| `$endpoint` is not an absolute `http` or `https` URL, or it has a fragment, a backslash, a space, a control character or text that is not UTF-8 | `BindingException` |
| The HTTP client cannot send the request | `ClientExceptionInterface` of PSR-18 |
| The status of the HTTP response is not `200` or `500` | `BindingException` |
| The status is `500`, and the body is not a SOAP envelope with a fault | `BindingException`, with the `XmlException` as its previous exception if the body is not a SOAP envelope |
| The status is `200`, and the body is larger than `maxBytes` of the loader, is not safe XML, or is not a SOAP 1.1 envelope with one element in its body | `XmlException` |
| The body is a SOAP envelope with a `<SOAP-ENV:Fault>`, with the status `200` or `500` | `BindingException`, with the `summary()` of the `SoapFault` in the message |
| A header of the HTTP response must be understood by this node. Refer to `SoapEnvelope::mandatoryHeaders()`. | `BindingException` |
| The body of the envelope is not a SAML response | `BindingException` |

## SoapResponder

The SAML responder of the SOAP binding (bindings section 3.2).

| Constructor parameter | Type | Default |
|---|---|---|
| `responseFactory` | `ResponseFactoryInterface` | |
| `streamFactory` | `StreamFactoryInterface` | |
| `loader` | `DocumentLoader` | `new DocumentLoader(SoapResponder::DEFAULT_MAX_BYTES)` |

| Constant | Value |
|---|---|
| `DEFAULT_MAX_BYTES` | `262144` |

| Method | Returns | Description |
|---|---|---|
| `decode(ServerRequestInterface $request)` | `InboundMessage` | The SAML request in the SOAP envelope of the HTTP request. `decode()` does not verify it. |
| `respond(DOMElement $response, Element ...$headers)` | `ResponseInterface` | A `200` response with `$response` in a SOAP envelope. |
| `fault(SoapFaultCode $code, string $reason)` | `ResponseInterface` | A `500` response with a `<SOAP-ENV:Fault>`. `$reason` is the `faultstring`. |

`respond()` and `fault()` return a response with the headers `Content-Type: text/xml; charset=UTF-8`, `Cache-Control: no-cache, no-store, must-revalidate, private` and `Pragma: no-cache`, and with no `ETag` or `Last-Modified` header.

`decode()` reads the request without the `SOAPAction` header and with each `Content-Type`. It ignores a header block for a different actor.

`decode()` throws in these conditions:

| Condition | Exception |
|---|---|
| The method of the request is not `POST` | `BindingException` |
| The body is larger than `maxBytes` of the loader, is not safe XML, or is not a SOAP 1.1 envelope with one element in its body | `XmlException` |
| A header must be understood by this node. Refer to `SoapEnvelope::mandatoryHeaders()`. | `BindingException` |
| The body of the envelope is a `<SOAP-ENV:Fault>` or is not a SAML request | `BindingException` |

`respond()` throws `BindingException` if `$response` is not a SAML response, or is not the document element.

`fault()` writes a `<detail/>` element for `Client` and `Server` (SOAP 1.1 section 4.4). It throws `BindingException` if `$reason` has a control character other than tab, line feed and carriage return, or has text that is not UTF-8.

A SAML failure is not a fault. Answer it with `respond()` and a SAML response that has an error `<samlp:Status>` (bindings section 3.2.3.3). To refuse a requester, return a `403` response from your response factory.

If `decode()` throws, answer with `fault()`. Use `SoapFaultCode::Client`. The library does not tell a SOAP 1.2 envelope or a mandatory header apart from the other failures, and it cannot choose `VersionMismatch` or `MustUnderstand` for you.

## SoapEnvelope

A SOAP 1.1 envelope with one element in its body.

| Property | Type | Default |
|---|---|---|
| `body` | `Element` | |
| `headers` | `list<Element>` | `[]` |

| Constant | Value |
|---|---|
| `NEXT_ACTOR` | `http://schemas.xmlsoap.org/soap/actor/next` |

| Method | Returns | Description |
|---|---|---|
| `fromXml(Element $element)` | `SoapEnvelope` | Reads an envelope. |
| `mandatoryHeaders()` | `list<Element>` | The headers for this node that have `SOAP-ENV:mustUnderstand` set to `1` or `true`. A header is for this node if it has no `SOAP-ENV:actor`, or if its actor is `NEXT_ACTOR`. White space around a value is ignored. |
| `toXml(DOMNode $parent)` | `DOMElement` | Appends the envelope to the parent. It writes `<SOAP-ENV:Header>` only if there are headers. |

`fromXml()` throws `XmlException` in these conditions (SOAP 1.1 section 4.1.1):

- The element is not `<SOAP-ENV:Envelope>`.
- The envelope has no `<SOAP-ENV:Body>`, or has more than one `<SOAP-ENV:Header>` or `<SOAP-ENV:Body>`.
- The first element of the envelope is not the header, or the body does not directly follow the header.
- The body does not hold exactly one element, or has text beside that element.

`fromXml()` ignores the attributes of the envelope, of the header and of the body, and the elements after the body.

## SoapFault

A SOAP 1.1 fault (section 4.4).

| Property | Type | Default |
|---|---|---|
| `code` | `SoapFaultCode\|string` | |
| `reason` | `string` | |
| `actor` | `?string` | `null` |
| `detail` | `?Element` | `null` |

`code` is a `SoapFaultCode` case for a fault of this library, and the `faultcode` text of the other node for a fault that `fromXml()` read. `detail` is the first element in `<detail>`.

| Method | Returns | Description |
|---|---|---|
| `fromXml(Element $element)` | `SoapFault` | Reads the `faultcode`, `faultstring`, `faultactor` and `detail` children that have no namespace. An absent `faultcode` or `faultstring` reads as an empty string. Throws `XmlException` if the element is not `<SOAP-ENV:Fault>`. |
| `summary()` | `string` | The code and the reason on one line. Each is cut to 200 characters, and each control character and line separator becomes a space. |
| `toXml(DOMNode $parent)` | `DOMElement` | Appends the fault to the parent. A `SoapFaultCode` becomes its qualified name. `Client` and `Server` get a `<detail>` element. |

## SoapFaultCode

The fault codes of SOAP 1.1 section 4.4.1. The `faultcode` text is the value with the `SOAP-ENV` prefix.

| Case | Value |
|---|---|
| `VersionMismatch` | `VersionMismatch` |
| `MustUnderstand` | `MustUnderstand` |
| `Client` | `Client` |
| `Server` | `Server` |

## UriRequester

The SAML requester of the URI binding over HTTP (bindings section 3.7). It gets one assertion by its ID over PSR-18.

| Constructor parameter | Type | Default |
|---|---|---|
| `client` | `ClientInterface` | |
| `requestFactory` | `RequestFactoryInterface` | |
| `loader` | `DocumentLoader` | `new DocumentLoader(UriRequester::DEFAULT_MAX_BYTES)` |

| Constant | Value |
|---|---|
| `DEFAULT_MAX_BYTES` | `262144` |

| Method | Returns | Description |
|---|---|---|
| `resolve(string $assertionId, string $endpoint)` | `?Element` | The `<saml:Assertion>` with the ID `$assertionId` from `$endpoint`, or `null` if the responder answers `404`. `resolve()` does not verify the assertion. |

`resolve()` sends a `GET` request to `$endpoint` with `?ID=` and `$assertionId` (section 3.7.5.1). An NCName needs no URL encoding. The request has the headers `Cache-Control: no-cache, no-store` and `Pragma: no-cache`, and no body.

`resolve()` takes the endpoint of an `AssertionIDRequestService`. It does not take a complete URI reference, such as the text of an `<saml:AssertionURIRef>`.

`resolve()` reads the HTTP response in parts, and it stops one byte after `maxBytes` of the loader, as `SoapRequester` does. It does not check the `Content-Type` of the HTTP response.

A `404` response means that the responder does not know the assertion (section 3.7.5.4). `resolve()` returns `null` for it, and does not read the body.

`resolve()` throws in these conditions:

| Condition | Exception |
|---|---|
| `$assertionId` is not an NCName, which includes an empty value and a wildcard | `BindingException` |
| `$endpoint` is not an absolute `http` or `https` URL, or it has a fragment, a backslash, a space, a control character or text that is not UTF-8 | `BindingException` |
| `$endpoint` has a query string, which includes a `?` with no parameters (section 3.7.5.1) | `BindingException` |
| The HTTP client cannot send the request | `ClientExceptionInterface` of PSR-18 |
| The status of the HTTP response is not `200` or `404`. The message contains the status. | `BindingException` |
| The body is larger than `maxBytes` of the loader, or is not safe XML | `XmlException` |
| The document element of the body is not a `<saml:Assertion>` | `BindingException` |
| The assertion has no `ID` attribute, or another element of the body has the same ID | `XmlException` |
| The `ID` attribute of the assertion is not equal to `$assertionId` (section 3.7.3) | `BindingException` |

The exception messages do not contain the name of the document element or the ID of the returned assertion.

## UriResponder

The SAML responder of the URI binding over HTTP (bindings section 3.7).

| Constructor parameter | Type | Default |
|---|---|---|
| `responseFactory` | `ResponseFactoryInterface` | |
| `streamFactory` | `StreamFactoryInterface` | |

| Method | Returns | Description |
|---|---|---|
| `decode(ServerRequestInterface $request)` | `string` | The value of the `ID` parameter in the query string of the request URI. |
| `respond(DOMElement $assertion, string $assertionId)` | `ResponseInterface` | A `200` response with `$assertion` as the body. `$assertionId` is the value from `decode()`. |

`decode()` reads the query string of the request URI and ignores other parameters. It does not use the query parser of PHP.

`decode()` throws `BindingException` in these conditions:

| Condition |
|---|
| The method of the request is not `GET` |
| The query string has no `ID` parameter |
| The `ID` parameter occurs more than one time, or the query string has a name that PHP reads as `ID`: a URL-encoded name, a name with a space before it, a name with an array suffix, or a name with a NUL character (section 3.7.5.1) |
| The value is not an NCName, which includes an empty value, a wildcard and a value with a `+` |

`respond()` returns a response with the headers `Content-Type: application/samlassertion+xml` (section 3.7.4), `Cache-Control: no-cache, no-store` and `Pragma: no-cache` (section 3.7.5.2). The body is the assertion without an XML declaration.

`respond()` throws in these conditions:

| Condition | Exception |
|---|---|
| `$assertion` is not a `<saml:Assertion>`, or is not the document element | `BindingException` |
| `$assertion` has no `ID` attribute, or another element of its document has the same ID | `XmlException` |
| The `ID` attribute of `$assertion` is not equal to `$assertionId` (section 3.7.2.1) | `BindingException` |

To refuse a requester, return a `403` response from your response factory. For an unknown assertion, return a `404` response (section 3.7.5.4).

## InboundMessage

A message received by a binding. The binding does not verify the message.

| Property | Type | Default |
|---|---|---|
| `binding` | `Binding` | |
| `message` | `Element` | |
| `relayState` | `?string` | `null` |
| `querySignature` | `?RedirectSignature` | `null` |

`binding` is the case of `Nexus\Cassini\Protocol\Binding` for the binding that received the message.

`relayState` is `null` if the binding received no relay state, or an empty one. `HttpRedirectBinding` reads the value with the form encoding, and a `+` in the value becomes a space. `HttpPostBinding` does the same when it reads the body. It does not change a value parsed by the framework.

`querySignature` is `null` if the query string has no `Signature` parameter. It is not the XML signature of the message. `HttpPostBinding`, `SoapRequester` and `SoapResponder` do not set it.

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

# Get an assertion with the SAML URI binding

The SAML URI binding gets one assertion by its ID. The requester sends an HTTP `GET` request with the ID in the `ID` parameter, and the responder returns the assertion. No user agent is between the two parties.

The binding uses PSR-7 messages, PSR-17 factories and a PSR-18 client. The examples use `nyholm/psr7`. You can use other implementations.

## Get an assertion

1. Get the endpoint of the `AssertionIDRequestService` of the authority, with the URI binding, from its metadata.
2. Call `resolve()` with the ID of the assertion and the endpoint.
3. If `resolve()` returns `null`, the authority does not know the assertion.
4. Get the trusted certificates of the authority.
5. Verify the signature of the assertion.
6. Read the assertion with its model.

```php
use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Binding\UriRequester;
use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Protocol\Binding;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use Nyholm\Psr7\Factory\Psr17Factory;

$endpoint = null;

foreach ($idpMetadata->idpSsoDescriptors[0]->assertionIdRequestServices as $service) {
    if ($service->binding === Binding::Uri) {
        $endpoint = $service->location;
    }
}

if (null === $endpoint) {
    throw new RuntimeException('The authority has no URI endpoint for assertions.');
}

$requester = new UriRequester($client, new Psr17Factory());
$element = $requester->resolve($assertionId, $endpoint);

if (null === $element) {
    throw new RuntimeException('The authority does not know the assertion.');
}

(new SignatureVerifier())->verify($element->node, [Certificate::fromFile('idp.crt')]);

$assertion = Assertion::fromXml($element);
```

`$client` is your PSR-18 client, and `$idpMetadata` is the `EntityDescriptor` of the authority. Refer to [Read metadata](read-metadata.md).

`resolve()` returns the assertion only if the responder answers with the status `200`, and only if the assertion has the requested ID. It returns `null` for the status `404`, and it throws `BindingException` for each other status. The message contains the status.

Warning: Get the endpoint from the metadata of the authority. `resolve()` examines the form of the URL, not the authority.

Caution: Use an `https` endpoint, and configure the client so that it checks the TLS server certificate of the authority. TLS protects an unsigned assertion and keeps the assertion confidential (bindings sections 3.7.3 and 3.7.5.3).

Caution: Configure the client so that it does not follow redirects. A client that follows a redirect sends the ID to the host of the redirect. For the Symfony client, use `new Psr18Client(HttpClient::create(['max_redirects' => 0]))`.

Caution: Set a time limit and a size limit for responses in your client. Some clients read the complete body before `resolve()` gets it.

Note: If the authority requires HTTP Basic authentication or a TLS client certificate, configure it in your client. Send the `Authorization` header with the first request (conformance section 3.5).

## Return an assertion

1. Get the PSR-7 server request from your framework.
2. Call `decode()` with the server request. It returns the ID.
3. Authenticate the requester.
4. Decide if the requester can get the assertion.
5. Find the assertion with this ID.
6. Call `respond()` with the element of the assertion and the ID.

```php
use Nexus\Cassini\Binding\UriResponder;
use Nexus\Cassini\Exception\BindingException;

$factory = new Psr17Factory();
$responder = new UriResponder($factory, $factory);

try {
    $assertionId = $responder->decode($serverRequest);
} catch (BindingException) {
    return $factory->createResponse(400);
}

if (! $requesterIsPermitted) {
    return $factory->createResponse(403);
}

$element = $assertions->find($assertionId);

if (null === $element) {
    return $factory->createResponse(404);
}

$http = $responder->respond($element, $assertionId);
```

`$assertions` is your storage of the issued assertions. `find()` returns the signed `<saml:Assertion>` as the document element of a `DOMDocument`, or `null`. The same ID must always give the same assertion, or no assertion (bindings section 3.7.2.1). `respond()` refuses an assertion with a different ID.

The response has the status `200`, the `Content-Type` `application/samlassertion+xml`, and the headers `Cache-Control: no-cache, no-store` and `Pragma: no-cache`.

`decode()` refuses an ID that is not an NCName, such as a wildcard (bindings section 3.7.5.1). Compare the ID with the IDs in your storage, and do not interpret it as a pattern.

## Errors

Each exception of the library implements `ExceptionInterface`. The PSR-18 client throws its own `ClientExceptionInterface`.

| Condition | Exception |
|---|---|
| The ID is not an NCName | `BindingException` |
| The endpoint is not an absolute `http` or `https` URL, has a fragment or a backslash, or has a query string | `BindingException` |
| The client cannot connect, or the responder does not answer in time | `ClientExceptionInterface` |
| The status of the HTTP response is not `200` or `404` | `BindingException` |
| The body is larger than the limit, or is not safe XML | `XmlException` |
| The body is not a `<saml:Assertion>`, or the assertion does not have the requested ID | `BindingException` |
| The assertion has no ID, or another element has the same ID | `XmlException` |
| The request to the responder is not a `GET` request, or does not have exactly one `ID` parameter with an NCName value | `BindingException` |
| The element given to `respond()` is not a `<saml:Assertion>`, is not the document element, or does not have the given ID | `BindingException` |

Refer to the [binding reference](../reference/binding.md) and the [security model](../explanation/security-model.md).

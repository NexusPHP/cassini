# Build a message

Each model has a `toXml()` method. The method appends the element of the model to the parent that you give, and returns the element. The parent is an empty `DOMDocument`, or a `DOMElement` such as a SOAP body.

## Build an authentication request

```php
use Nexus\Cassini\Assertion\AuthnContextClass;
use Nexus\Cassini\Assertion\NameId;
use Nexus\Cassini\Assertion\NameIdFormat;
use Nexus\Cassini\Protocol\AuthnContextComparison;
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Protocol\NameIdPolicy;
use Nexus\Cassini\Protocol\RequestedAuthnContext;

$request = new AuthnRequest(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    issuer: new NameId('https://sp.example.com'),
    destination: 'https://idp.example.com/sso',
    forceAuthn: true,
    assertionConsumerServiceUrl: 'https://sp.example.com/acs',
    nameIdPolicy: new NameIdPolicy(NameIdFormat::Persistent, allowCreate: true),
    requestedAuthnContext: new RequestedAuthnContext(
        [AuthnContextClass::PasswordProtectedTransport],
        comparison: AuthnContextComparison::Minimum,
    ),
);

$document = new DOMDocument();
$root = $request->toXml($document);

$xml = $document->saveXML();
```

The `id` value must start with a letter or an underscore, because it is an XML identifier.

## Build a response with an assertion

```php
use Nexus\Cassini\Assertion\Assertion;
use Nexus\Cassini\Assertion\Attribute;
use Nexus\Cassini\Assertion\AttributeStatement;
use Nexus\Cassini\Assertion\AudienceRestriction;
use Nexus\Cassini\Assertion\AuthnContext;
use Nexus\Cassini\Assertion\AuthnStatement;
use Nexus\Cassini\Assertion\Conditions;
use Nexus\Cassini\Assertion\ConfirmationMethod;
use Nexus\Cassini\Assertion\Subject;
use Nexus\Cassini\Assertion\SubjectConfirmation;
use Nexus\Cassini\Assertion\SubjectConfirmationData;
use Nexus\Cassini\Protocol\Response;
use Nexus\Cassini\Protocol\Status;

$now = new DateTimeImmutable();
$expiry = $now->modify('+5 minutes');
$issuer = new NameId('https://idp.example.com');

$assertion = new Assertion(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: $now,
    issuer: $issuer,
    subject: new Subject(
        new NameId('f81d4fae7dec', NameIdFormat::Persistent),
        confirmations: [new SubjectConfirmation(
            ConfirmationMethod::Bearer,
            new SubjectConfirmationData(notOnOrAfter: $expiry, recipient: 'https://sp.example.com/acs', inResponseTo: $requestId),
        )],
    ),
    conditions: new Conditions($now, $expiry, [new AudienceRestriction(['https://sp.example.com'])]),
    authnStatements: [new AuthnStatement($now, new AuthnContext(AuthnContextClass::PasswordProtectedTransport), sessionIndex: $sessionIndex)],
    attributeStatements: [new AttributeStatement([new Attribute('mail', ['scott@example.org'])])],
);

$response = new Response(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: $now,
    status: new Status(),
    inResponseTo: $requestId,
    issuer: $issuer,
    destination: 'https://sp.example.com/acs',
    assertions: [$assertion],
);
```

`new Status()` is a success status.

## Build an error response

```php
use Nexus\Cassini\Protocol\StatusCode;

$status = new Status(StatusCode::Responder, [StatusCode::AuthnFailed], 'The password is not correct.');
```

The second argument is the list of the codes below the top-level code. The first item is the second-level code.

## Build a logout request and a logout response

```php
use Nexus\Cassini\Protocol\LogoutRequest;
use Nexus\Cassini\Protocol\LogoutResponse;

$logoutRequest = new LogoutRequest(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    nameId: $nameId,
    issuer: new NameId('https://sp.example.com'),
    destination: 'https://idp.example.com/slo',
    sessionIndexes: [$sessionIndex],
);

$logoutResponse = new LogoutResponse(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    status: new Status(),
    inResponseTo: $logoutRequest->id,
    issuer: new NameId('https://idp.example.com'),
);
```

## Use an identifier that SAML does not define

Properties that hold a URI accept an enum case or a string:

```php
new NameId('scott', 'urn:example:nameid-format:employee-number');
new AuthnContext('https://refeds.org/profile/mfa');
```

## Add the content of an extension

A message has an `extensions` property for the children of `<samlp:Extensions>`. Each item is an `Element`. Load the XML of the extension and give its root element:

```php
use Nexus\Cassini\Protocol\AuthnRequest;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;

$hint = (new DocumentLoader())->load('<ext:Hint xmlns:ext="urn:example:ext">fast</ext:Hint>')->documentElement;

$request = new AuthnRequest(
    id: '_'.bin2hex(random_bytes(16)),
    issueInstant: new DateTimeImmutable(),
    extensions: [new Element($hint)],
);
```

`toXml()` copies the element into the message. The same method applies to `Status::$details`, to `SubjectConfirmationData::$content` and to the `extensions` of the metadata models.

## Sign or encrypt the message

`toXml()` makes only the SAML structure. To add a signature, refer to [Sign an element](sign-an-element.md). To encrypt an assertion, refer to [Encrypt an element](encrypt-an-element.md).

Refer to the [assertion reference](../reference/assertion.md) and the [protocol reference](../reference/protocol.md).

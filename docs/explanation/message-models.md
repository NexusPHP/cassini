# Message models

## Immutable objects

Each model is `final readonly`. A model cannot change after you make it. To get a different message, make a new object.

An immutable message is safe to give to other code. No code can change the typed properties of an assertion after your application examined it.

A property of the type `Element` or `list<Element>` is different. The `node` property of an `Element` is a `DOMElement` that code can change. The holder-of-key content of `SubjectConfirmationData` and a structured attribute value are examples. Refer to [Content that the schema leaves open](#content-that-the-schema-leaves-open).

## Enum or string

SAML identifies many things with URIs: name identifier formats, authentication context classes, status codes. The specification defines some values, but it permits other values too. Federations and products define their own.

An enum type alone rejects valid messages. A string type alone makes your code compare long URIs, and static analysis cannot find an error in a URI.

Thus the type is an enum or a string, for example `NameIdFormat|string|null`. `fromXml()` gives the enum case if SAML defines the URI. If not, it gives the string. You can compare with `===` in the two cases.

Three values of the messages are closed sets: the top-level status code (core section 3.2.2.2), the `Comparison` attribute and the `Decision` attribute. In metadata, `use` and `contactType` are closed sets. `fromXml()` throws for a value that is not in the set.

## No signatures and no encrypted elements

A model has no property for a `<ds:Signature>`. Signatures and encryption apply to the XML, not to the objects. Refer to the [security model](security-model.md).

`fromXml()` throws for an encrypted element that holds a part of the message: `<saml:EncryptedAssertion>` in a response, `<saml:EncryptedID>`, `<saml:EncryptedAttribute>` and `<samlp:NewEncryptedID>`. Decrypt the element first.

Two positions are different. `Advice` and `Evidence` keep each `<saml:EncryptedAssertion>` as an `Element`, because these assertions only support the primary assertion. Content that the schema leaves open can also contain a signature or an encrypted element. The library does not examine or verify them.

`toXml()` makes only the SAML structure. Add the signature to the DOM after `toXml()`.

## Dates

SAML requires UTC for all time values (core section 1.3.3). `fromXml()` accepts only values that end with `Z`. It rejects dates that do not exist, such as February 30.

`toXml()` changes each date to UTC. It writes the fraction of a second, to the microsecond, only if the fraction is not zero. Thus a date that you read and write again does not change.

## Strict structure

The library does not validate a message against the XML schema. `fromXml()` does these checks as an alternative:

- A child that the schema permits only one time must not occur more than one time. A reader that uses the first of two `<saml:Conditions>` elements lets an attacker add a second element that your application does not see.
- A condition that the library does not understand makes `fromXml()` throw. Core section 2.5.1.1 makes such an assertion not valid.
- Where the schema permits one of two elements, the two must not occur together. An example is a `<saml:NameID>` with a `<saml:BaseID>`. A reader that uses one of them lets your application identify a different principal from the one that a different reader sees.
- An encrypted element that holds a part of the message makes `fromXml()` throw. Decrypt it first, thus your application cannot accept content that the library did not examine.
- A list that the schema does not permit to be empty must have an item. Examples are the attributes of an attribute statement and the content of a subject.
- A string or a URI must have a character that is not white space (core section 1.3.1). `<samlp:StatusMessage>` is an exception, because it only gives information.

## Content that the schema leaves open

The SAML schemas have positions where an extension can add its own content. Examples are `<samlp:Extensions>`, `<samlp:StatusDetail>`, the `<ds:KeyInfo>` of a holder-of-key confirmation, and a `<saml:BaseID>` whose type an extension defines with `xsi:type`.

The library cannot know the structure of this content. It gives the content to you as `Element` objects, and an attribute of a different namespace as an item of `otherAttributes`. `toXml()` writes the content again. Thus a model has each member that the specification defines, and your application reads the content that it understands.

The library does not examine this content. If the content has an effect on a security decision, your application must examine it. The key of a holder-of-key confirmation is an example.

The names of these properties follow one rule:

| Name | Content |
|---|---|
| `other…` with a noun, such as `otherStatements` | Elements of an abstract type that an extension defines with `xsi:type`. `baseId` is the same, for one element. |
| `extensions`, `details` | The children of a wrapper element that the schema names. |
| `others` | Elements of other namespaces beside the children that have a model. |
| `content` | All the child elements, where the schema gives the element no other children. |
| `otherAttributes` | Attributes of other namespaces. |

`toXml()` writes a copy of each `Element`. The copy keeps its names, its prefixes and its namespace declarations. Thus a signature inside the content stays valid, for example the signature of an assertion in `Evidence` or of the message in an `ArtifactResponse`.

The library does not keep these parts:

- The `xsi:type` of a text `<saml:AttributeValue>` and of `<saml:SubjectConfirmationData>`.
- The text between the child elements of `<saml:SubjectConfirmationData>`.
- A `<samlp:StatusDetail>` that has no child element.
- The sequence of elements of different names in `<saml:Advice>`, in `<saml:Evidence>`, and between the role elements of an entity.
- A namespace declaration that only a prefix in text content uses. The library knows that an `xsi:type` value has a prefix. It cannot know this for other text.

The library keeps the white space of text values. A name identifier with a space at the end is a different identifier.

## Why the models write from the top down

`toXml()` appends its element to the parent that you give, and then writes the children into that element. It does not make a complete element and attach it at the end.

The reason is a behaviour of the XML library that PHP uses. When a complete tree goes into a parent, the library moves each namespace declaration of the tree to the top of the tree, but it keeps the old declarations. If one prefix has two meanings in the tree, the old declaration hides the new one. The output then has an element or an attribute in the wrong namespace, and no error occurs. Content from an extension often has such prefixes, for example `ns0` from a Python tool.

When each element goes into an attached parent, no declaration moves. The output is correct for all content, and the copy of an `Element` keeps its prefixes.

## Attribute values

SAML permits any XML in `<saml:AttributeValue>`. Most values are text. Some federations send structured values, for example a `<saml:NameID>` inside `eduPersonTargetedID`.

Thus a value is a `string`, `null` for `xsi:nil`, or the `Element` when the value has child elements. With the `Element`, you can read the structure that your federation defines.

## One class for `<saml:NameID>` and `<saml:Issuer>`

The two elements have the same schema type, `NameIDType`. The `NameId` class is for the two. Only the element name is different, thus `NameId::toXml()` accepts the name as its second argument.

## The metadata models are less strict

A message comes from a browser, thus `fromXml()` throws for each part of a message that has a structure the schema does not permit. Metadata is different. You get metadata from a source that you trust, and many tools write it. A reader that refuses each small error cannot read most federation metadata.

Thus the metadata models ignore the elements that the metadata schema does not define. They permit an empty text in the fields that only give information, such as the name of a contact person. Metadata tools write such fields.

The rule for each decision is that the result must not make you trust more than the metadata says:

- A key that the library does not read is a key that you do not trust. Thus `KeyDescriptor::$certificates` does not contain a certificate that OpenSSL cannot load.
- An `<ds:X509Data>` can contain the certificate of the entity and the certificates of its certificate authorities. `certificates` contains only the first certificate. A reader that trusts all of them lets a certificate authority sign a SAML message for the entity.
- `KeyDescriptor::$keyInfo` has the complete `<ds:KeyInfo>` element, but only `certificates` and `certificates()` give the keys that you can trust.
- If two entities in a federation have the same identifier, `EntitiesDescriptor::entity()` throws. A different answer lets one member of a federation replace the certificates of a different member.

The metadata models are strict about the values that have a meaning in the protocol. A `use` value that SAML does not define, an endpoint without a `Binding`, or a role without its necessary endpoint makes `fromXml()` throw. The XML schema for metadata refuses the same documents.

`EntitiesDescriptor::fromXml()` reads all the entities, thus one entity that is not valid makes it throw. To read one entity from a large federation, find its element and read only that element. Refer to [Read metadata](../how-to/read-metadata.md).

The library does not examine `validUntil` and does not verify the signature of metadata. Your application must do these two checks before it trusts the certificates.

## Parts of SAML that have no model

Each message of core section 3 has a model, and each model has all the members that the specification defines for its element. `<samlp:SubjectQuery>` has no model, because it is an abstract element that only an extension can use.

`Conditions::$otherConditions` is for `toXml()` only. `fromXml()` throws for a `<saml:Condition>`, because core section 2.5.1.1 does not permit a relying party to accept a condition that it does not understand.

Give the arguments after the necessary ones by name. The roles of metadata have about 20 parameters, and most of them are optional.

`<ds:Signature>` is not a member of a model. Verify a signature on the element before you call `fromXml()`, and sign the element that `toXml()` makes.

A constructor does not examine its arguments. For example, you can make a `RequestedAuthnContext` that has no reference, and `toXml()` writes it. The PHPDoc types give the constraints that static analysis can examine.

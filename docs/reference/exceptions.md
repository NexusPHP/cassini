# Exceptions reference

Namespace: `Nexus\Cassini\Exception`

All the exceptions of the library implement `ExceptionInterface`. To catch each failure of the library, catch `ExceptionInterface`.

```
ExceptionInterface (extends Throwable)
├── XmlException (extends RuntimeException)
│   ├── SignatureException
│   ├── EncryptionException
│   └── UnsupportedAlgorithmException
├── CredentialException (extends RuntimeException)
└── BindingException (extends RuntimeException)
```

| Exception | Condition |
|---|---|
| `XmlException` | The XML is not well-formed, is not safe, or does not have the necessary structure. |
| `SignatureException` | The library cannot make the signature, or the signature is not valid. |
| `EncryptionException` | The library cannot encrypt or decrypt the data. |
| `UnsupportedAlgorithmException` | The library does not support the algorithm, or the active policy does not permit it. |
| `CredentialException` | OpenSSL cannot read or use a key or a certificate. |
| `BindingException` | A binding cannot send the message, or the HTTP message does not obey the rules of the binding. |

<?php

declare(strict_types=1);

/**
 * This file is part of Cassini.
 *
 * (c) 2026 John Paul E. Balandan, CPA <paulbalandan@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Nexus\Cassini\Tests\Xml\Signature;

use Nexus\Cassini\Credential\Certificate;
use Nexus\Cassini\Exception\SignatureException;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Signature\DigestAlgorithm;
use Nexus\Cassini\Xml\Signature\SignatureAlgorithm;
use Nexus\Cassini\Xml\Signature\SignaturePolicy;
use Nexus\Cassini\Xml\Signature\SignatureVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Verification of signatures produced by other SAML implementations.
 *
 * @internal
 *
 * @see https://github.com/SAML-Toolkits/php-saml/blob/master/tests/data/responses/signed_message_response.xml.base64
 */
#[CoversClass(SignatureVerifier::class)]
final class InteropTest extends TestCase
{
    public function testVerifiesResponseSignedBySimpleSamlPhp(): void
    {
        $verified = $this->verifier()->verify($this->response(), [$this->certificate()]);

        self::assertSame(SignatureAlgorithm::RsaSha1, $verified->signatureAlgorithm);
        self::assertSame(DigestAlgorithm::Sha1, $verified->digestAlgorithm);
    }

    public function testRejectsTamperedSimpleSamlPhpResponse(): void
    {
        $response = $this->response('urn:oasis:names:tc:SAML:2.0:status:Success', 'urn:oasis:names:tc:SAML:2.0:status:Requester');

        $this->expectException(SignatureException::class);
        $this->expectExceptionMessage('Digest of <samlp:Response> does not match the signed digest.');

        $this->verifier()->verify($response, [$this->certificate()]);
    }

    private function verifier(): SignatureVerifier
    {
        return new SignatureVerifier(new SignaturePolicy(SignatureAlgorithm::cases(), DigestAlgorithm::cases()));
    }

    private function certificate(): Certificate
    {
        return Certificate::fromFile($this->fixture('simplesamlphp-idp.crt'));
    }

    private function response(string $search = '', string $replace = ''): \DOMElement
    {
        $xml = file_get_contents($this->fixture('simplesamlphp-signed-response.xml'));
        \assert(\is_string($xml));
        $response = (new DocumentLoader())->load(str_replace($search, $replace, $xml))->documentElement;
        \assert($response instanceof \DOMElement);

        return $response;
    }

    private function fixture(string $name): string
    {
        return \sprintf('%s/../../Fixtures/interop/%s', __DIR__, $name);
    }
}

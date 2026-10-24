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

namespace Nexus\Cassini\Binding;

use Nexus\Cassini\Exception\BindingException;
use Nexus\Cassini\Exception\ExceptionInterface;
use Nexus\Cassini\Xml\Element;
use Nexus\Cassini\Xml\XmlNamespace;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * SAML requester of the URI binding over HTTP.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.7
 */
final readonly class UriRequester extends AbstractRequester
{
    /**
     * Returns the assertion with the ID from the endpoint, not yet verified, or null when the responder does not
     * know it.
     *
     * @throws ClientExceptionInterface
     * @throws ExceptionInterface
     */
    public function resolve(string $assertionId, string $endpoint): ?Element
    {
        if (preg_match(Element::NCNAME_PATTERN, $assertionId) !== 1) {
            throw new BindingException('The assertion ID must be an NCName.');
        }

        $this->assertEndpoint($endpoint);

        // SAML bindings §3.7.5.1: the endpoint has no query string of its own.
        if (str_contains($endpoint, '?')) {
            throw new BindingException('The endpoint of the URI binding must not have a query string.');
        }

        $httpResponse = $this->client->sendRequest(
            $this->requestFactory->createRequest('GET', \sprintf('%s?ID=%s', $endpoint, $assertionId))
                ->withHeader('Cache-Control', 'no-cache, no-store')
                ->withHeader('Pragma', 'no-cache'),
        );
        $status = $httpResponse->getStatusCode();

        // SAML bindings §3.7.5.4: 404 means that the responder does not know the assertion.
        if (404 === $status) {
            return null;
        }

        if (200 !== $status) {
            throw new BindingException(\sprintf('The URI responder answered with the status %d.', $status));
        }

        $assertion = $this->load($httpResponse);

        if (! $assertion->is(XmlNamespace::Assertion, 'Assertion')) {
            throw new BindingException('The answer is not a SAML assertion.');
        }

        // SAML bindings §3.7.3: the result is trusted only if it is the assertion named by the reference.
        if ($assertion->requireIdentifier() !== $assertionId) {
            throw new BindingException('The assertion does not have the requested ID.');
        }

        return $assertion;
    }
}

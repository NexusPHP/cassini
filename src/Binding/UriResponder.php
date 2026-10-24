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
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * SAML responder of the URI binding over HTTP.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.7
 */
final readonly class UriResponder
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * Returns the ID of the requested assertion.
     *
     * @throws BindingException
     */
    public function decode(ServerRequestInterface $request): string
    {
        if ($request->getMethod() !== 'GET') {
            throw new BindingException('A URI request must arrive in a GET request.');
        }

        $assertionId = null;

        for ($pair = strtok($request->getUri()->getQuery(), '&'); false !== $pair; $pair = strtok('&')) {
            $parts = explode('=', $pair, 2);
            // PHP reads an encoded name, a leading space, an array suffix and a NUL tail as the plain name.
            $decoded = ltrim(urldecode($parts[0]));

            if (substr($decoded, 0, strcspn($decoded, "[\0")) !== 'ID') {
                continue;
            }

            // SAML bindings §3.7.5.1: the request has a single parameter named ID.
            if ('ID' !== $parts[0] || null !== $assertionId) {
                throw new BindingException('The request must hold one ID parameter.');
            }

            $assertionId = urldecode($parts[1] ?? '');
        }

        if (null === $assertionId) {
            throw new BindingException('The request must hold one ID parameter.');
        }

        if (preg_match(Element::NCNAME_PATTERN, $assertionId) !== 1) {
            throw new BindingException('The assertion ID must be an NCName.');
        }

        return $assertionId;
    }

    /**
     * Returns a 200 response with the assertion.
     *
     * @param \DOMElement $assertion Document element of a finished assertion
     *
     * @throws ExceptionInterface
     */
    public function respond(\DOMElement $assertion, string $assertionId): ResponseInterface
    {
        $element = new Element($assertion);

        if (! $element->is(XmlNamespace::Assertion, 'Assertion')) {
            throw new BindingException(\sprintf('Element <%s> is not a SAML assertion.', $assertion->nodeName));
        }

        if ($assertion->ownerDocument?->documentElement !== $assertion) {
            throw new BindingException(\sprintf('Assertion <%s> must be the document element.', $assertion->nodeName));
        }

        // SAML bindings §3.7.2.1: the reference always names the same assertion.
        if ($element->requireIdentifier() !== $assertionId) {
            throw new BindingException('The assertion does not have the requested ID.');
        }

        // SAML bindings §3.7.4 and §3.7.5.2.
        return $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/samlassertion+xml')
            ->withHeader('Cache-Control', 'no-cache, no-store')
            ->withHeader('Pragma', 'no-cache')
            ->withBody($this->streamFactory->createStream((string) $assertion->ownerDocument->saveXML($assertion)))
        ;
    }
}

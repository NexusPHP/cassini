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
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-bindings-2.0-os.pdf SAML bindings §3.6
 */
final readonly class HttpArtifactBinding extends AbstractUserAgentBinding
{
    public const string ARTIFACT = 'SAMLart';
    private const array PARAMETER_NAMES = [self::ARTIFACT, self::RELAY_STATE];

    public function __construct(
        ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
        parent::__construct($responseFactory);
    }

    /**
     * Returns a 302 response with the artifact in the query string.
     *
     * @throws BindingException
     */
    public function encode(Artifact $artifact, string $destination, string $relayState = ''): ResponseInterface
    {
        $this->assertDestination($destination, self::PARAMETER_NAMES);
        $query = \sprintf('%s=%s', self::ARTIFACT, rawurlencode($artifact->toBase64()));

        if ('' !== $relayState) {
            $query = \sprintf('%s&%s=%s', $query, self::RELAY_STATE, rawurlencode($relayState));
        }

        return $this->redirectResponse($destination, $query);
    }

    /**
     * Returns a 200 response with a form that submits the artifact, under a content security policy of its own.
     *
     * @throws BindingException
     */
    public function encodeForm(Artifact $artifact, string $destination, string $relayState = ''): ResponseInterface
    {
        $this->assertDestination($destination);

        return $this->formResponse(
            $this->streamFactory,
            $destination,
            [self::ARTIFACT => $artifact->toBase64()],
            $relayState,
        );
    }

    /**
     * Reads the artifact from a GET or a POST request without resolving it.
     *
     * @throws BindingException
     */
    public function decode(ServerRequestInterface $request): InboundArtifact
    {
        $parameters = match ($request->getMethod()) {
            'GET' => $this->queryControls($request),
            'POST' => $this->formControls($request, self::PARAMETER_NAMES),
            default => throw new BindingException('An artifact must arrive in a GET or a POST request.'),
        };
        $artifact = $parameters[self::ARTIFACT]
            ?? throw new BindingException('The request must hold one SAMLart parameter.');

        return new InboundArtifact(Artifact::fromBase64($artifact), $parameters[self::RELAY_STATE] ?? null);
    }

    /**
     * @return array<string, string> Values of the binding parameters that are not empty
     *
     * @throws BindingException
     */
    private function queryControls(ServerRequestInterface $request): array
    {
        $parameters = $this->queryParameters($request, self::PARAMETER_NAMES);
        $controls = [];

        // Base64 text never holds a space, so a plus sign in the artifact is a plus sign.
        if (\array_key_exists(self::ARTIFACT, $parameters)) {
            $controls[self::ARTIFACT] = rawurldecode($parameters[self::ARTIFACT]);
        }

        if (\array_key_exists(self::RELAY_STATE, $parameters)) {
            $controls[self::RELAY_STATE] = urldecode($parameters[self::RELAY_STATE]);
        }

        return array_diff($controls, ['']);
    }
}

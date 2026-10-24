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
use Nexus\Cassini\Exception\XmlException;
use Nexus\Cassini\Xml\DocumentLoader;
use Nexus\Cassini\Xml\Element;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Requester over a PSR-18 client, without a user agent.
 *
 * @internal
 */
abstract readonly class AbstractRequester
{
    public const int DEFAULT_MAX_BYTES = 256 * 1024;

    public function __construct(
        protected ClientInterface $client,
        protected RequestFactoryInterface $requestFactory,
        private DocumentLoader $loader = new DocumentLoader(self::DEFAULT_MAX_BYTES),
    ) {
    }

    /**
     * @throws BindingException
     */
    protected function assertEndpoint(string $endpoint): void
    {
        $parts = parse_url($endpoint);
        $isHttp = \is_array($parts)
            && \array_key_exists('host', $parts)
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true);

        if (! $isHttp || preg_match('/\A[^\x00-\x20\x7F#\\\]*\z/u', $endpoint) !== 1) {
            throw new BindingException('The endpoint must be an absolute http or https URL without a fragment.');
        }
    }

    /**
     * Returns the document element of the body, read to at most one byte past the loader limit.
     *
     * @throws XmlException
     */
    protected function load(ResponseInterface $response): Element
    {
        $stream = $response->getBody();
        $xml = '';

        do {
            $chunk = $stream->read($this->loader->maxBytes + 1 - \strlen($xml));
            $xml .= $chunk;
        } while ('' !== $chunk && \strlen($xml) <= $this->loader->maxBytes);

        $root = $this->loader->load($xml)->documentElement;
        \assert($root instanceof \DOMElement);

        return new Element($root);
    }
}

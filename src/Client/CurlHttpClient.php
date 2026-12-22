<?php

declare(strict_types=1);

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Slick\Http\Client;

use CurlHandle;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Slick\Http\Client\Exception\NetworkException;
use Slick\Http\Client\Exception\RequestException;
use Slick\Http\Message\Response;
use Slick\Http\Message\Uri;

/**
 * CurlHttpClient
 *
 * @package Slick\Http\Client
*/
final class CurlHttpClient implements ClientInterface
{
    /**
     * @var null|Uri
     */
    private ?Uri $url = null;

    /**
     * @var null|HttpClientAuthentication
     */
    private ?HttpClientAuthentication $auth = null;

    private const CONNECT_TIMEOUT = 10;
    private const TIMEOUT = 30;

    /**
     * Failures of the connection itself, for which PSR-18 has a specific exception
     */
    private const NETWORK_ERRORS = [
        CURLE_COULDNT_RESOLVE_PROXY,
        CURLE_COULDNT_RESOLVE_HOST,
        CURLE_COULDNT_CONNECT,
        CURLE_PARTIAL_FILE,
        CURLE_OPERATION_TIMEOUTED,
        CURLE_SSL_CONNECT_ERROR,
        CURLE_GOT_NOTHING,
        CURLE_SEND_ERROR,
        CURLE_RECV_ERROR,
        60, // CURLE_PEER_FAILED_VERIFICATION, which PHP has no constant for
    ];

    /**
     * Methods that have a body by definition: an empty one is sent as "Content-Length: 0"
     */
    private const METHODS_WITH_BODY = ['POST', 'PUT', 'PATCH'];

    /**
     * @var array<int, mixed>
     */
    private array $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => self::TIMEOUT
    ];

    private CurlHandle $handler;

    /**
     * Creates a CURL HTTP Client
     *
     * By default, it waits 10 seconds for the connection and 30 seconds for the whole
     * request. Use the options CURLOPT_CONNECTTIMEOUT and CURLOPT_TIMEOUT to change it.
     *
     * @param Uri|null                      $url
     * @param HttpClientAuthentication|null $auth
     * @param array<int, mixed> $options
     */
    public function __construct(
        ?Uri $url = null,
        ?HttpClientAuthentication $auth = null,
        array $options = []
    ) {
        $this->handler = curl_init();
        $this->url = $url;
        $this->auth = $auth;

        foreach ($options as $name => $option) {
            $this->options[$name] = $option;
        }
    }

    /**
     * @inheritDoc
     */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $options = $this->optionsFor($request);

        // Clears the options of the previous request, but keeps its connection open for reuse.
        curl_reset($this->handler);
        curl_setopt_array($this->handler, $options);

        $result = curl_exec($this->handler);
        $errno = curl_errno($this->handler);

        if ($errno !== CURLE_OK) {
            $message = curl_error($this->handler);
            throw \in_array($errno, self::NETWORK_ERRORS, true)
                ? new NetworkException($request, $message, $errno)
                : new RequestException($request, $message, $errno);
        }

        return $this->createResponse(\is_string($result) ? $result : '');
    }

    /**
     * The cURL options to send the request
     *
     * @param RequestInterface $request
     *
     * @return array<int, mixed>
     */
    private function optionsFor(RequestInterface $request): array
    {
        $method = $request->getMethod();
        $body = (string) $request->getBody();
        $hasBody = $body !== '' || \in_array($method, self::METHODS_WITH_BODY, true);

        $options = $this->options;
        $options[CURLOPT_URL] = $this->urlFor($request);
        $options[CURLOPT_CUSTOMREQUEST] = $method;
        $options[CURLOPT_HTTPHEADER] = $this->headersFor($request, $hasBody);

        if ($hasBody) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }

        if ($this->auth instanceof HttpClientAuthentication) {
            $options[CURLOPT_USERPWD] = "{$this->auth->username()}:{$this->auth->password()}";
            $options[CURLOPT_HTTPAUTH] = $this->auth->type();
        }

        return $options;
    }

    /**
     * The URL for cURL to use: the request target, on the client's base URL or the request URI
     *
     * @param RequestInterface $request
     *
     * @return string
     */
    private function urlFor(RequestInterface $request): string
    {
        $target = $request->getRequestTarget();
        $isAbsolute = preg_match('#^https?://[^/?\#]+#i', $target, $matches) === 1;

        if ($isAbsolute && !$this->url instanceof Uri) {
            return $target;
        }

        /** @var UriInterface $uri */
        $uri = $this->url instanceof Uri ? $this->url : $request->getUri();
        $target = $isAbsolute ? substr($target, \strlen($matches[0])) : $target;

        $parts = explode('?', explode('#', $target, 2)[0], 2);
        $uri = $parts[0] !== '' ? $uri->withPath($parts[0]) : $uri;

        return (string) (isset($parts[1]) ? $uri->withQuery($parts[1]) : $uri);
    }

    /**
     * The header lines for cURL to send
     *
     * @param RequestInterface $request
     * @param bool $hasBody
     *
     * @return list<string>
     */
    private function headersFor(RequestInterface $request, bool $hasBody): array
    {
        $headers = [];
        $hasContentType = false;
        foreach ($request->getHeaders() as $header => $values) {
            $isContentType = strcasecmp((string) $header, 'Content-Type') === 0;
            $hasContentType = $hasContentType || $isContentType;

            // Content-Type has a single value: its other entries are parameters, like the charset.
            $value = implode($isContentType ? '; ' : ', ', $values);
            if (preg_match('/[\r\n\0]/', $header.$value) === 1) {
                throw new RequestException($request, "The \"$header\" header has invalid characters.");
            }

            // This is how cURL sends a header without a value; "Name:" would remove it.
            $headers[] = $value === '' ? "$header;" : "$header: $value";
        }

        if ($hasBody && !$hasContentType) {
            // Stops cURL from adding "application/x-www-form-urlencoded".
            $headers[] = 'Content-Type:';
        }

        return $headers;
    }

    /**
     * Creates a response from cURL execution result
     *
     * @param string $result
     *
     * @return ResponseInterface
     */
    private function createResponse(string $result): ResponseInterface
    {
        $headerSize = curl_getinfo($this->handler, CURLINFO_HEADER_SIZE);

        // Interim responses (1xx), proxies and authentication add blocks before the final one.
        $blocks = preg_split('/\r?\n\r?\n/', trim(substr($result, 0, $headerSize))) ?: [''];
        $lines = preg_split('/\r?\n/', (string) end($blocks)) ?: [];

        $response = new Response(
            curl_getinfo($this->handler, CURLINFO_HTTP_CODE),
            substr($result, $headerSize)
        );

        if (preg_match('#^HTTP/(\S+) \d{3}(?: (.*))?$#', trim($lines[0] ?? ''), $matches) === 1) {
            $response = $response
                ->withStatus($response->getStatusCode(), trim($matches[2] ?? ''))
                ->withProtocolVersion($matches[1]);
        }

        foreach ($lines as $line) {
            $header = explode(':', $line, 2);
            if (\count($header) === 2) {
                $response = $response->withAddedHeader(trim($header[0]), trim($header[1]));
            }
        }

        // So that getContents() returns the body, instead of what is left after its end.
        $response->getBody()->rewind();

        /** @var ResponseInterface $response */
        return $response;
    }
}

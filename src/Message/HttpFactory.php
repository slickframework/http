<?php

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Slick\Http\Message;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;
use Slick\Http\Message\Exception\InvalidArgumentException;
use Slick\Http\Message\Exception\RuntimeException;
use Slick\Http\Message\Server\Request as ServerRequest;
use Slick\Http\Message\Server\UploadedFile;
use Slick\Http\Message\Stream\ResourceStream;

/**
 * HttpFactory
 *
 * PSR-17 factories for all the messages of this package.
 *
 * @package Slick\Http\Message
 */
final class HttpFactory implements
    RequestFactoryInterface,
    ResponseFactoryInterface,
    ServerRequestFactoryInterface,
    StreamFactoryInterface,
    UploadedFileFactoryInterface,
    UriFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function createRequest(string $method, $uri): RequestInterface
    {
        return new Request($method, $this->uriFrom($uri));
    }

    /**
     * @inheritDoc
     */
    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        return (new Response($code))->withStatus($code, $reasonPhrase);
    }

    /**
     * Creates a server request only from the given values
     *
     * Nothing is read from PHP's super-globals. Use Slick\Http\Message\Server\Request to
     * create a message from the current request.
     *
     * @inheritDoc
     *
     * @param array<string, mixed> $serverParams
     */
    public function createServerRequest(string $method, $uri, array $serverParams = []): ServerRequestInterface
    {
        return new ServerRequest($method, $this->uriFrom($uri), '', [], $serverParams);
    }

    /**
     * @inheritDoc
     */
    public function createStream(string $content = ''): StreamInterface
    {
        $stream = $this->createStreamFromFile('php://temp', 'r+');
        $stream->write($content);
        $stream->rewind();
        return $stream;
    }

    /**
     * @inheritDoc
     */
    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        if (preg_match('/^[rwaxc]([bt]?\+?|\+[bt])[en]?$/', $mode) !== 1) {
            throw new InvalidArgumentException("Cannot create stream: invalid mode \"$mode\".");
        }

        $resource = $filename !== '' ? @fopen($filename, $mode) : false;
        if ($resource === false) {
            throw new RuntimeException("Cannot create stream: could not open \"$filename\".");
        }

        return new ResourceStream($resource);
    }

    /**
     * @inheritDoc
     */
    public function createStreamFromResource($resource): StreamInterface
    {
        return new ResourceStream($resource);
    }

    /**
     * @inheritDoc
     */
    public function createUploadedFile(
        StreamInterface $stream,
        ?int $size = null,
        int $error = \UPLOAD_ERR_OK,
        ?string $clientFilename = null,
        ?string $clientMediaType = null
    ): UploadedFileInterface {
        return UploadedFile::fromStream($stream, $size, $error, $clientFilename, $clientMediaType);
    }

    /**
     * Creates a URI
     *
     * It may be relative, like "/users?page=2". Such a URI has no scheme nor host.
     *
     * @inheritDoc
     */
    public function createUri(string $uri = ''): UriInterface
    {
        $parts = parse_url($uri);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return new Uri($uri);
        }

        return (new Uri('http://localhost'))
            ->withScheme('')
            ->withHost('')
            ->withPath($parts['path'] ?? '')
            ->withQuery($parts['query'] ?? '')
            ->withFragment($parts['fragment'] ?? '');
    }

    /**
     * @param UriInterface|string $uri
     */
    private function uriFrom(UriInterface|string $uri): UriInterface
    {
        return $uri instanceof UriInterface ? $uri : $this->createUri($uri);
    }
}

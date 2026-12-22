<?php

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace spec\Slick\Http\Message;

use PhpSpec\ObjectBehavior;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Slick\Http\Message\Exception\InvalidArgumentException;
use Slick\Http\Message\Exception\RuntimeException;
use Slick\Http\Message\HttpFactory;
use Slick\Http\Message\Uri;

/**
 * HttpFactorySpec specs
 *
 * @package spec\Slick\Http\Message
 */
class HttpFactorySpec extends ObjectBehavior
{
    public function it_implements_every_psr17_factory()
    {
        $this->shouldHaveType(HttpFactory::class);
        $this->shouldImplement(RequestFactoryInterface::class);
        $this->shouldImplement(ResponseFactoryInterface::class);
        $this->shouldImplement(ServerRequestFactoryInterface::class);
        $this->shouldImplement(StreamFactoryInterface::class);
        $this->shouldImplement(UploadedFileFactoryInterface::class);
        $this->shouldImplement(UriFactoryInterface::class);
    }

    public function it_creates_requests_from_a_string_or_an_uri()
    {
        $request = $this->createRequest('POST', 'http://example.com:8180/users?a=b');
        $request->getMethod()->shouldBe('POST');
        $request->getRequestTarget()->shouldBe('/users?a=b');
        $request->getHeaderLine('Host')->shouldBe('example.com:8180');

        $uri = new Uri('https://example.org/');
        $this->createRequest('GET', $uri)->getUri()->shouldBe($uri);
    }

    public function it_creates_responses()
    {
        $this->createResponse()->getStatusCode()->shouldBe(200);
        $this->createResponse(404)->getReasonPhrase()->shouldBe('Not Found');
        $this->createResponse(409, 'User exists')->getReasonPhrase()->shouldBe('User exists');
    }

    public function it_creates_server_requests_without_reading_the_super_globals()
    {
        $globals = [$_SERVER, $_GET, $_COOKIE, $_FILES];
        $_SERVER['HTTP_X_GLOBAL'] = 'global';
        $_GET = ['global' => '1'];
        $_COOKIE = ['global' => '1'];

        $request = $this->createServerRequest('PUT', 'https://example.com/users?a=b', ['REMOTE_ADDR' => '10.0.0.1']);
        $request->getMethod()->shouldBe('PUT');
        $request->getUri()->__toString()->shouldBe('https://example.com/users?a=b');
        $request->getServerParams()->shouldBe(['REMOTE_ADDR' => '10.0.0.1']);
        $request->getHeaders()->shouldBe(['Host' => ['example.com']]);
        $request->getQueryParams()->shouldBe(['a' => 'b']);
        $request->getCookieParams()->shouldBe([]);
        $request->getUploadedFiles()->shouldBe([]);
        $this->createServerRequest('GET', 'https://example.com/')->getServerParams()->shouldBe([]);

        [$_SERVER, $_GET, $_COOKIE, $_FILES] = $globals;
    }

    public function it_creates_streams_ready_to_be_read()
    {
        $this->createStream('Hello')->getContents()->shouldBe('Hello');
        $this->createStreamFromFile(__FILE__)->read(5)->shouldBe('<?php');

        $resource = fopen('php://temp', 'r+');
        $this->createStreamFromResource($resource)->isWritable()->shouldBe(true);
    }

    public function it_refuses_streams_that_cannot_be_opened()
    {
        $this->shouldThrow(RuntimeException::class)->during('createStreamFromFile', ['/not/a/file']);
        $this->shouldThrow(InvalidArgumentException::class)->during('createStreamFromFile', [__FILE__, 'z']);
        $this->shouldThrow(InvalidArgumentException::class)->during('createStreamFromResource', ['text']);
    }

    public function it_creates_uploaded_files_that_can_be_moved()
    {
        $file = $this->createUploadedFile($this->createStream('Hello'), null, UPLOAD_ERR_OK, 'a.txt', 'text/plain');
        $file->getSize()->shouldBe(5);
        $file->getClientFilename()->shouldBe('a.txt');
        $file->getClientMediaType()->shouldBe('text/plain');

        $target = tempnam(sys_get_temp_dir(), 'slick');
        $file->moveTo($target);
        $content = file_get_contents($target);
        unlink($target);
        if ($content !== 'Hello') {
            throw new \RuntimeException('The uploaded file was not written to the target...');
        }
        $file->shouldThrow(RuntimeException::class)->during('moveTo', [$target]);
        $file->shouldThrow(RuntimeException::class)->during('getStream');
    }

    public function it_creates_uris()
    {
        $this->createUri('https://example.com/a')->__toString()->shouldBe('https://example.com/a');
        $this->shouldThrow(InvalidArgumentException::class)->during('createUri', ['http:///']);
    }

    public function it_creates_relative_uris()
    {
        $uri = $this->createUri('/users?page=2');
        $uri->getHost()->shouldBe('');
        $uri->getPort()->shouldBe(null);
        $uri->getPath()->shouldBe('/users');
        $uri->__toString()->shouldBe('/users?page=2');
        $this->createUri()->__toString()->shouldBe('');
        $this->createRequest('GET', '/users?page=2')->getRequestTarget()->shouldBe('/users?page=2');
    }
}

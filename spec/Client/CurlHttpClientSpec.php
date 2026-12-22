<?php

declare(strict_types=1);

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace spec\Slick\Http\Client;

use PhpSpec\Exception\Example\FailureException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Slick\Http\Client\CurlHttpClient;
use PhpSpec\ObjectBehavior;
use Slick\Http\Client\CurlState;
use Slick\Http\Client\Exception\NetworkException;
use Slick\Http\Client\HttpClientAuthentication;
use Slick\Http\Message\Stream\TextStream;
use Slick\Http\Message\Uri;

include(__DIR__.'/mocked-functions.php');

/**
 * CurlHttpClientSpec specs
 *
 * @package spec\Slick\Http\Client
 */
class CurlHttpClientSpec extends ObjectBehavior
{
    public function let(RequestInterface $request)
    {
        CurlState::reset();
        $request->getMethod()->willReturn('PUT');
        $request->getHeaders()->willReturn([
            'Content-Type' => ['application/json', 'charset=utf-8']
        ]);
        $request->getBody()->willReturn(new TextStream('Hello test!'));
        $request->getRequestTarget()->willReturn('/some/path?foo=bar');
        $this->beConstructedWith(
            new Uri('https://example.com'),
            new HttpClientAuthentication('john', 'secret'),
            [
                CURLOPT_TIMEOUT => 15
            ]
        );
    }

    public function its_a_client_interface()
    {
        $this->shouldBeAnInstanceOf(ClientInterface::class);
    }

    public function it_is_initializable()
    {
        $this->shouldHaveType(CurlHttpClient::class);
    }

    public function it_will_return_a_response(RequestInterface $request)
    {
        $response = $this->sendRequest($request);
        $response->shouldBeAnInstanceOf(ResponseInterface::class);
        $response->getStatusCode()->shouldBe(200);
    }

    public function it_uses_curl(RequestInterface $request)
    {
        $this->sendRequest($request);
        if (CurlState::$resource === false) {
            throw new FailureException("cURL was not initialized");
        }
    }

    public function it_handles_authentication(RequestInterface $request)
    {
        $this->sendRequest($request);
        if (! isset(CurlState::$options[CURLOPT_USERPWD]) ||
            CurlState::$options[CURLOPT_USERPWD] != "john:secret"
        ) {
            throw new FailureException("Authentication was not set...");
        }
    }

    public function it_constructs_the_url_for_curl_to_use(RequestInterface $request)
    {
        $this->sendRequest($request);
        if (! isset(CurlState::$options[CURLOPT_URL]) ||
            CurlState::$options[CURLOPT_URL] != 'https://example.com/some/path?foo=bar'
        ) {
            throw new FailureException("URL from constructor was not set...");
        }
    }

    public function it_can_infer_url_from_request(RequestInterface $request)
    {
        $uri = new Uri('http://example.org/some/path?foo=bar');
        $request->getUri()->willReturn($uri);
        $this->beConstructedWith();
        $this->sendRequest($request);
        if (! isset(CurlState::$options[CURLOPT_URL]) ||
            CurlState::$options[CURLOPT_URL] != (string) $uri
        ) {
            throw new FailureException("URL was not set...");
        }
    }

    public function it_sets_the_method_from_request(RequestInterface $request)
    {
        $this->sendRequest($request);
        if (! isset(CurlState::$options[CURLOPT_CUSTOMREQUEST]) ||
            CurlState::$options[CURLOPT_CUSTOMREQUEST] != 'PUT'
        ) {
            throw new FailureException("Request method was not set...");
        }
    }

    public function it_sets_the_headers_from_request(RequestInterface $request)
    {
        $expected = ['Content-Type: application/json; charset=utf-8'];
        $this->sendRequest($request);
        if (! isset(CurlState::$options[CURLOPT_HTTPHEADER]) ||
            CurlState::$options[CURLOPT_HTTPHEADER] != $expected
        ) {
            throw new FailureException("Request headers were not set...");
        }
    }

    public function it_sets_the_body_from_request(RequestInterface $request)
    {
        $this->sendRequest($request);
        if (! isset(CurlState::$options[CURLOPT_POSTFIELDS]) ||
            CurlState::$options[CURLOPT_POSTFIELDS] != 'Hello test!'
        ) {
            throw new FailureException("Request body was not set...");
        }
    }

    public function it_throws_a_network_exception_on_curl_error(RequestInterface $request)
    {
        CurlState::$error = CURLE_COULDNT_CONNECT;
        $this->shouldThrow(NetworkExceptionInterface::class)
            ->during('sendRequest', [$request]);
        CurlState::$error = 0;
    }

    public function it_throws_a_request_exception(RequestInterface $request)
    {
        CurlState::$error = CURLE_FAILED_INIT;
        $this->shouldThrow(RequestExceptionInterface::class)
            ->during('sendRequest', [$request]);
        CurlState::$error = 0;
    }

    public function it_keeps_header_values_that_contain_colons(RequestInterface $request)
    {
        CurlState::reset("HTTP/1.1 201 Created\r\nLocation: http://example.com:8180/users/1\r\n\r\n", '', 201);
        $this->sendRequest($request)->getHeaderLine('Location')->shouldBe('http://example.com:8180/users/1');
    }

    public function it_keeps_every_value_of_a_repeated_header(RequestInterface $request)
    {
        CurlState::reset("HTTP/1.1 200 OK\r\nSet-Cookie: a=1\r\nset-cookie: b=2\r\n\r\n");
        $this->sendRequest($request)->getHeader('Set-Cookie')->shouldBe(['a=1', 'b=2']);
    }

    public function it_reads_only_the_headers_of_the_final_response(RequestInterface $request)
    {
        CurlState::reset("HTTP/1.1 103 Early Hints\r\nX-Hint: 1\r\n\r\nHTTP/1.1 200 OK\r\nX-Real: 1\r\n\r\n");
        $this->sendRequest($request)->getHeaders()->shouldBe(['X-Real' => ['1']]);
    }

    public function it_returns_the_reason_phrase_and_protocol_version_received(RequestInterface $request)
    {
        CurlState::reset("HTTP/1.0 409 User exists\r\nX-Real: 1\r\n\r\n", '', 409);
        $response = $this->sendRequest($request);
        $response->getStatusCode()->shouldBe(409);
        $response->getReasonPhrase()->shouldBe('User exists');
        $response->getProtocolVersion()->shouldBe('1.0');
    }

    public function it_does_not_change_the_response_body(RequestInterface $request)
    {
        CurlState::reset("HTTP/1.1 200 OK\r\n\r\n", "  Hello\n\n");
        $this->sendRequest($request)->getBody()->__toString()->shouldBe("  Hello\n\n");
    }

    public function its_response_body_is_ready_to_be_read(RequestInterface $request)
    {
        CurlState::reset("HTTP/1.1 200 OK\r\n\r\n", 'Hello');
        $this->sendRequest($request)->getBody()->getContents()->shouldBe('Hello');
    }

    public function it_does_not_send_a_body_when_there_is_none(RequestInterface $request)
    {
        $request->getMethod()->willReturn('GET');
        $request->getBody()->willReturn(new TextStream(''));
        $this->sendRequest($request);
        if (array_key_exists(CURLOPT_POSTFIELDS, CurlState::$options)) {
            throw new FailureException("An empty body should not be sent...");
        }
    }

    public function it_does_not_wait_for_the_body_of_a_head_response(RequestInterface $request)
    {
        $request->getMethod()->willReturn('HEAD');
        $request->getBody()->willReturn(new TextStream(''));
        $this->sendRequest($request);
        if ((CurlState::$options[CURLOPT_NOBODY] ?? false) !== true) {
            throw new FailureException("HEAD request should not expect a body...");
        }
    }

    public function it_does_not_invent_a_content_type(RequestInterface $request)
    {
        $request->getHeaders()->willReturn([]);
        $this->sendRequest($request);
        if (CurlState::$options[CURLOPT_HTTPHEADER] !== ['Content-Type:']) {
            throw new FailureException("cURL's default content type should be suppressed...");
        }
    }

    public function it_separates_header_values_with_commas(RequestInterface $request)
    {
        $request->getHeaders()->willReturn([
            'Accept' => ['text/html', 'text/plain'],
            'Content-Type' => ['text/plain'],
            'X-Empty' => ['']
        ]);
        $this->sendRequest($request);
        $expected = ['Accept: text/html, text/plain', 'Content-Type: text/plain', 'X-Empty;'];
        if (CurlState::$options[CURLOPT_HTTPHEADER] !== $expected) {
            throw new FailureException("Request headers were not correctly formatted...");
        }
    }

    public function it_refuses_headers_with_line_breaks(RequestInterface $request)
    {
        $request->getHeaders()->willReturn(['X-Name' => ["a\r\nX-Injected: 1"]]);
        $this->shouldThrow(RequestExceptionInterface::class)
            ->during('sendRequest', [$request]);
    }

    public function it_has_default_timeouts(RequestInterface $request)
    {
        $this->beConstructedWith(new Uri('https://example.com'));
        $this->sendRequest($request);
        if (CurlState::$options[CURLOPT_CONNECTTIMEOUT] !== 10 || CurlState::$options[CURLOPT_TIMEOUT] !== 30) {
            throw new FailureException("Default timeouts were not set...");
        }
    }

    public function it_accepts_an_absolute_url_as_the_request_target(RequestInterface $request)
    {
        $request->getRequestTarget()->willReturn('https://example.org/users?next=http://a.b/c');
        $this->beConstructedWith();
        $this->sendRequest($request);
        if (CurlState::$options[CURLOPT_URL] !== 'https://example.org/users?next=http://a.b/c') {
            throw new FailureException("The absolute target was not used...");
        }
    }

    public function it_reports_a_dropped_connection_as_a_network_exception(RequestInterface $request)
    {
        foreach ([CURLE_GOT_NOTHING, CURLE_PARTIAL_FILE, CURLE_SEND_ERROR, CURLE_RECV_ERROR, 60] as $error) {
            CurlState::$error = $error;
            $this->shouldThrow(NetworkExceptionInterface::class)
                ->during('sendRequest', [$request]);
        }
        CurlState::$error = 0;
    }

    public function its_exceptions_have_the_curl_error_code(RequestInterface $request)
    {
        CurlState::$error = CURLE_OPERATION_TIMEOUTED;
        $this->shouldThrow(new NetworkException($request->getWrappedObject(), '', CURLE_OPERATION_TIMEOUTED))
            ->during('sendRequest', [$request]);
        CurlState::$error = 0;
    }
}

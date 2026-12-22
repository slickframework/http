# Slick HTTP

[![Latest Version on Packagist][ico-version]][link-packagist]
[![Software License][ico-license]](LICENSE)
[![Quality Score][ico-code-quality]][link-code-quality]
[![Total Downloads][ico-downloads]][link-downloads]

`slick/http` is a set of small, independent HTTP building blocks for PHP, based on the PHP-FIG standards.
Use only the parts you need, together with any other library that follows the same standards.

| Component | Standard | Main classes |
|---|---|---|
| [HTTP messages](#http-messages) | [PSR-7](https://www.php-fig.org/psr/psr-7/) | `Message\Request`, `Message\Response`, `Message\Uri`, `Message\Server\Request` |
| [Factories](#factories) | [PSR-17](https://www.php-fig.org/psr/psr-17/) | `Message\HttpFactory` |
| [HTTP client](#http-client) | [PSR-18](https://www.php-fig.org/psr/psr-18/) | `Client\CurlHttpClient` |
| [Middleware](#middleware) | [PSR-15](https://www.php-fig.org/psr/psr-15/) | `Server\MiddlewareStack` |
| [Session](#session) | | `Session` |

All the classes are in the `Slick\Http` namespace. The package follows
[semantic versioning](http://semver.org).

## Install

It requires PHP 8.2 or later, with the `curl` and `json` extensions.

``` bash
$ composer require slick/http
```

## HTTP messages

### The current request

`Slick\Http\Message\Server\Request` reads the request that PHP received: method, URI, headers, cookies,
query string, uploaded files and body.

``` php
use Slick\Http\Message\Server\Request;

$request = new Request();

$request->getMethod();                   // "POST"
$request->getHeaderLine('Content-Type'); // "application/json"
$request->getQueryParams();              // ['page' => '2']
$request->getParsedBody()->name;         // "Ana"
```

`getParsedBody()` returns an object for JSON objects and XML, and an array for URL-encoded and multipart
forms. It returns `null` for any other content type; use `getBody()` to read those.

### Responses

``` php
use Slick\Http\Message\Response;

$response = new Response(200, '{"name":"Ana"}', ['Content-Type' => 'application/json']);
```

As in any PSR-7 implementation, the `with...()` methods return a changed copy of the message:

``` php
$response = $response->withStatus(201)->withHeader('Location', '/users/1');
```

## Factories

`Slick\Http\Message\HttpFactory` implements all the PSR-17 factories. With it, your code can depend only
on the PSR interfaces, and never on this package:

``` php
use Slick\Http\Message\HttpFactory;

$factory = new HttpFactory();

$request = $factory->createRequest('POST', 'https://api.example.com/users')
    ->withHeader('Content-Type', 'application/json')
    ->withBody($factory->createStream('{"name":"Ana"}'));
```

`createServerRequest()` uses only the values it is given, which is useful in tests. To read the current
PHP request, use `Slick\Http\Message\Server\Request`.

## HTTP client

`Slick\Http\Client\CurlHttpClient` is a PSR-18 client that uses cURL:

``` php
use Slick\Http\Client\CurlHttpClient;

$client = new CurlHttpClient();

$response = $client->sendRequest($request);

$response->getStatusCode();                  // 201
$response->getHeaderLine('Location');        // "https://api.example.com/users/1"
$response->getBody()->getContents();         // the response body
```

One client can send many requests, and reuses the connection between them. Redirects are not followed.

### Timeouts and other options

By default, the client waits 10 seconds for the connection and 30 seconds for the whole request. The
`options` argument accepts any [cURL option](https://www.php.net/manual/en/curl.constants.php):

``` php
$client = new CurlHttpClient(options: [
    CURLOPT_CONNECTTIMEOUT => 2,
    CURLOPT_TIMEOUT => 5,
]);
```

### Base URL and authentication

With a base URL, requests need only a path. The path of the request replaces the one of the base URL.

``` php
use Slick\Http\Client\HttpClientAuthentication;
use Slick\Http\Message\Request;
use Slick\Http\Message\Uri;

$client = new CurlHttpClient(
    new Uri('https://api.example.com'),
    new HttpClientAuthentication('user', 'secret', HttpClientAuthentication::AUTH_BASIC)
);

$response = $client->sendRequest(new Request('GET', '/users?page=2'));
```

### Errors

A response with an error status (4xx or 5xx) is returned like any other: check its status code. An
exception is thrown only when there is no response. Its code is the cURL error number.

``` php
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\NetworkExceptionInterface;

try {
    $response = $client->sendRequest($request);
} catch (NetworkExceptionInterface $error) {
    // The connection failed, was dropped or timed out. The server may still have received the request.
} catch (ClientExceptionInterface $error) {
    // The request could not be sent.
}
```

## Middleware

`Slick\Http\Server\MiddlewareStack` runs a request through a list of PSR-15 middlewares, in order, until
one of them returns a response. A middleware can also be a callable.

``` php
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slick\Http\Message\Response;
use Slick\Http\Message\Server\Request;
use Slick\Http\Server\MiddlewareStack;

class PoweredBy implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('X-Powered-By', 'Slick');
    }
}

$stack = new MiddlewareStack([
    new PoweredBy(),
    function (ServerRequestInterface $request) {
        $name = $request->getQueryParams()['name'] ?? 'world';
        return new Response(200, "Hello, $name!", ['Content-Type' => 'text/plain']);
    },
]);

$response = $stack->process(new Request());
```

The package does not send the response to the browser, but it takes only a few lines:

``` php
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header("$name: $value", false);
    }
}

echo $response->getBody();
```

## Session

`Slick\Http\Session` creates a session driver. The default one uses PHP's sessions:

``` php
use Slick\Http\Session;

$session = Session::create();

$session->set('foo', 'bar');
$session->get('foo');             // "bar"
$session->get('other', 'none');   // "none", the default value
$session->erase('foo');
```

To store the data elsewhere, or to encrypt it, implement `Slick\Http\Session\SessionDriverInterface`.
`Slick\Http\Session\Driver\AbstractDriver` already has the basic operations.

`Slick\Http\Server\Middleware\SessionMiddleware` adds the session to the request, as the attribute
`sessionDriver`.

## Change log

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Testing

``` bash
$ composer test
```

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) and [CODE_OF_CONDUCT](CONDUCT.md) for details.

## Security

If you discover any security related issues, please email slick.framework@gmail.com instead of using the issue tracker.

## Credits

- [All Contributors][link-contributors]

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

[ico-version]: https://img.shields.io/packagist/v/slick/http.svg?style=flat-square
[ico-license]: https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square
[ico-travis]: https://img.shields.io/travis/slickframework/http/master.svg?style=flat-square
[ico-scrutinizer]: https://img.shields.io/scrutinizer/coverage/g/slickframework/http.svg?style=flat-square
[ico-code-quality]: https://img.shields.io/scrutinizer/g/slickframework/http.svg?style=flat-square
[ico-downloads]: https://img.shields.io/packagist/dt/slick/http.svg?style=flat-square

[link-packagist]: https://packagist.org/packages/slick/http
[link-travis]: https://travis-ci.org/slickframework/http
[link-scrutinizer]: https://scrutinizer-ci.com/g/slickframework/http/code-structure
[link-code-quality]: https://scrutinizer-ci.com/g/slickframework/http
[link-downloads]: https://packagist.org/packages/slickframework/http
[link-contributors]: https://github.com/slickframework/http/graphs/contributors

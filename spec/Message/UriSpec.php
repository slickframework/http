<?php

declare(strict_types=1);

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace spec\Slick\Http\Message;

use Psr\Http\Message\UriInterface;
use Slick\Http\Message\Exception\InvalidArgumentException;
use Slick\Http\Message\Uri;
use PhpSpec\ObjectBehavior;

/**
 * UriSpec specs
 *
 * @package spec\Slick\Http\Message
 */
class UriSpec extends ObjectBehavior
{
    private $url = 'https://user:pass@example.com:4443/the/path/file.html?test=1&foo=bar#example';

    public function let()
    {
        $this->beConstructedWith($this->url);
    }

    public function its_an_http_uri()
    {
        $this->shouldHaveType(UriInterface::class);
    }

    public function it_is_initializable_with_an_url()
    {
        $this->shouldHaveType(Uri::class);
    }

    public function it_only_accepts_valid_url_on_initialization()
    {
        $this->beConstructedWith('tel:+1-816-555-1212');
        $this->shouldThrow(InvalidArgumentException::class)
            ->duringInstantiation();
    }

    public function it_has_a_scheme()
    {
        $this->getScheme()->shouldBe('https');
    }

    public function it_can_create_an_uri_with_a_new_scheme()
    {
        $uri = $this->withScheme('http');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getScheme()->shouldBe('http');
    }

    public function it_throws_an_exception_for_invalid_scheme_string()
    {
        $this->shouldThrow(InvalidArgumentException::class)
            ->during('withScheme', ['2http']);

    }

    public function it_has_user_information()
    {
        $this->getUserInfo()->shouldBe('user:pass');
    }

    public function it_can_create_an_uri_with_new_user_info()
    {
        $uri = $this->withUserInfo('me');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getUserInfo()->shouldBe('me');
    }

    public function it_has_a_host()
    {
        $this->getHost()->shouldBe('example.com');
    }

    public function it_can_create_an_uri_with_new_host()
    {
        $uri = $this->withHost('example.org');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getHost()->shouldBe('example.org');

        $this->shouldThrow(InvalidArgumentException::class)
            ->during('withHost', ['2 http']);
    }

    public function it_has_an_authority()
    {
        $this->getAuthority()->shouldBe('user:pass@example.com:4443');
    }

    public function it_has_a_port()
    {
        $this->getPort()->shouldBe(4443);
    }

    public function it_can_create_an_uri_with_a_new_port()
    {
        $uri = $this->withPort('443');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getPort()->shouldBeNull();
        $uri->getAuthority()->shouldBe('user:pass@example.com');
    }

    public function it_has_a_path()
    {
        $this->getPath()->shouldBe('/the/path/file.html');
    }

    public function it_can_create_an_uri_with_a_new_path()
    {
        $uri = $this->withPath('/to/path/index');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getPath()->shouldBe('/to/path/index');
    }

    public function it_has_a_fragment()
    {
        $this->getFragment()->shouldBe('example');
    }

    public function it_can_create_an_uri_with_a_new_fragment()
    {
        $uri = $this->withFragment('test');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getFragment()->shouldBe('test');
    }

    public function it_has_a_query()
    {
        $this->getQuery()->shouldBe('test=1&foo=bar');
    }

    public function it_can_create_an_uri_with_a_new_query()
    {
        $uri = $this->withQuery('foo=bar&baz=test');
        $uri->shouldNotBe($this->getWrappedObject());
        $uri->shouldHaveType(Uri::class);
        $uri->getQuery()->shouldBe('foo=bar&baz=test');
    }

    public function it_can_be_converted_to_string()
    {
        $this->__toString()->shouldBe($this->url);
    }

    public function it_has_no_port_when_the_url_has_none()
    {
        $this->beConstructedWith('https://example.com/');
        $this->getPort()->shouldBe(null);
    }
}

<?php

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Slick\Http\Message\Stream;

use Psr\Http\Message\StreamInterface;
use Slick\Http\Message\Exception\InvalidArgumentException;

/**
 * ResourceStream
 *
 * A stream over a PHP stream resource that is already open.
 *
 * @package Slick\Http\Message\Stream
 */
class ResourceStream extends AbstractStream implements StreamInterface
{
    /**
     * Creates a Resource Stream
     *
     * @param resource $resource
     *
     * @throws InvalidArgumentException If the argument is not an open stream resource
     */
    public function __construct($resource)
    {
        if (!\is_resource($resource) || get_resource_type($resource) !== 'stream') {
            throw new InvalidArgumentException(
                "Cannot create stream: a stream resource was expected."
            );
        }

        $this->stream = $resource;
    }
}

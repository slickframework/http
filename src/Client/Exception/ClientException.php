<?php

declare(strict_types=1);

/**
 * This file is part of slick/http
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Slick\Http\Client\Exception;

use Exception;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;

/**
 * ClientException
 *
 * @package Slick\Http\Client\Exception
 */
abstract class ClientException extends Exception implements ClientExceptionInterface
{
    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * Creates a NetworkException
     *
     * @param RequestInterface $request
     * @param string $message
     * @param int $code The cURL error code, when there is one
     */
    public function __construct(RequestInterface $request, string $message = "", int $code = 0)
    {
        parent::__construct($message, $code);
        $this->request = $request;
    }

    /**
     * Retrieves the associated request instance.
     *
     * @return RequestInterface The request associated with this instance.
     */
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}

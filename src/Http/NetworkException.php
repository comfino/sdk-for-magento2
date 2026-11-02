<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Http
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Http;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Throwable;

/**
 * PSR-18 NetworkExceptionInterface implementation for Magento HTTP client errors.
 *
 * Thrown by MagentoHttpClientAdapter when Magento's cURL client fails at the transport
 * level (connection timeout, DNS failure, connection refused, etc.).
 *
 * The exception code is set to the cURL error number where known:
 *   28 = CURLE_OPERATION_TIMEDOUT (most common cause of status 0)
 *    7 = CURLE_COULDNT_CONNECT
 *    6 = CURLE_COULDNT_RESOLVE_HOST
 *    0 = unknown / Magento did not expose the curl errno
 *
 * ComfinoPay SDK's Psr18ErrorDetector recognises NetworkExceptionInterface as retryable, so any instance of this class
 * will automatically trigger the exponential backoff retry logic configured in ApiClientFactory.
 */
class NetworkException extends RuntimeException implements NetworkExceptionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Returns the PSR-7 request that caused the network failure.
     *
     * Required by Psr\Http\Client\NetworkExceptionInterface.
     */
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}

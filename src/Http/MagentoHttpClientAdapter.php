<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Http
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Http;

use Comfino\Api\Retry\TimeoutAwareClientInterface;
use Exception;
use Magento\Framework\HTTP\Client\Curl as MagentoCurl;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Wraps Magento's native cURL client as a PSR-18 / TimeoutAwareClientInterface.
 *
 * ### Timeout management
 *
 * The adapter stores mutable $connectionTimeout / $transferTimeout fields.
 * ApiClientFactory calls updateTimeouts() once at construction time (with the plugin-configured base values), and
 * Client::sendRequest() calls it again via the onRetry callback before each retry attempt with the exponentially
 * escalated values from ExponentialBackoffRetryPolicy:
 *
 *   Attempt 1: plugin-configured values (e.g., 1 s / 3 s)
 *   Attempt 2: 2× base (e.g., 2 s / 6 s)
 *   Attempt 3: 4× base (e.g., 4 s / 12 s)
 *   ... capped at MAX_CONNECTION_TIMEOUT / MAX_TRANSFER_TIMEOUT
 *
 * ### Error handling
 *
 * Magento's Curl client doesn't throw on transport-level failures; it silently returns HTTP status 0 and an empty body.
 * The adapter detects this and throws NetworkException (implements Psr\Http\Client\NetworkExceptionInterface), which
 * Psr18ErrorDetector recognizes as retryable.
 *
 * Any unexpected exception from Magento's Curl is also wrapped in NetworkException so it propagates as a proper PSR-18
 * network error rather than an untyped platform exception.
 *
 * ### Response headers
 *
 * Magento\Framework\HTTP\Client\Curl exposes response headers via getHeaders(). The adapter forwards them to the PSR-7
 * response so that Comfino\Api\Response\Base::initFromPsrResponse() can read Content-Type and select the correct
 * deserializer for the response body. Without Content-Type, initFromPsrResponse() falls back to treating the body as a
 * raw string instead of deserializing it as JSON, which causes ResponseValidationError in processResponseBody().
 *
 * ### HTTP methods
 *
 * Magento's Curl client publicly exposes only get() and post(). For all other verbs (PUT, DELETE, PATCH) the adapter
 * sets CURLOPT_CUSTOMREQUEST via setOptions() and routes through get() (without body) or post() (with body).
 *
 * Note: Magento's makeRequest() internally re-applies CURLOPT_CUSTOMREQUEST to the verb passed to get()/post(), so our
 * custom method takes effect only if Magento's internal makeRequest() applies stored options before its own.
 * This behavior is consistent across Magento 2.3 - 2.4.
 */
class MagentoHttpClientAdapter implements TimeoutAwareClientInterface
{
    /** cURL error code for operation/transfer timeout. */
    private const CURL_TIMEOUT_CODE = 28; // CURLE_OPERATION_TIMEDOUT

    public function __construct(
        private readonly MagentoCurl $curlClient,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private int $connectionTimeout = 1,
        private int $transferTimeout = 3
    ) {
    }

    /**
     * Updates connection and transfer timeouts for subsequent requests.
     *
     * Called by ApiClientFactory at construction time (to wire plugin-configured base values) and by
     * Client::sendRequest()'s onRetry callback (to escalate timeouts on each retry attempt per
     * ExponentialBackoffRetryPolicy).
     */
    public function updateTimeouts(int $connectionTimeout, int $transferTimeout): void
    {
        $this->connectionTimeout = $connectionTimeout;
        $this->transferTimeout = $transferTimeout;
    }

    /**
     * Sends a PSR-7 request through Magento's cURL client and returns a PSR-7 response.
     *
     * @throws NetworkException On any transport-level failure (timeout, DNS, connection refused).
     */
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $uri = (string) $request->getUri();
        $method = strtoupper($request->getMethod());
        $body = (string) $request->getBody();

        /* Reset headers from any previous call on this shared singleton instance to prevent header accumulation
           across requests. */
        $this->curlClient->setHeaders([]);

        foreach ($request->getHeaders() as $name => $values) {
            $this->curlClient->addHeader($name, implode(', ', $values));
        }

        /* Build curl options with current (possibly escalated) timeouts. setOptions() replaces the stored options map,
           preventing stale values (e.g., CURLOPT_CUSTOMREQUEST from a previous DELETE) from bleeding in. */
        $curlOptions = [CURLOPT_CONNECTTIMEOUT => $this->connectionTimeout, CURLOPT_TIMEOUT => $this->transferTimeout];

        try {
            if ($method === 'GET') {
                $this->curlClient->setOptions($curlOptions);
                $this->curlClient->get($uri);
            } elseif ($method === 'POST') {
                $this->curlClient->setOptions($curlOptions);
                $this->curlClient->post($uri, $body);
            } else {
                /* Magento only exposes get() and post() publicly. For PUT / DELETE / PATCH: set the verb via
                   CURLOPT_CUSTOMREQUEST. Route through post() when a body is present (to set CURLOPT_POSTFIELDS),
                   or through get() otherwise. */
                $curlOptions[CURLOPT_CUSTOMREQUEST] = $method;

                $this->curlClient->setOptions($curlOptions);

                if ($body !== '') {
                    $this->curlClient->post($uri, $body);
                } else {
                    $this->curlClient->get($uri);
                }
            }
        } catch (Exception $e) {
            /* Magento's Curl may throw in exceptional circumstances (e.g., curl extension not loaded, invalid URL
               scheme). Wrap as NetworkException so the retry executor can handle it uniformly. */
            throw new NetworkException(
                $request,
                sprintf('Magento cURL client exception: %s', $e->getMessage()),
                $e->getCode() !== 0 ? $e->getCode() : self::CURL_TIMEOUT_CODE,
                $e
            );
        }

        $status = $this->curlClient->getStatus();

        /* HTTP status 0 means curl completed without receiving any response. This is the typical outcome of a
           connection timeout or DNS failure when Magento's Curl does not throw. Treat it as a retryable network
           error. */
        if ($status === 0) {
            throw new NetworkException(
                $request,
                sprintf('HTTP request failed — no response received (connection timeout or network error): %s', $uri),
                self::CURL_TIMEOUT_CODE
            );
        }

        $response = $this->responseFactory->createResponse($status)
            ->withBody($this->streamFactory->createStream($this->curlClient->getBody()));

        foreach ($this->curlClient->getHeaders() ?? [] as $headerName => $headerValue) {
            $response = $response->withHeader((string) $headerName, $headerValue);
        }

        return $response;
    }
}

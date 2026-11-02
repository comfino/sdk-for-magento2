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

use Comfino\Api\Retry\TimeoutConfig;
use Comfino\Api\Retry\TimeoutConfigurableClientInterface;
use Comfino\Api\Validation\UrlValidator;
use Exception;
use Magento\Framework\HTTP\Client\Curl as MagentoCurl;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Wraps Magento's native cURL client as a PSR-18 / TimeoutConfigurableClientInterface.
 *
 * ### Timeout management
 *
 * The adapter is never reconfigured in place. ApiClientFactory asks for a configured copy once, with the plugin-configured
 * base values, and the retry loop asks for another copy per attempt with the exponentially escalated values from
 * ExponentialBackoffRetryPolicy ({@see withTimeouts()}):
 *
 *   Attempt 1: plugin-configured values (e.g., 1 s / 3 s)
 *   Attempt 2: 2× base (e.g., 2 s / 6 s)
 *   Attempt 3: 4× base (e.g., 4 s / 12 s)
 *   ... capped at MAX_CONNECTION_TIMEOUT / MAX_TRANSFER_TIMEOUT
 *
 * A copy shares the Magento cURL client with the original, so escalated timeouts of one call never stay applied to the
 * next (the old in-place `updateTimeouts()` left them set on the container-shared instance).
 *
 * ### TLS
 *
 * Every request sets CURLOPT_SSL_VERIFYPEER and CURLOPT_SSL_VERIFYHOST (2) explicitly instead of relying on what the Magento
 * client or the PHP build defaults to: the API key travels in a header, so an unverified peer hands it to anyone on the path.
 * The one exemption is a ComfinoPay development environment (`COMFINO_DEV_ENV=TRUE`, see UrlValidator::devEnvActive()), where
 * verification is off so local stacks with self-signed certificates work; plain http needs no TLS options at all.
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
class MagentoHttpClientAdapter implements TimeoutConfigurableClientInterface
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
     * Returns a copy of this adapter that applies the given timeouts; the receiver is left unchanged.
     */
    public function withTimeouts(TimeoutConfig $timeouts): static
    {
        $clientAdapter = clone $this;
        $clientAdapter->connectionTimeout = $timeouts->connectionTimeout;
        $clientAdapter->transferTimeout = $timeouts->transferTimeout;

        return $clientAdapter;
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
        $curlOptions = [
            CURLOPT_CONNECTTIMEOUT => $this->connectionTimeout,
            CURLOPT_TIMEOUT => $this->transferTimeout,
            CURLOPT_SSL_VERIFYPEER => !UrlValidator::devEnvActive(),
            CURLOPT_SSL_VERIFYHOST => UrlValidator::devEnvActive() ? 0 : 2,
        ];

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

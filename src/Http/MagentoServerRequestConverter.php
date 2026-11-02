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

use Comfino\Api\SerializerInterface;
use Magento\Framework\App\Request\Http as MagentoRequest;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

/**
 * Converts Magento's App\Request\Http to a PSR-7 ServerRequestInterface.
 *
 * This is the Magento alternative to WebhookManager::getServerRequest(). Use in controllers and services, then pass
 * the resulting ServerRequestInterface to WebhookManager::processRequest($endpointName, $serverRequest).
 *
 * Magento's App\Request\Http (via Laminas\Http\PhpEnvironment\Request) already abstracts the superglobals — this class
 * bridges that abstraction to the PSR-7 interface expected by the SDK.
 */
class MagentoServerRequestConverter
{
    public function __construct(
        private readonly ServerRequestFactoryInterface $serverRequestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly UriFactoryInterface $uriFactory,
        private readonly SerializerInterface $serializer
    ) {
    }

    /**
     * Converts a Magento HTTP request to a PSR-7 ServerRequestInterface.
     *
     * @param MagentoRequest $request Magento's incoming HTTP request (injected via DI)
     *
     * @return ServerRequestInterface PSR-7 server request ready for WebhookManager::processRequest()
     */
    public function convert(MagentoRequest $request): ServerRequestInterface
    {
        $method = strtoupper($request->getMethod());

        $psr7Request = $this->serverRequestFactory
            ->createServerRequest(
                $method,
                $this->uriFactory->createUri($request->getUri()->toString()),
                $request->getServer()->toArray()
            )
            ->withQueryParams($request->getQuery()->toArray());

        foreach ($request->getHeaders() as $header) {
            $psr7Request = $psr7Request->withHeader($header->getFieldName(), $header->getFieldValue());
        }

        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $contentType = $request->getHeader('Content-Type');
            $body = $request->getContent();

            $psr7Request = $psr7Request->withBody($this->streamFactory->createStream($body));

            if ($contentType !== false && str_contains($contentType, 'application/json')) {
                $psr7Request = $psr7Request->withParsedBody($this->serializer->unserialize($body));
            } else {
                $psr7Request = $psr7Request->withParsedBody($request->getPost()->toArray());
            }
        }

        return $psr7Request;
    }
}

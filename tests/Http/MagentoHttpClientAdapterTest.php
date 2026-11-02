<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Http
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Http;

use Comfino\Api\Retry\TimeoutConfig;
use Comfino\Magento\Http\MagentoHttpClientAdapter;
use Comfino\Magento\Http\NetworkException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Magento\Framework\HTTP\Client\Curl as MagentoCurl;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final class MagentoHttpClientAdapterTest extends TestCase
{
    private MagentoCurl&MockObject $curl;
    private ResponseFactoryInterface&MockObject $responseFactory;
    private StreamFactoryInterface&MockObject $streamFactory;
    private MagentoHttpClientAdapter $adapter;

    protected function setUp(): void
    {
        $this->curl = $this->createMock(MagentoCurl::class);
        $this->responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $this->streamFactory = $this->createMock(StreamFactoryInterface::class);

        $this->adapter = new MagentoHttpClientAdapter(
            $this->curl,
            $this->responseFactory,
            $this->streamFactory,
            connectionTimeout: 1,
            transferTimeout: 3
        );
    }

    private function setupSuccessfulResponse(int $status = 200, string $body = ''): void
    {
        $this->curl->method('getStatus')->willReturn($status);
        $this->curl->method('getBody')->willReturn($body);

        $this->streamFactory->method('createStream')->with($body)
            ->willReturn($this->createMock(StreamInterface::class));

        $this->responseFactory->method('createResponse')->with($status)->willReturn(new Response($status));
    }

    public function testSendGetRequestCallsCurlGet(): void
    {
        $this->setupSuccessfulResponse(200, 'ok');

        $this->curl->expects($this->once())->method('get')->with('https://api.example.com/resource');
        $this->curl->expects($this->never())->method('post');

        $this->adapter->sendRequest(new Request('GET', 'https://api.example.com/resource'));
    }

    public function testSendPostRequestCallsCurlPost(): void
    {
        $this->setupSuccessfulResponse(201, '');

        $this->curl->expects($this->once())->method('post')
            ->with('https://api.example.com/orders', '{"id":1}');
        $this->curl->expects($this->never())->method('get');

        $this->adapter->sendRequest(new Request('POST', 'https://api.example.com/orders', [], '{"id":1}'));
    }

    public function testSendPutWithBodyUsesCustomRequestAndPost(): void
    {
        $this->setupSuccessfulResponse(200, '');

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return isset($opts[CURLOPT_CUSTOMREQUEST]) && $opts[CURLOPT_CUSTOMREQUEST] === 'PUT';
            }));
        $this->curl->expects($this->once())->method('post')
            ->with('https://api.example.com/item/1', '{"name":"x"}');

        $this->adapter->sendRequest(new Request('PUT', 'https://api.example.com/item/1', [], '{"name":"x"}'));
    }

    public function testSendDeleteWithoutBodyUsesCustomRequestAndGet(): void
    {
        $this->setupSuccessfulResponse(204, '');

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return isset($opts[CURLOPT_CUSTOMREQUEST]) && $opts[CURLOPT_CUSTOMREQUEST] === 'DELETE';
            }));
        $this->curl->expects($this->once())->method('get')
            ->with('https://api.example.com/item/1');
        $this->curl->expects($this->never())->method('post');

        $this->adapter->sendRequest(new Request('DELETE', 'https://api.example.com/item/1'));
    }

    public function testRequestHeadersAreForwardedToCurl(): void
    {
        $this->setupSuccessfulResponse();

        $this->curl->expects($this->once())->method('setHeaders')->with([]);

        $capturedHeaders = [];
        $this->curl->method('addHeader')
            ->willReturnCallback(static function (string $name, string $value) use (&$capturedHeaders): void {
                $capturedHeaders[$name] = $value;
            });

        $this->adapter->sendRequest(new Request('GET', 'https://api.example.com/', ['Authorization' => 'Bearer token123']));

        $this->assertArrayHasKey('Authorization', $capturedHeaders);
        $this->assertSame('Bearer token123', $capturedHeaders['Authorization']);
    }

    public function testTimeoutsArePassedViaCurlOptions(): void
    {
        $this->setupSuccessfulResponse();

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return $opts[CURLOPT_CONNECTTIMEOUT] === 1 && $opts[CURLOPT_TIMEOUT] === 3;
            }));

        $this->adapter->sendRequest(new Request('GET', 'https://example.com/'));
    }

    public function testWithTimeoutsReturnsACopyThatAppliesTheNewValues(): void
    {
        $this->setupSuccessfulResponse();

        $copy = $this->adapter->withTimeouts(new TimeoutConfig(5, 15));

        $this->assertNotSame($this->adapter, $copy);

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return $opts[CURLOPT_CONNECTTIMEOUT] === 5 && $opts[CURLOPT_TIMEOUT] === 15;
            }));

        $copy->sendRequest(new Request('GET', 'https://example.com/'));
    }

    public function testWithTimeoutsLeavesTheReceiverUnchanged(): void
    {
        $this->setupSuccessfulResponse();

        $this->adapter->withTimeouts(new TimeoutConfig(5, 15));

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return $opts[CURLOPT_CONNECTTIMEOUT] === 1 && $opts[CURLOPT_TIMEOUT] === 3;
            }));

        $this->adapter->sendRequest(new Request('GET', 'https://example.com/'));
    }

    public function testTlsVerificationIsExplicitlyEnabledForEveryVerb(): void
    {
        $this->setupSuccessfulResponse();

        $seen = [];
        $this->curl->method('setOptions')->willReturnCallback(static function (array $opts) use (&$seen): void {
            $seen[] = $opts;
        });

        foreach (['GET', 'POST', 'PUT', 'DELETE'] as $method) {
            $this->adapter->sendRequest(new Request($method, 'https://example.com/', [], $method === 'PUT' ? 'body' : null));
        }

        $this->assertCount(4, $seen);

        foreach ($seen as $opts) {
            $this->assertTrue($opts[CURLOPT_SSL_VERIFYPEER]);
            $this->assertSame(2, $opts[CURLOPT_SSL_VERIFYHOST]);
        }
    }

    public function testTlsVerificationIsRelaxedInADevelopmentEnvironment(): void
    {
        $this->setupSuccessfulResponse();

        $seen = null;
        $this->curl->method('setOptions')->willReturnCallback(static function (array $opts) use (&$seen): void {
            $seen = $opts;
        });

        putenv('COMFINO_DEV_ENV=TRUE');

        try {
            $this->adapter->sendRequest(new Request('GET', 'http://shop.test/'));
        } finally {
            putenv('COMFINO_DEV_ENV');
        }

        $this->assertFalse($seen[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(0, $seen[CURLOPT_SSL_VERIFYHOST]);
    }

    public function testStatusZeroThrowsNetworkException(): void
    {
        $this->curl->method('getStatus')->willReturn(0);

        $this->expectException(NetworkException::class);
        $this->expectExceptionCode(28);

        $this->adapter->sendRequest(new Request('GET', 'https://example.com/'));
    }

    public function testMagentoCurlExceptionIsWrappedInNetworkException(): void
    {
        $this->curl->method('get')->willThrowException(new \RuntimeException('curl init failed', 99));

        $this->expectException(NetworkException::class);

        $request = new Request('GET', 'https://example.com/');

        try {
            $this->adapter->sendRequest($request);
        } catch (NetworkException $e) {
            $this->assertSame($request, $e->getRequest());
            $this->assertStringContainsString('curl init failed', $e->getMessage());
            throw $e;
        }
    }

    public function testMagentoCurlExceptionWithZeroCodeUsesFallbackCode(): void
    {
        $this->curl->method('get')->willThrowException(new \RuntimeException('fail', 0));

        $this->expectException(NetworkException::class);
        $this->expectExceptionCode(28);

        $this->adapter->sendRequest(new Request('GET', 'https://example.com/'));
    }

    public function testResponseStatusAndBodyAreReturned(): void
    {
        $this->curl->method('getStatus')->willReturn(200);
        $this->curl->method('getBody')->willReturn('{"result":"ok"}');

        $stream = Utils::streamFor('{"result":"ok"}');
        $this->streamFactory->method('createStream')->willReturn($stream);

        $this->responseFactory->method('createResponse')->with(200)->willReturn(new Response(200));

        $result = $this->adapter->sendRequest(new Request('GET', 'https://example.com/'));

        $this->assertSame(200, $result->getStatusCode());
    }

    public function testSendPatchWithBodyUsesCustomRequestAndPost(): void
    {
        $this->setupSuccessfulResponse(200, '');

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return isset($opts[CURLOPT_CUSTOMREQUEST]) && $opts[CURLOPT_CUSTOMREQUEST] === 'PATCH';
            }));
        $this->curl->expects($this->once())->method('post')
            ->with('https://api.example.com/item/1', '{"name":"y"}');

        $this->adapter->sendRequest(new Request('PATCH', 'https://api.example.com/item/1', [], '{"name":"y"}'));
    }

    public function testSendPatchWithoutBodyUsesCustomRequestAndGet(): void
    {
        $this->setupSuccessfulResponse(200, '');

        $this->curl->expects($this->once())
            ->method('setOptions')
            ->with($this->callback(static function (array $opts): bool {
                return isset($opts[CURLOPT_CUSTOMREQUEST]) && $opts[CURLOPT_CUSTOMREQUEST] === 'PATCH';
            }));
        $this->curl->expects($this->once())->method('get')
            ->with('https://api.example.com/item/1');
        $this->curl->expects($this->never())->method('post');

        $this->adapter->sendRequest(new Request('PATCH', 'https://api.example.com/item/1'));
    }

    public function testMultiValueHeadersAreJoinedWithComma(): void
    {
        $this->setupSuccessfulResponse();

        $capturedHeaders = [];

        $this->curl->method('addHeader')
            ->willReturnCallback(static function (string $name, string $value) use (&$capturedHeaders): void {
                $capturedHeaders[$name] = $value;
            });

        $this->adapter->sendRequest(new Request('GET', 'https://example.com/', ['Accept' => ['text/html', 'application/json']]));

        $this->assertSame('text/html, application/json', $capturedHeaders['Accept']);
    }

    public function testErrorStatusCodeIsReturnedWithoutException(): void
    {
        $this->curl->method('getStatus')->willReturn(500);
        $this->curl->method('getBody')->willReturn('Internal Server Error');

        $stream = $this->createMock(StreamInterface::class);
        $this->streamFactory->method('createStream')->willReturn($stream);

        $this->responseFactory->method('createResponse')->with(500)->willReturn(new Response(500));

        $result = $this->adapter->sendRequest(new Request('GET', 'https://example.com/'));

        $this->assertSame(500, $result->getStatusCode());
    }

    public function testHeadersAreResetBetweenRequests(): void
    {
        $this->setupSuccessfulResponse();

        $this->curl->expects($this->exactly(2))->method('setHeaders')->with([]);

        $this->adapter->sendRequest(new Request('GET', 'https://example.com/first'));
        $this->adapter->sendRequest(new Request('GET', 'https://example.com/second'));
    }
}

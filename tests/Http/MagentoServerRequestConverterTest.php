<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Http
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Http;

use Comfino\Api\SerializerInterface;
use Comfino\Magento\Http\MagentoServerRequestConverter;
use GuzzleHttp\Psr7\HttpFactory;
use Magento\Framework\App\Request\Http as MagentoRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MagentoServerRequestConverterTest extends TestCase
{
    private MagentoRequest&MockObject $request;
    private SerializerInterface&MockObject $serializer;
    private MagentoServerRequestConverter $converter;

    protected function setUp(): void
    {
        $this->request = $this->createMock(MagentoRequest::class);
        $this->serializer = $this->createMock(SerializerInterface::class);

        $httpFactory = new HttpFactory();
        $this->converter = new MagentoServerRequestConverter(
            $httpFactory,
            $httpFactory,
            $httpFactory,
            $this->serializer
        );
    }

    /**
     * Configure the MagentoRequest mock with the given properties.
     *
     * @param list<array{0:string,1:string}> $headers [['Name', 'value'], ...]
     * @param array<string,string> $server ['HTTP_HOST' => 'example.com', ...]
     * @param array<string,string> $queryParams ['page' => '2', ...]
     * @param array<string,string> $postParams ['name' => 'test', ...]
     */
    private function stubRequest(
        string $method,
        string $uri,
        array $server = [],
        array $queryParams = [],
        array $headers = [],
        string $body = '',
        string|false $contentType = false,
        array $postParams = []
    ): void {
        $mockUri = new class ($uri) {
            public function __construct(private readonly string $uri)
            {
            }
            public function toString(): string
            {
                return $this->uri;
            }
        };

        $makeParams = static function (array $data): object {
            return new class ($data) {
                /** @param array<string,string> $data */
                public function __construct(private readonly array $data)
                {
                }

                /** @return array<string,string> */
                public function toArray(): array
                {
                    return $this->data;
                }
            };
        };

        $headerObjects = array_map(
            static fn(array $h): object => new class ($h[0], $h[1]) {
                public function __construct(
                    private readonly string $name,
                    private readonly string $value
                ) {
                }
                public function getFieldName(): string
                {
            return $this->name;
                }
                public function getFieldValue(): string
                {
            return $this->value;
                }
            },
            $headers
        );

        $this->request->method('getMethod')->willReturn($method);
        $this->request->method('getUri')->willReturn($mockUri);
        $this->request->method('getServer')->willReturn($makeParams($server));
        $this->request->method('getQuery')->willReturn($makeParams($queryParams));
        $this->request->method('getHeaders')->willReturn($headerObjects);
        $this->request->method('getContent')->willReturn($body);
        $this->request->method('getPost')->willReturn($makeParams($postParams));
        $this->request->method('getHeader')->with('Content-Type')->willReturn($contentType);
    }

    public function testConvertGetRequestSetsMethodAndUri(): void
    {
        $this->stubRequest('GET', 'https://example.com/webhook');

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame('GET', $psr7->getMethod());
        $this->assertSame('https://example.com/webhook', (string) $psr7->getUri());
    }

    public function testConvertMethodIsNormalisedToUppercase(): void
    {
        $this->stubRequest('get', 'https://example.com/');

        $this->assertSame('GET', $this->converter->convert($this->request)->getMethod());
    }

    public function testConvertPreservesQueryParams(): void
    {
        $this->stubRequest('GET', 'https://example.com/', queryParams: ['page' => '2', 'limit' => '10']);

        $this->assertSame(
            ['page' => '2', 'limit' => '10'],
            $this->converter->convert($this->request)->getQueryParams()
        );
    }

    public function testConvertPreservesServerParams(): void
    {
        $this->stubRequest('GET', 'https://example.com/', server: ['HTTP_HOST' => 'example.com', 'HTTPS' => 'on']);

        $this->assertSame(
            ['HTTP_HOST' => 'example.com', 'HTTPS' => 'on'],
            $this->converter->convert($this->request)->getServerParams()
        );
    }

    public function testConvertForwardsRequestHeaders(): void
    {
        $this->stubRequest('GET', 'https://example.com/', headers: [
            ['Authorization', 'Bearer token123'],
            ['X-Custom', 'my-value'],
        ]);

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame('Bearer token123', $psr7->getHeaderLine('Authorization'));
        $this->assertSame('my-value', $psr7->getHeaderLine('X-Custom'));
    }

    public function testConvertGetRequestHasNoBody(): void
    {
        $this->stubRequest('GET', 'https://example.com/');

        $this->assertSame('', (string) $this->converter->convert($this->request)->getBody());
    }

    public function testConvertGetRequestDoesNotCallSerializer(): void
    {
        $this->stubRequest('GET', 'https://example.com/');

        $this->serializer->expects($this->never())->method('unserialize');

        $this->converter->convert($this->request);
    }

    public function testConvertPostWithJsonBodyParsesBodyViaSerializer(): void
    {
        $this->stubRequest(
            'POST',
            'https://example.com/webhook',
            body: '{"event":"pay"}',
            contentType: 'application/json; charset=utf-8'
        );
        $this->serializer->expects($this->once())
            ->method('unserialize')
            ->with('{"event":"pay"}')
            ->willReturn(['event' => 'pay']);

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame(['event' => 'pay'], $psr7->getParsedBody());
        $this->assertSame('{"event":"pay"}', (string) $psr7->getBody());
    }

    public function testConvertPostWithFormBodyUsesPostParams(): void
    {
        $this->stubRequest(
            'POST',
            'https://example.com/form',
            body: 'name=test&val=1',
            contentType: 'application/x-www-form-urlencoded',
            postParams: ['name' => 'test', 'val' => '1']
        );
        $this->serializer->expects($this->never())->method('unserialize');

        $this->assertSame(
            ['name' => 'test', 'val' => '1'],
            $this->converter->convert($this->request)->getParsedBody()
        );
    }

    public function testConvertPostWithNoContentTypeHeaderUsesPostParams(): void
    {
        $this->stubRequest(
            'POST',
            'https://example.com/',
            body: 'x=1',
            contentType: false,
            postParams: ['x' => '1']
        );
        $this->serializer->expects($this->never())->method('unserialize');

        $this->assertSame(
            ['x' => '1'],
            $this->converter->convert($this->request)->getParsedBody()
        );
    }

    public function testConvertPutWithJsonBodyParsesBody(): void
    {
        $this->stubRequest(
            'PUT',
            'https://example.com/resource/1',
            body: '{"status":"active"}',
            contentType: 'application/json'
        );
        $this->serializer->method('unserialize')->willReturn(['status' => 'active']);

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame('PUT', $psr7->getMethod());
        $this->assertSame(['status' => 'active'], $psr7->getParsedBody());
    }

    public function testConvertPatchWithJsonBodyParsesBody(): void
    {
        $this->stubRequest(
            'PATCH',
            'https://example.com/resource/1',
            body: '{"field":"val"}',
            contentType: 'application/json'
        );
        $this->serializer->method('unserialize')->willReturn(['field' => 'val']);

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame('PATCH', $psr7->getMethod());
        $this->assertSame(['field' => 'val'], $psr7->getParsedBody());
    }

    public function testConvertDeleteRequestHasNoBody(): void
    {
        $this->stubRequest('DELETE', 'https://example.com/resource/1');

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame('DELETE', $psr7->getMethod());
        $this->assertSame('', (string) $psr7->getBody());
    }

    public function testConvertWithEmptyHeadersProducesNoHeaders(): void
    {
        $this->stubRequest('GET', 'https://example.com/', headers: []);

        $psr7 = $this->converter->convert($this->request);

        $this->assertSame('', $psr7->getHeaderLine('Authorization'));
    }

    public function testConvertWithEmptyQueryParamsProducesEmptyArray(): void
    {
        $this->stubRequest('GET', 'https://example.com/');

        $this->assertSame([], $this->converter->convert($this->request)->getQueryParams());
    }
}

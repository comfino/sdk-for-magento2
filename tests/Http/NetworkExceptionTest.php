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

use Comfino\Magento\Http\NetworkException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;

final class NetworkExceptionTest extends TestCase
{
    public function testGetRequestReturnsTheRequest(): void
    {
        $request = new Request('POST', 'https://api.example.com/endpoint');
        $exception = new NetworkException($request, 'connection failed', 7);

        $this->assertSame($request, $exception->getRequest());
    }

    public function testMessageAndCodeArePassedThrough(): void
    {
        $request = new Request('GET', 'https://example.com');
        $exception = new NetworkException($request, 'timeout', 28);

        $this->assertSame('timeout', $exception->getMessage());
        $this->assertSame(28, $exception->getCode());
    }

    public function testPreviousExceptionIsChained(): void
    {
        $request = new Request('GET', 'https://example.com');
        $cause = new \RuntimeException('original error');
        $exception = new NetworkException($request, 'wrapped', 0, $cause);

        $this->assertSame($cause, $exception->getPrevious());
    }

    public function testDefaultsToEmptyMessageAndZeroCode(): void
    {
        $request = new Request('GET', 'https://example.com');
        $exception = new NetworkException($request);

        $this->assertSame('', $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getPrevious());
    }
}

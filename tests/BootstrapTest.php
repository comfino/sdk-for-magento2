<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests;

use Comfino\Backend\Settings\LanguageProviderInterface;
use Comfino\Frontend\ThemeFamilyRules;
use Comfino\Magento\Bootstrap;
use Comfino\Platform\PlatformInfoInterface;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionException;

final class BootstrapTest extends TestCase
{
    /**
     * @throws ReflectionException
     */
    protected function setUp(): void
    {
        $this->resetBootstrapState();
    }

    /**
     * @throws ReflectionException
     */
    protected function tearDown(): void
    {
        $this->resetBootstrapState();
    }

    public function testGetHttpClientThrowsBeforeInit(): void
    {
        $this->expectException(LogicException::class);
        Bootstrap::getHttpClient();
    }

    public function testGetRequestFactoryThrowsBeforeInit(): void
    {
        $this->expectException(LogicException::class);
        Bootstrap::getRequestFactory();
    }

    public function testGetStreamFactoryThrowsBeforeInit(): void
    {
        $this->expectException(LogicException::class);
        Bootstrap::getStreamFactory();
    }

    public function testGettersReturnWiredServicesAfterDirectInjection(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $requestFactory = $this->createMock(RequestFactoryInterface::class);
        $streamFactory = $this->createMock(StreamFactoryInterface::class);

        $this->setBootstrapState($httpClient, $requestFactory, $streamFactory);

        $this->assertSame($httpClient, Bootstrap::getHttpClient());
        $this->assertSame($requestFactory, Bootstrap::getRequestFactory());
        $this->assertSame($streamFactory, Bootstrap::getStreamFactory());
    }

    public function testGetPlatformInfoThrowsBeforeInit(): void
    {
        $this->expectException(LogicException::class);
        Bootstrap::getPlatformInfo();
    }

    public function testGetLanguageProviderThrowsBeforeInit(): void
    {
        $this->expectException(LogicException::class);
        Bootstrap::getLanguageProvider();
    }

    public function testGetThemeFamilyRulesThrowsBeforeInit(): void
    {
        $this->expectException(LogicException::class);
        Bootstrap::getThemeFamilyRules();
    }

    public function testInitWiresAllServicesAndGettersReturnThem(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $requestFactory = $this->createMock(RequestFactoryInterface::class);
        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $cachePool = $this->createMock(CacheItemPoolInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $platformInfo = $this->createMock(PlatformInfoInterface::class);
        $languageProvider = $this->createMock(LanguageProviderInterface::class);
        $themeFamilyRules = new ThemeFamilyRules();

        Bootstrap::init(
            $httpClient,
            $requestFactory,
            $streamFactory,
            $cachePool,
            $logger,
            $platformInfo,
            $languageProvider,
            $themeFamilyRules
        );

        $this->assertSame($httpClient, Bootstrap::getHttpClient());
        $this->assertSame($requestFactory, Bootstrap::getRequestFactory());
        $this->assertSame($streamFactory, Bootstrap::getStreamFactory());
        $this->assertSame($platformInfo, Bootstrap::getPlatformInfo());
        $this->assertSame($languageProvider, Bootstrap::getLanguageProvider());
        $this->assertSame($themeFamilyRules, Bootstrap::getThemeFamilyRules());
    }

    public function testInitRegistersHyvaLumaAndBlankThemeFamilyRules(): void
    {
        Bootstrap::init(
            $this->createMock(ClientInterface::class),
            $this->createMock(RequestFactoryInterface::class),
            $this->createMock(StreamFactoryInterface::class),
            $this->createMock(CacheItemPoolInterface::class),
            $this->createMock(LoggerInterface::class),
            $this->createMock(PlatformInfoInterface::class),
            $this->createMock(LanguageProviderInterface::class),
            new ThemeFamilyRules()
        );

        $rules = Bootstrap::getThemeFamilyRules();

        $this->assertSame('hyva', $rules->resolveFamily(['hyva/default']));
        $this->assertSame('luma', $rules->resolveFamily(['magento/luma']));
        $this->assertSame('blank', $rules->resolveFamily(['magento/blank']));
        $this->assertSame('custom', $rules->resolveFamily(['some/unknown']));
    }

    /**
     * @throws ReflectionException
     */
    private function resetBootstrapState(): void
    {
        $ref = new ReflectionClass(Bootstrap::class);

        $props = [
            'httpClient', 'requestFactory', 'streamFactory',
            'platformInfo', 'languageProvider', 'themeFamilyRules',
        ];

        foreach ($props as $prop) {
            $property = $ref->getProperty($prop);
            $property->setValue(null, null);
        }
    }

    private function setBootstrapState(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory
    ): void {
        $ref = new ReflectionClass(Bootstrap::class);

        $ref->getProperty('httpClient')->setValue(null, $httpClient);
        $ref->getProperty('requestFactory')->setValue(null, $requestFactory);
        $ref->getProperty('streamFactory')->setValue(null, $streamFactory);
    }
}

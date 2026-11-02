<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Platform
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Platform;

use Comfino\Magento\Platform\MagentoPlatformInfo;
use Comfino\Platform\PlatformInfoInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MagentoPlatformInfoTest extends TestCase
{
    private ProductMetadataInterface&MockObject $productMetadata;
    private ResolverInterface&MockObject $localeResolver;
    private StoreManagerInterface&MockObject $storeManager;
    private ResourceConnection&MockObject $resourceConnection;
    private Store&MockObject $store;

    protected function setUp(): void
    {
        $this->productMetadata = $this->createMock(ProductMetadataInterface::class);
        $this->localeResolver = $this->createMock(ResolverInterface::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->resourceConnection = $this->createMock(ResourceConnection::class);
        $this->store = $this->createMock(Store::class);

        $this->storeManager->method('getStore')->willReturn($this->store);
    }

    private function buildInfo(string $pluginVersion = '1.0.0'): MagentoPlatformInfo
    {
        return new MagentoPlatformInfo(
            $this->productMetadata,
            $this->localeResolver,
            $this->storeManager,
            $this->resourceConnection,
            $pluginVersion
        );
    }

    public function testImplementsPlatformInfoInterface(): void
    {
        $this->assertInstanceOf(PlatformInfoInterface::class, $this->buildInfo());
    }

    public function testGetCodeReturnsMg(): void
    {
        $this->assertSame('MG', $this->buildInfo()->getCode());
    }

    public function testGetNameDelegatesToProductMetadata(): void
    {
        $this->productMetadata->method('getName')->willReturn('Magento');

        $this->assertSame('Magento', $this->buildInfo()->getName());
    }

    public function testGetVersionDelegatesToProductMetadata(): void
    {
        $this->productMetadata->method('getVersion')->willReturn('2.4.7');

        $this->assertSame('2.4.7', $this->buildInfo()->getVersion());
    }

    public function testGetLanguageReturnsFirstTwoCharsOfLocale(): void
    {
        $this->localeResolver->method('getLocale')->willReturn('pl_PL');

        $this->assertSame('pl', $this->buildInfo()->getLanguage());
    }

    public function testGetCurrencyReturnsCurrentCurrencyCode(): void
    {
        $this->store->method('getCurrentCurrencyCode')->willReturn('PLN');

        $this->assertSame('PLN', $this->buildInfo()->getCurrency());
    }

    public function testGetCurrencyFallsBackToPlnOnException(): void
    {
        $this->store->method('getCurrentCurrencyCode')->willThrowException(new \RuntimeException('store error'));

        $this->assertSame('PLN', $this->buildInfo()->getCurrency());
    }

    public function testGetCurrencyFallsBackToPlnWhenNullReturned(): void
    {
        $this->store->method('getCurrentCurrencyCode')->willReturn(null);

        $this->assertSame('PLN', $this->buildInfo()->getCurrency());
    }

    public function testGetDomainParsesDomainFromBaseUrl(): void
    {
        $this->store->method('getBaseUrl')->willReturn('https://sklep.example.pl/');

        $this->assertSame('sklep.example.pl', $this->buildInfo()->getDomain());
    }

    public function testGetDomainFallsBackToEmptyStringOnException(): void
    {
        $this->store->method('getBaseUrl')->willThrowException(new \RuntimeException('store error'));

        $this->assertSame('', $this->buildInfo()->getDomain());
    }

    public function testGetDatabaseVersionDelegatesToConnection(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('fetchOne')->with('SELECT VERSION()')->willReturn('8.0.32');
        $this->resourceConnection->method('getConnection')->willReturn($connection);

        $this->assertSame('8.0.32', $this->buildInfo()->getDatabaseVersion());
    }

    public function testGetDatabaseVersionFallsBackToUnknownOnException(): void
    {
        $this->resourceConnection->method('getConnection')->willThrowException(new \RuntimeException('db error'));

        $this->assertSame('unknown', $this->buildInfo()->getDatabaseVersion());
    }

    public function testGetPhpVersionReturnsPhpVersion(): void
    {
        $this->assertSame(PHP_VERSION, $this->buildInfo()->getPhpVersion());
    }

    public function testGetPluginVersionReturnsInjectedVersion(): void
    {
        $this->assertSame('4.2.1', $this->buildInfo('4.2.1')->getPluginVersion());
    }

    public function testToArrayContainsAllRequiredKeys(): void
    {
        $this->productMetadata->method('getName')->willReturn('Magento');
        $this->productMetadata->method('getVersion')->willReturn('2.4.7');
        $this->localeResolver->method('getLocale')->willReturn('pl_PL');
        $this->store->method('getCurrentCurrencyCode')->willReturn('PLN');
        $this->store->method('getBaseUrl')->willReturn('https://example.pl/');

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('fetchOne')->willReturn('8.0.32');
        $this->resourceConnection->method('getConnection')->willReturn($connection);

        $result = $this->buildInfo('3.0.0')->toArray();

        $this->assertArrayHasKey('shopName', $result);
        $this->assertArrayHasKey('shopVersion', $result);
        $this->assertArrayHasKey('shopLanguage', $result);
        $this->assertArrayHasKey('shopCurrency', $result);
        $this->assertArrayHasKey('shopDomain', $result);
        $this->assertArrayHasKey('databaseVersion', $result);
        $this->assertArrayHasKey('phpVersion', $result);
        $this->assertArrayHasKey('pluginVersion', $result);
    }

    public function testToArrayReturnsCorrectValues(): void
    {
        $this->productMetadata->method('getName')->willReturn('Magento');
        $this->productMetadata->method('getVersion')->willReturn('2.4.7');
        $this->localeResolver->method('getLocale')->willReturn('en_US');
        $this->store->method('getCurrentCurrencyCode')->willReturn('EUR');
        $this->store->method('getBaseUrl')->willReturn('https://shop.example.com/');

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('fetchOne')->willReturn('10.6.14-MariaDB');
        $this->resourceConnection->method('getConnection')->willReturn($connection);

        $result = $this->buildInfo('2.1.0')->toArray();

        $this->assertSame('Magento', $result['shopName']);
        $this->assertSame('2.4.7', $result['shopVersion']);
        $this->assertSame('en', $result['shopLanguage']);
        $this->assertSame('EUR', $result['shopCurrency']);
        $this->assertSame('shop.example.com', $result['shopDomain']);
        $this->assertSame('10.6.14-MariaDB', $result['databaseVersion']);
        $this->assertSame(PHP_VERSION, $result['phpVersion']);
        $this->assertSame('2.1.0', $result['pluginVersion']);
    }
}

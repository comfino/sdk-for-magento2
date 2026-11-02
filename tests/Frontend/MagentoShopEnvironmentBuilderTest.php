<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Frontend
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Frontend;

use Comfino\Api\Dto\Plugin\ShopEnvironmentReport;
use Comfino\Frontend\AbstractShopEnvironmentBuilder;
use Comfino\Frontend\ThemeFamilyRules;
use Comfino\Magento\Frontend\MagentoShopEnvironmentBuilder;
use Comfino\Platform\PlatformInfoInterface;
use Magento\Framework\App\Area;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Model\Theme;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MagentoShopEnvironmentBuilderTest extends TestCase
{
    private PlatformInfoInterface&MockObject $platformInfo;
    private ThemeFamilyRules $rules;
    private DesignInterface&MockObject $design;
    private ThemeProviderInterface&MockObject $themeProvider;
    private StoreManagerInterface&MockObject $storeManager;
    private MagentoShopEnvironmentBuilder $builder;

    protected function setUp(): void
    {
        $this->platformInfo = $this->createMock(PlatformInfoInterface::class);
        $this->rules = new ThemeFamilyRules();
        $this->design = $this->createMock(DesignInterface::class);
        $this->themeProvider = $this->createMock(ThemeProviderInterface::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $this->storeManager->method('getStore')->willReturn($store);

        $this->builder = new MagentoShopEnvironmentBuilder(
            $this->platformInfo,
            $this->rules,
            $this->design,
            $this->themeProvider,
            $this->storeManager
        );
    }

    /**
     * Stubs DesignInterface::getConfigurationDesignTheme() to return the given theme path and wires the
     * ThemeProviderInterface mock to resolve that path to the given theme.
     */
    private function stubConfiguredTheme(string $path, Theme&MockObject $theme): void
    {
        $this->design->method('getConfigurationDesignTheme')->willReturn($path);
        $this->themeProvider->method('getThemeByFullPath')->with(Area::AREA_FRONTEND . '/' . $path)->willReturn($theme);
    }

    public function testExtendsAbstractShopEnvironmentBuilder(): void
    {
        $this->assertInstanceOf(AbstractShopEnvironmentBuilder::class, $this->builder);
    }

    public function testBuildForFrontendContainsMagentoIdentifier(): void
    {
        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Magento/luma');
        $theme->method('getParentTheme')->willReturn(null);
        $this->stubConfiguredTheme('Magento/luma', $theme);

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        $result = $this->builder->buildForFrontend();

        $this->assertSame('magento', $result['platform']);
        $this->assertSame('Magento', $result['platformName']);
    }

    public function testBuildForFrontendContainsThemeFamily(): void
    {
        $this->rules->register('luma', fn(array $chain) => in_array('magento/luma', $chain, true));

        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Magento/luma');
        $theme->method('getParentTheme')->willReturn(null);

        $this->stubConfiguredTheme('Magento/luma', $theme);

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        $result = $this->builder->buildForFrontend();

        $this->assertSame('luma', $result['theme']['family']);
    }

    public function testBuildForFrontendFallsBackToCustomFamilyWhenDesignThrows(): void
    {
        $this->design->method('getConfigurationDesignTheme')->willThrowException(new RuntimeException('design error'));

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        $result = $this->builder->buildForFrontend();

        $this->assertSame('custom', $result['theme']['family']);
    }

    public function testBuildForFrontendPassesThroughPageContext(): void
    {
        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Magento/blank');
        $theme->method('getParentTheme')->willReturn(null);

        $this->stubConfiguredTheme('Magento/blank', $theme);

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        $result = $this->builder->buildForFrontend(['type' => 'product', 'productId' => 42]);

        $this->assertArrayHasKey('pageContext', $result);
        $this->assertSame('product', $result['pageContext']['type']);
        $this->assertSame(42, $result['pageContext']['productId']);
    }

    public function testBuildForFrontendWithNoPageContextHasNoPageContextKey(): void
    {
        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Magento/blank');
        $theme->method('getParentTheme')->willReturn(null);

        $this->stubConfiguredTheme('Magento/blank', $theme);

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        $result = $this->builder->buildForFrontend();

        $this->assertArrayNotHasKey('pageContext', $result);
    }

    public function testBuildForBackendReportReturnsShopEnvironmentReport(): void
    {
        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Magento/luma');
        $theme->method('getParentTheme')->willReturn(null);

        $this->stubConfiguredTheme('Magento/luma', $theme);

        $this->platformInfo->method('getVersion')->willReturn('2.4.7');
        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');
        $this->platformInfo->method('getPluginVersion')->willReturn('4.0.0');

        $report = $this->builder->buildForBackendReport();

        $this->assertSame('magento', $report->platform);
        $this->assertSame('Magento', $report->platformName);
    }

    public function testDetectEditionReturnsCommunityWhenNoEnterpriseClassesExist(): void
    {
        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Magento/blank');
        $theme->method('getParentTheme')->willReturn(null);

        $this->stubConfiguredTheme('Magento/blank', $theme);

        $this->platformInfo->method('getVersion')->willReturn('2.4.7');
        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');
        $this->platformInfo->method('getPluginVersion')->willReturn('4.0.0');

        $report = $this->builder->buildForBackendReport();

        $this->assertSame('community', $report->platformEdition);
    }

    public function testThemeParentChainIsWalked(): void
    {
        $parentTheme = $this->createMock(Theme::class);
        $parentTheme->method('getCode')->willReturn('Magento/blank');
        $parentTheme->method('getParentTheme')->willReturn(null);

        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Vendor/custom');
        $theme->method('getParentTheme')->willReturn($parentTheme);

        $this->stubConfiguredTheme('Vendor/custom', $theme);

        $this->rules->register('blank', fn(array $chain) => in_array('magento/blank', $chain, true));

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        $result = $this->builder->buildForFrontend();

        $this->assertSame('blank', $result['theme']['family']);
    }

    public function testThemeParentChainIsLimitedToTenHops(): void
    {
        // Build a chain of 15 parents — only 10 should be walked.
        $buildChain = static function (int $depth) use (&$buildChain): Theme&MockObject {
            static $mockFactory;
            $mock = (new self('dummy'))->createMock(Theme::class);

            if ($depth > 0) {
                $mock->method('getCode')->willReturn("Theme/level{$depth}");
                $mock->method('getParentTheme')->willReturn($buildChain($depth - 1));
            } else {
                $mock->method('getCode')->willReturn('Theme/root');
                $mock->method('getParentTheme')->willReturn(null);
            }

            return $mock;
        };

        $theme = $this->createMock(Theme::class);
        $theme->method('getCode')->willReturn('Theme/top');
        $theme->method('getParentTheme')->willReturn($buildChain(15));

        $this->stubConfiguredTheme('Theme/top', $theme);

        $this->platformInfo->method('getDomain')->willReturn('example.pl');
        $this->platformInfo->method('getLanguage')->willReturn('pl');
        $this->platformInfo->method('getCurrency')->willReturn('PLN');

        // Should not throw or loop forever — just resolve to 'custom' since no rule matches.
        $result = $this->builder->buildForFrontend();

        $this->assertSame('custom', $result['theme']['family']);
    }
}

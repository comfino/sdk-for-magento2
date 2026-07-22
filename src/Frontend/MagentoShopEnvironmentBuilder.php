<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Frontend
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Frontend;

use Comfino\Api\Dto\Plugin\ShopTheme;
use Comfino\Frontend\AbstractShopEnvironmentBuilder;
use Comfino\Frontend\ThemeFamilyRules;
use Comfino\Platform\PlatformInfoInterface;
use Magento\Framework\App\Area;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Model\Theme;
use Throwable;

/**
 * Magento 2 implementation of AbstractShopEnvironmentBuilder.
 *
 * Detects the active Magento frontend theme and edition, resolves the theme family via the registered ThemeFamilyRules,
 * and delegates the structured report/frontend payload assembly to the parent class.
 */
class MagentoShopEnvironmentBuilder extends AbstractShopEnvironmentBuilder
{
    public function __construct(
        PlatformInfoInterface $platformInfo,
        ThemeFamilyRules $rules,
        private readonly DesignInterface $design,
        private readonly ThemeProviderInterface $themeProvider,
        private readonly StoreManagerInterface $storeManager
    ) {
        parent::__construct($platformInfo, $rules);
    }

    /**
     * {@inheritDoc}
     */
    protected function getPlatformIdentifier(): string
    {
        return 'magento';
    }

    /**
     * {@inheritDoc}
     */
    protected function getPlatformName(): string
    {
        return 'Magento';
    }

    /**
     * {@inheritDoc}
     *
     * Probes for Magento Commerce (Enterprise Edition) class markers.
     * Returns 'enterprise' or 'community'.
     */
    protected function detectEdition(): ?string
    {
        if (
            class_exists('\\Magento\\CommerceBackendUi\\Setup\\InstallData') ||
            class_exists('\\Magento\\AdminGws\\Model\\Role')
        ) {
            return 'enterprise';
        }

        return 'community';
    }

    /**
     * {@inheritDoc}
     *
     * Resolves the storefront (frontend) theme, walks the parent chain, and resolves the normalized family via
     * ThemeFamilyRules.
     *
     * The backend report is triggered from the admin area (config save), where DesignInterface::getDesignTheme() would
     * return the adminhtml theme (Magento/backend) instead of the storefront theme. To report the theme the customer
     * actually sees, we read the configured frontend theme for the current store scope regardless of the active area.
     */
    protected function detectTheme(): ShopTheme
    {
        try {
            $theme = $this->resolveFrontendTheme();
            $code = (string) $theme?->getCode();
            $parents = $theme instanceof Theme ? $this->collectThemeParents($theme) : [];
        } catch (Throwable) {
            return new ShopTheme(code: '', family: 'custom', parents: []);
        }

        if ($code === '') {
            return new ShopTheme(code: '', family: 'custom', parents: []);
        }

        $family = $this->rules->resolveFamily(array_map('strtolower', array_merge([$code], $parents)));

        return new ShopTheme(code: $code, family: $family, parents: $parents);
    }

    /**
     * Resolves the theme configured for the storefront (frontend area) in the current store scope.
     *
     * DesignInterface::getConfigurationDesignTheme() returns either a numeric theme id (when a theme is selected in the
     * admin) or a theme path such as "Magento/luma" (when falling back to the default). Both forms are resolved to a
     * loaded Theme model here.
     *
     * @return ThemeInterface|null Loaded frontend theme, or null when it cannot be resolved
     *
     * @throws NoSuchEntityException
     */
    private function resolveFrontendTheme(): ?ThemeInterface
    {
        $storeId = $this->storeManager->getStore()->getId();
        $configuredTheme = $this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND, ['store' => $storeId]);

        if ($configuredTheme === null || $configuredTheme === '') {
            return null;
        }

        if (is_numeric($configuredTheme)) {
            return $this->themeProvider->getThemeById((int) $configuredTheme);
        }

        return $this->themeProvider->getThemeByFullPath(Area::AREA_FRONTEND . '/' . $configuredTheme);
    }

    /**
     * Walks the theme's parent chain and returns an ordered list of parent theme codes.
     *
     * @param Theme $theme Active theme model
     *
     * @return string[] Parent theme codes, root-most last (i.e. child → root order)
     */
    private function collectThemeParents(Theme $theme): array
    {
        $parents = [];

        try {
            $parent = $theme->getParentTheme();
        } catch (Throwable) {
            return $parents;
        }

        $guard = 0;

        while ($parent instanceof Theme && $guard++ < 10) {
            $parents[] = (string) $parent->getCode();

            try {
                $parent = $parent->getParentTheme();
            } catch (Throwable) {
                break;
            }
        }

        return $parents;
    }
}

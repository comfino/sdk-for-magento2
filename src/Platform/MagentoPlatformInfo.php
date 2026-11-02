<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Platform
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Platform;

use Comfino\Platform\PlatformInfoInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * Magento 2 implementation of PlatformInfoInterface.
 *
 * Reads shop name, version, locale, currency, domain, and database version from Magento's native services — all
 * injected by the Magento DI container.
 */
class MagentoPlatformInfo implements PlatformInfoInterface
{
    public function __construct(
        private readonly ProductMetadataInterface $productMetadata,
        private readonly ResolverInterface $localeResolver,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resourceConnection,
        private readonly string $pluginVersion = 'unknown'
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * Returns the Magento platform code.
     */
    public function getCode(): string
    {
        return 'MG';
    }

    /**
     * {@inheritDoc}
     *
     * Returns the Magento platform name (e.g. "Magento").
     */
    public function getName(): string
    {
        return $this->productMetadata->getName();
    }

    /**
     * {@inheritDoc}
     *
     * Returns the Magento version string (e.g. "2.4.7").
     */
    public function getVersion(): string
    {
        return $this->productMetadata->getVersion();
    }

    /**
     * {@inheritDoc}
     *
     * Returns the current store locale as an ISO 639-1 code (e.g. "pl", "en").
     */
    public function getLanguage(): string
    {
        return substr($this->localeResolver->getLocale(), 0, 2);
    }

    /**
     * {@inheritDoc}
     *
     * Returns the current store currency code (e.g. "PLN"). Falls back to "PLN" on error.
     */
    public function getCurrency(): string
    {
        try {
            return $this->storeManager->getStore()->getCurrentCurrencyCode() ?? 'PLN';
        } catch (Throwable) {
            return 'PLN';
        }
    }

    /**
     * {@inheritDoc}
     *
     * Returns the store domain name parsed from the base URL. Falls back to '' on error.
     */
    public function getDomain(): string
    {
        try {
            return parse_url($this->storeManager->getStore()->getBaseUrl(), PHP_URL_HOST) ?? '';
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * {@inheritDoc}
     *
     * Returns the database server version string. Falls back to "unknown" on error.
     */
    public function getDatabaseVersion(): string
    {
        try {
            return $this->resourceConnection->getConnection()->fetchOne('SELECT VERSION()');
        } catch (Throwable) {
            return 'unknown';
        }
    }

    /**
     * {@inheritDoc}
     *
     * Returns the PHP runtime version string.
     */
    public function getPhpVersion(): string
    {
        return PHP_VERSION;
    }

    /**
     * {@inheritDoc}
     *
     * Returns the installed ComfinoPay plugin module version.
     */
    public function getPluginVersion(): string
    {
        return $this->pluginVersion;
    }

    /**
     * {@inheritDoc}
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'shopName' => $this->getName(),
            'shopVersion' => $this->getVersion(),
            'shopLanguage' => $this->getLanguage(),
            'shopCurrency' => $this->getCurrency(),
            'shopDomain' => $this->getDomain(),
            'databaseVersion' => $this->getDatabaseVersion(),
            'phpVersion' => $this->getPhpVersion(),
            'pluginVersion' => $this->getPluginVersion(),
        ];
    }
}

<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento;

use Comfino\Backend\Cache\CacheManager;
use Comfino\Backend\Log\DebugLogger;
use Comfino\Backend\Log\ErrorLogger;
use Comfino\Backend\Settings\LanguageProviderInterface;
use Comfino\Frontend\ThemeFamilyRules;
use Comfino\Platform\PlatformInfoInterface;
use LogicException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;

/**
 * One-call SDK initializer for Magento 2 plugins.
 *
 * Wires Magento-provided PSR services into the Comfino SDK singletons.
 * Call from the plugin's Bootstrap::init() — injected via Magento DI.
 *
 * Note: ApiClientFactory is stateless and accepts PSR-18/17 dependencies per call. Store $httpClient, $requestFactory,
 * and $streamFactory in the plugin's own DI-injected Bootstrap and pass them to ApiClientFactory::createClient() when
 * building an API client.
 */
class Bootstrap
{
    private static ?ClientInterface $httpClient = null;
    private static ?RequestFactoryInterface $requestFactory = null;
    private static ?StreamFactoryInterface $streamFactory = null;
    private static ?PlatformInfoInterface $platformInfo = null;
    private static ?LanguageProviderInterface $languageProvider = null;
    private static ?ThemeFamilyRules $themeFamilyRules = null;

    /**
     * Initialize the Comfino SDK with Magento-provided services.
     *
     * @param ClientInterface $httpClient PSR-18 HTTP client (e.g. MagentoHttpClientAdapter)
     * @param RequestFactoryInterface $requestFactory PSR-17 request factory
     * @param StreamFactoryInterface $streamFactory PSR-17 stream factory
     * @param CacheItemPoolInterface $cachePool PSR-6 cache pool (e.g. MagentoCacheAdapter)
     * @param LoggerInterface $logger PSR-3 logger (Magento's native logger)
     * @param PlatformInfoInterface $platformInfo Platform metadata provider
     * @param LanguageProviderInterface $languageProvider Shop language provider
     * @param ThemeFamilyRules $themeFamilyRules Theme family detection rules registry
     * @param string $cacheScope Isolates cache entries per store/website when the cache pool backend is shared across
     *                           multiple stores with independent API keys. Leave empty for single-store setups.
     */
    public static function init(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
        CacheItemPoolInterface $cachePool,
        LoggerInterface $logger,
        PlatformInfoInterface $platformInfo,
        LanguageProviderInterface $languageProvider,
        ThemeFamilyRules $themeFamilyRules,
        string $cacheScope = ''
    ): void {
        self::$httpClient = $httpClient;
        self::$requestFactory = $requestFactory;
        self::$streamFactory = $streamFactory;

        CacheManager::init($cachePool, $cacheScope);
        ErrorLogger::init($logger);
        DebugLogger::init($logger);

        self::$platformInfo = $platformInfo;
        self::$languageProvider = $languageProvider;
        self::$themeFamilyRules = $themeFamilyRules;

        // Register Magento theme family rules.
        self::$themeFamilyRules->register(
            'hyva',
            static fn(array $chain): bool => self::matchAny(
                $chain,
                static fn(string $c): bool => str_starts_with($c, 'hyva/') || $c === 'hyva'
            )
        );
        self::$themeFamilyRules->register(
            'luma',
            static fn(array $chain): bool => self::matchAny(
                $chain,
                static fn(string $c): bool => str_starts_with($c, 'magento/luma') || $c === 'luma'
            )
        );
        self::$themeFamilyRules->register(
            'blank',
            static fn(array $chain): bool => self::matchAny(
                $chain,
                static fn(string $c): bool => str_starts_with($c, 'magento/blank') || $c === 'blank'
            )
        );
    }

    /**
     * Returns the PSR-18 HTTP client registered during init().
     *
     * @throws LogicException If Bootstrap::init() has not been called
     */
    public static function getHttpClient(): ClientInterface
    {
        if (self::$httpClient === null) {
            throw new LogicException(
                'Comfino\Magento\Bootstrap not initialized. Call Bootstrap::init() during plugin bootstrap.'
            );
        }

        return self::$httpClient;
    }

    /**
     * Returns the PSR-17 request factory registered during init().
     *
     * @throws LogicException If Bootstrap::init() has not been called
     */
    public static function getRequestFactory(): RequestFactoryInterface
    {
        if (self::$requestFactory === null) {
            throw new LogicException(
                'Comfino\Magento\Bootstrap not initialized. Call Bootstrap::init() during plugin bootstrap.'
            );
        }

        return self::$requestFactory;
    }

    /**
     * Returns the PSR-17 stream factory registered during init().
     *
     * @throws LogicException If Bootstrap::init() has not been called
     */
    public static function getStreamFactory(): StreamFactoryInterface
    {
        if (self::$streamFactory === null) {
            throw new LogicException(
                'Comfino\Magento\Bootstrap not initialized. Call Bootstrap::init() during plugin bootstrap.'
            );
        }

        return self::$streamFactory;
    }

    /**
     * Returns the platform info provider registered during init().
     *
     * @throws LogicException If Bootstrap::init() has not been called
     */
    public static function getPlatformInfo(): PlatformInfoInterface
    {
        if (self::$platformInfo === null) {
            throw new LogicException(
                'Comfino\Magento\Bootstrap not initialized. Call Bootstrap::init() during plugin bootstrap.'
            );
        }

        return self::$platformInfo;
    }

    /**
     * Returns the language provider registered during init().
     *
     * @throws LogicException If Bootstrap::init() has not been called
     */
    public static function getLanguageProvider(): LanguageProviderInterface
    {
        if (self::$languageProvider === null) {
            throw new LogicException(
                'Comfino\Magento\Bootstrap not initialized. Call Bootstrap::init() during plugin bootstrap.'
            );
        }

        return self::$languageProvider;
    }

    /**
     * Returns the theme family rules registry registered during init().
     *
     * @throws LogicException If Bootstrap::init() has not been called
     */
    public static function getThemeFamilyRules(): ThemeFamilyRules
    {
        if (self::$themeFamilyRules === null) {
            throw new LogicException(
                'Comfino\Magento\Bootstrap not initialized. Call Bootstrap::init() during plugin bootstrap.'
            );
        }

        return self::$themeFamilyRules;
    }

    /**
     * Returns true if any element of $chain satisfies $predicate.
     *
     * @param string[] $chain
     * @param callable(string): bool $predicate
     */
    private static function matchAny(array $chain, callable $predicate): bool
    {
        foreach ($chain as $item) {
            if ($predicate($item)) {
                return true;
            }
        }

        return false;
    }
}

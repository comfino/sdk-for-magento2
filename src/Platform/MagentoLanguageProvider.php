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

use Comfino\Backend\Settings\LanguageProviderInterface;
use Magento\Framework\Locale\ResolverInterface;

/**
 * Magento 2 implementation of LanguageProviderInterface.
 *
 * Reads the current store locale from Magento's locale resolver and returns
 * a normalized ISO 639-1 language code.
 */
final class MagentoLanguageProvider implements LanguageProviderInterface
{
    public function __construct(private readonly ResolverInterface $localeResolver)
    {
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
}

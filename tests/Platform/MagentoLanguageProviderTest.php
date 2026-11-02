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

use Comfino\Backend\Settings\LanguageProviderInterface;
use Comfino\Magento\Platform\MagentoLanguageProvider;
use Magento\Framework\Locale\ResolverInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MagentoLanguageProviderTest extends TestCase
{
    private ResolverInterface&MockObject $localeResolver;
    private MagentoLanguageProvider $provider;

    protected function setUp(): void
    {
        $this->localeResolver = $this->createMock(ResolverInterface::class);
        $this->provider = new MagentoLanguageProvider($this->localeResolver);
    }

    public function testImplementsLanguageProviderInterface(): void
    {
        $this->assertInstanceOf(LanguageProviderInterface::class, $this->provider);
    }

    public function testGetLanguageReturnsFirstTwoCharsOfLocale(): void
    {
        $this->localeResolver->method('getLocale')->willReturn('pl_PL');

        $this->assertSame('pl', $this->provider->getLanguage());
    }

    public function testGetLanguageReturnsEnForEnUsLocale(): void
    {
        $this->localeResolver->method('getLocale')->willReturn('en_US');

        $this->assertSame('en', $this->provider->getLanguage());
    }

    public function testGetLanguageReturnsDe(): void
    {
        $this->localeResolver->method('getLocale')->willReturn('de_DE');

        $this->assertSame('de', $this->provider->getLanguage());
    }

    public function testGetLanguageHandlesBareLocale(): void
    {
        $this->localeResolver->method('getLocale')->willReturn('fr');

        $this->assertSame('fr', $this->provider->getLanguage());
    }
}

<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Cache
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Cache;

use Comfino\Magento\Cache\CacheItem;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Cache\ItemInterface;

final class CacheItemTest extends TestCase
{
    public function testGetKeyReturnsConstructorKey(): void
    {
        $this->assertSame('my_key', (new CacheItem('my_key', 'value', true))->getKey());
    }

    public function testGetReturnsConstructorValue(): void
    {
        $this->assertSame(['data' => 42], (new CacheItem('k', ['data' => 42], true))->get());
    }

    public function testIsHitTrueWhenConstructedAsHit(): void
    {
        $this->assertTrue((new CacheItem('k', 'v', true))->isHit());
    }

    public function testIsHitFalseWhenConstructedAsMiss(): void
    {
        $this->assertFalse((new CacheItem('k', null, false))->isHit());
    }

    public function testGetTtlIsNullByDefault(): void
    {
        $this->assertNull((new CacheItem('k', null, false))->getTtl());
    }

    public function testSetUpdatesValueAndReturnsStatic(): void
    {
        $item = new CacheItem('k', 'old', true);

        $this->assertSame($item, $item->set('new'));
        $this->assertSame('new', $item->get());
    }

    public function testExpiresAfterInt(): void
    {
        $item = new CacheItem('k', null, false);
        $item->expiresAfter(300);

        $this->assertSame(300, $item->getTtl());
    }

    public function testExpiresAfterNullClearsTtl(): void
    {
        $item = new CacheItem('k', null, false);
        $item->expiresAfter(60);
        $item->expiresAfter(null);

        $this->assertNull($item->getTtl());
    }

    public function testExpiresAfterDateInterval(): void
    {
        $item = new CacheItem('k', null, false);

        $item->expiresAfter(new DateInterval('PT1H30M45S')); // 1h 30m 45s = 5445s

        $this->assertSame(5445, $item->getTtl());
    }

    public function testExpiresAtFutureDateTimeSetsTtl(): void
    {
        $item = new CacheItem('k', null, false);
        $future = new DateTimeImmutable('+1 hour');

        $item->expiresAt($future);

        // TTL should be close to 3600 s (allow a few seconds of drift).
        $this->assertEqualsWithDelta(3600, $item->getTtl(), 5);
    }

    public function testExpiresAtNullClearsTtl(): void
    {
        $item = new CacheItem('k', null, false);
        $item->expiresAfter(120);
        $item->expiresAt(null);

        $this->assertNull($item->getTtl());
    }

    public function testExpiresAfterReturnsStatic(): void
    {
        $item = new CacheItem('k', null, false);

        $this->assertSame($item, $item->expiresAfter(60));
    }

    public function testExpiresAtReturnsStatic(): void
    {
        $item = new CacheItem('k', null, false);

        $this->assertSame($item, $item->expiresAt(null));
    }

    public function testImplementsSymfonyItemInterface(): void
    {
        $this->assertInstanceOf(ItemInterface::class, new CacheItem('k', null, false));
    }

    public function testGetTagsReturnsEmptyByDefault(): void
    {
        $this->assertSame([], (new CacheItem('k', null, false))->getTags());
    }

    public function testTagWithStringAddsSingleTag(): void
    {
        $item = new CacheItem('k', null, false);
        $item->tag('foo');

        $this->assertSame(['foo'], $item->getTags());
    }

    public function testTagWithArrayAddsMultipleTags(): void
    {
        $item = new CacheItem('k', null, false);
        $item->tag(['foo', 'bar']);

        $this->assertSame(['foo', 'bar'], $item->getTags());
    }

    public function testTagAccumulatesAcrossMultipleCalls(): void
    {
        $item = new CacheItem('k', null, false);
        $item->tag('foo')->tag('bar');

        $this->assertSame(['foo', 'bar'], $item->getTags());
    }

    public function testTagReturnsStatic(): void
    {
        $item = new CacheItem('k', null, false);

        $this->assertSame($item, $item->tag('x'));
    }

    public function testSetTagsReplacesPreviousTags(): void
    {
        $item = new CacheItem('k', null, false);
        $item->tag('old');
        $item->setTags(['new1', 'new2']);

        $this->assertSame(['new1', 'new2'], $item->getTags());
    }

    public function testSetTagsReturnsStatic(): void
    {
        $item = new CacheItem('k', null, false);

        $this->assertSame($item, $item->setTags(['x']));
    }

    public function testGetMetadataReturnsTagsKey(): void
    {
        $item = new CacheItem('k', null, false);

        $this->assertSame([ItemInterface::METADATA_TAGS => []], $item->getMetadata());
    }

    public function testGetMetadataReflectsTaggedItems(): void
    {
        $item = new CacheItem('k', null, false);
        $item->tag(['foo', 'bar']);

        $this->assertSame([ItemInterface::METADATA_TAGS => ['foo', 'bar']], $item->getMetadata());
    }
}

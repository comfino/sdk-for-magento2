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
use Comfino\Magento\Cache\MagentoCacheAdapter;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Cache\InvalidArgumentException;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class MagentoCacheAdapterTest extends TestCase
{
    private FrontendInterface&MockObject $cache;
    private SerializerInterface&MockObject $serializer;
    private MagentoCacheAdapter $adapter;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(FrontendInterface::class);
        $this->serializer = $this->createMock(SerializerInterface::class);
        $this->adapter = new MagentoCacheAdapter($this->cache, $this->serializer);
    }

    public function testImplementsTagAwareCacheInterface(): void
    {
        $this->assertInstanceOf(TagAwareCacheInterface::class, $this->adapter);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testGetItemReturnsMissWhenCacheReturnsFalse(): void
    {
        $this->cache->method('load')->with('comfino_foo')->willReturn(false);

        $item = $this->adapter->getItem('foo');

        $this->assertFalse($item->isHit());
        $this->assertNull($item->get());
        $this->assertSame('foo', $item->getKey());
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testGetItemReturnsHitWithDeserializedValue(): void
    {
        $this->cache->method('load')->with('comfino_foo')->willReturn('serialized');
        $this->serializer->method('unserialize')->with('serialized')->willReturn(['x' => 1]);

        $item = $this->adapter->getItem('foo');

        $this->assertTrue($item->isHit());
        $this->assertSame(['x' => 1], $item->get());
    }

    public function testGetItemsReturnsMappedArray(): void
    {
        $this->cache->method('load')->willReturnMap([['comfino_a', 'ser_a'], ['comfino_b', false]]);
        $this->serializer->method('unserialize')->willReturn('val_a');

        $items = $this->adapter->getItems(['a', 'b']);

        $this->assertArrayHasKey('a', $items);
        $this->assertArrayHasKey('b', $items);
        $this->assertTrue($items['a']->isHit());
        $this->assertFalse($items['b']->isHit());
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testHasItemReturnsTrueWhenCacheHit(): void
    {
        $this->cache->method('load')->with('comfino_k')->willReturn('data');
        $this->assertTrue($this->adapter->hasItem('k'));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testHasItemReturnsFalseOnMiss(): void
    {
        $this->cache->method('load')->with('comfino_k')->willReturn(false);
        $this->assertFalse($this->adapter->hasItem('k'));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testDeleteItemCallsRemoveWithPrefixedKey(): void
    {
        $this->cache->expects($this->once())
            ->method('remove')
            ->with('comfino_bar')
            ->willReturn(true);

        $this->assertTrue($this->adapter->deleteItem('bar'));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testDeleteItemsCallsRemoveForEachKey(): void
    {
        $this->cache->expects($this->exactly(2))
            ->method('remove')
            ->willReturn(true);

        $this->assertTrue($this->adapter->deleteItems(['k1', 'k2']));
    }

    public function testClearCallsCacheCleanWithComfinoTag(): void
    {
        $this->cache->expects($this->once())
            ->method('clean')
            ->with(\Zend_Cache::CLEANING_MODE_MATCHING_TAG, ['comfino'])
            ->willReturn(true);

        $this->adapter->clear();
    }

    public function testSavePersistsWithPrefixedKeyAndTag(): void
    {
        $item = new CacheItem('mykey', 'myvalue', true);
        $item->expiresAfter(60);

        $this->serializer->method('serialize')->with('myvalue')->willReturn('ser_val');
        $this->cache->expects($this->once())
            ->method('save')
            ->with('ser_val', 'comfino_mykey', ['comfino'], 60)
            ->willReturn(true);

        $this->assertTrue($this->adapter->save($item));
    }

    public function testSaveWithTagsMergesWithComfinoTag(): void
    {
        $item = new CacheItem('k', 'v', true);
        $item->setTags(['admin_product_types']);

        $this->serializer->method('serialize')->willReturn('ser');
        $this->cache->expects($this->once())
            ->method('save')
            ->with('ser', 'comfino_k', ['admin_product_types', 'comfino'], null)
            ->willReturn(true);

        $this->assertTrue($this->adapter->save($item));
    }

    public function testSaveDeferredDoesNotPersistImmediately(): void
    {
        $this->cache->expects($this->never())->method('save');

        $this->assertTrue($this->adapter->saveDeferred(new CacheItem('k', 'v', false)));
    }

    public function testCommitFlushesAllDeferredItems(): void
    {
        $item1 = new CacheItem('k1', 'v1', false);
        $item2 = new CacheItem('k2', 'v2', false);

        $this->adapter->saveDeferred($item1);
        $this->adapter->saveDeferred($item2);

        $this->serializer->method('serialize')->willReturn('ser');
        $this->cache->expects($this->exactly(2))->method('save')->willReturn(true);

        $this->assertTrue($this->adapter->commit());
    }

    public function testCommitAfterClearSavesNothingForDeferredRemovedByClear(): void
    {
        $this->adapter->saveDeferred(new CacheItem('k', 'v', false));

        $this->cache->method('clean')->willReturn(true);
        $this->adapter->clear();

        $this->cache->expects($this->never())->method('save');
        $this->adapter->commit();
    }

    public function testGetItemsWithEmptyArrayReturnsEmptyArray(): void
    {
        $this->cache->expects($this->never())->method('load');

        $this->assertSame([], $this->adapter->getItems([]));
    }

    public function testGetItemsWithSingleKeyReturnsSingleElement(): void
    {
        $this->cache->method('load')->with('comfino_x')->willReturn(false);

        $items = $this->adapter->getItems(['x']);

        $this->assertCount(1, $items);
        $this->assertArrayHasKey('x', $items);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testDeleteItemReturnsFalseWhenCacheRemoveFails(): void
    {
        $this->cache->method('remove')->with('comfino_gone')->willReturn(false);

        $this->assertFalse($this->adapter->deleteItem('gone'));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testDeleteItemsWithEmptyArrayReturnsTrueWithoutCallingRemove(): void
    {
        $this->cache->expects($this->never())->method('remove');

        $this->assertTrue($this->adapter->deleteItems([]));
    }

    public function testSaveReturnsFalseWhenCacheSaveFails(): void
    {
        $this->serializer->method('serialize')->willReturn('ser');
        $this->cache->method('save')->willReturn(false);

        $this->assertFalse($this->adapter->save(new CacheItem('k', 'v', true)));
    }

    public function testSaveDeferredOverwritesExistingDeferredItem(): void
    {
        $item1 = new CacheItem('k', 'first', false);
        $item2 = new CacheItem('k', 'second', false);

        $this->adapter->saveDeferred($item1);
        $this->adapter->saveDeferred($item2);

        $this->serializer->method('serialize')->willReturn('ser');
        $this->cache->expects($this->once())->method('save')->willReturn(true);

        $this->adapter->commit();
    }

    public function testCommitReturnsFalseWhenAnyDeferredSaveFails(): void
    {
        $item1 = new CacheItem('k1', 'v1', false);
        $item2 = new CacheItem('k2', 'v2', false);

        $this->adapter->saveDeferred($item1);
        $this->adapter->saveDeferred($item2);

        $this->serializer->method('serialize')->willReturn('ser');
        $this->cache->method('save')->willReturnOnConsecutiveCalls(true, false);

        $this->assertFalse($this->adapter->commit());
    }

    public function testSaveWithNullTtlPassesNullToCache(): void
    {
        $this->serializer->method('serialize')->willReturn('ser');
        $this->cache->expects($this->once())
            ->method('save')
            ->with('ser', 'comfino_k', ['comfino'], null)
            ->willReturn(true);

        $this->adapter->save(new CacheItem('k', 'v', true));
    }

    // --- Symfony CacheInterface (via TagAwareCacheInterface) tests ---

    public function testGetReturnsHitWithoutCallingCallback(): void
    {
        $this->cache->method('load')->with('comfino_mykey')->willReturn('serialized');
        $this->serializer->method('unserialize')->willReturn('cached_value');

        $callbackCalled = false;
        $result = $this->adapter->get('mykey', function () use (&$callbackCalled) {
            $callbackCalled = true;
            return 'computed';
        });

        $this->assertFalse($callbackCalled);
        $this->assertSame('cached_value', $result);
    }

    public function testGetCallsCallbackAndSavesOnMiss(): void
    {
        $this->cache->method('load')->with('comfino_newkey')->willReturn(false);
        $this->serializer->method('serialize')->with('computed_value')->willReturn('ser');
        $this->cache->expects($this->once())->method('save')->willReturn(true);

        $result = $this->adapter->get('newkey', function ($item) {
            return 'computed_value';
        });

        $this->assertSame('computed_value', $result);
    }

    public function testGetPopulatesMetadataOnHit(): void
    {
        $this->cache->method('load')->with('comfino_k')->willReturn('ser');
        $this->serializer->method('unserialize')->willReturn('val');

        $metadata = null;
        $this->adapter->get('k', fn () => null, null, $metadata);

        $this->assertIsArray($metadata);
        $this->assertArrayHasKey(ItemInterface::METADATA_TAGS, $metadata);
    }

    public function testDeleteDelegatesToDeleteItem(): void
    {
        $this->cache->expects($this->once())
            ->method('remove')
            ->with('comfino_mykey')
            ->willReturn(true);

        $this->assertTrue($this->adapter->delete('mykey'));
    }

    public function testInvalidateTagsCallsCacheCleanWithGivenTags(): void
    {
        $tags = ['admin_product_types', 'admin_widget_types'];

        $this->cache->expects($this->once())
            ->method('clean')
            ->with(\Zend_Cache::CLEANING_MODE_MATCHING_TAG, $tags)
            ->willReturn(true);

        $this->assertTrue($this->adapter->invalidateTags($tags));
    }

    public function testInvalidateTagsReturnsFalseWhenCacheCleanFails(): void
    {
        $this->cache->method('clean')->willReturn(false);

        $this->assertFalse($this->adapter->invalidateTags(['some_tag']));
    }
}

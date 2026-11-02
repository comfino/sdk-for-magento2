<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Cache
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Cache;

use Comfino\Backend\Queue\OutboundRequestQueueProcessor;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;
use Zend_Cache;

/**
 * Wraps Magento's FrontendInterface as a PSR-6 / Symfony TagAwareCacheInterface pool.
 */
class MagentoCacheAdapter implements CacheItemPoolInterface, TagAwareCacheInterface
{
    private const CACHE_TAG = 'comfino';

    /**
     * Tags that opt out of the bulk sweep tag ({@see CACHE_TAG}).
     *
     * Items tagged with any of these are saved with their own tag only. They survive the module cache flush and the
     * admin config-save eviction that cleans by the 'comfino' tag — expiring only via their TTL.
     *
     * @var string[]
     */
    private const PERSISTENT_TAGS = [OutboundRequestQueueProcessor::CACHE_TAG];

    /** @var array<string, CacheItemInterface> */
    private array $deferred = [];

    /**
     * @param FrontendInterface $cache Cache frontend provided by Magento
     */
    public function __construct(
        private readonly FrontendInterface $cache,
        private readonly SerializerInterface $serializer
    ) {
    }

    public function getItem($key): CacheItemInterface
    {
        $raw = $this->cache->load($this->prefix($key));
        $hit = $raw !== false;
        $value = $hit ? $this->serializer->unserialize($raw) : null;

        return new CacheItem($key, $value, $hit);
    }

    /**
     * @param string[] $keys
     *
     * @return iterable<string, CacheItemInterface>
     */
    public function getItems(array $keys = []): iterable
    {
        return array_combine($keys, array_map([$this, 'getItem'], $keys));
    }

    /**
     * Native param type intentionally omitted: psr/cache 1.0 (shipped by Magento 2.4.4/2.4.5) declares the untyped
     * hasItem($key), so a `string` hint here would be an illegal narrowing override under PHP 8.1. An untyped param
     * stays compatible with psr/cache 1, 2, and 3 alike.
     *
     * @param string $key
     */
    public function hasItem($key): bool
    {
        return $this->cache->load($this->prefix($key)) !== false;
    }

    public function clear(): bool
    {
        $this->deferred = [];

        return $this->cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_TAG, [self::CACHE_TAG]);
    }

    /**
     * Native param type intentionally omitted — see hasItem() for the psr/cache 1.0 compatibility rationale.
     *
     * @param string $key
     */
    public function deleteItem($key): bool
    {
        return $this->cache->remove($this->prefix($key));
    }

    /**
     * @param string[] $keys
     *
     * @throws InvalidArgumentException
     */
    public function deleteItems(array $keys): bool
    {
        foreach ($keys as $key) {
            $this->deleteItem($key);
        }

        return true;
    }

    public function save(CacheItemInterface $item): bool
    {
        /** @var CacheItem $item */
        $itemTags = $item->getTags();

        /* Items carrying a persistent tag (e.g., comfino_queue) must not receive the bulk sweep tag, so they survive
           module cache flush and admin config-save evictions. All other items get the sweep tag as usual. */
        $isPersistent = array_intersect($itemTags, self::PERSISTENT_TAGS) !== [];

        return $this->cache->save(
            $this->serializer->serialize($item->get()),
            $this->prefix($item->getKey()),
            $isPersistent ? $itemTags : array_merge($itemTags, [self::CACHE_TAG]),
            $item->getTtl()
        );
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        $this->deferred[$item->getKey()] = $item;

        return true;
    }

    public function commit(): bool
    {
        $result = true;

        foreach ($this->deferred as $item) {
            if (!$this->save($item)) {
                $result = false;
            }
        }

        $this->deferred = [];

        return $result;
    }

    // --- Symfony CacheInterface (required by TagAwareCacheInterface) ---

    /**
     * Fetches a value from the pool or computes it via callback on a cache miss.
     *
     * @param callable(ItemInterface, bool &): mixed $callback
     * @param-out array<string, mixed>|null $metadata
     *
     * @throws InvalidArgumentException
     */
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        /** @var ItemInterface $item */
        $item = $this->getItem($key);

        if ($item->isHit()) {
            $metadata = $item->getMetadata();

            return $item->get();
        }

        $shouldSave = true;
        $value = $callback($item, $shouldSave);

        if ($shouldSave) {
            $this->save($item->set($value));
        }

        return $value;
    }

    public function delete(string $key): bool
    {
        return $this->deleteItem($key);
    }

    // --- Symfony TagAwareCacheInterface ---

    public function invalidateTags(array $tags): bool
    {
        return $this->cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_TAG, $tags);
    }

    private function prefix(string $key): string
    {
        return "comfino_$key";
    }
}

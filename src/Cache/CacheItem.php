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

use DateInterval;
use DateTimeInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Minimal PSR-6 / Symfony Cache ItemInterface implementation for MagentoCacheAdapter.
 */
class CacheItem implements ItemInterface
{
    private ?int $ttl = null;
    /** @var string[] */
    private array $tags = [];

    /**
     * @param string $key Cache key (without prefix)
     * @param mixed $value Cached value, or null on a miss
     * @param bool $isHit Whether the item was found in cache
     */
    public function __construct(private readonly string $key, private mixed $value, private readonly bool $isHit)
    {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return $this->value;
    }

    public function isHit(): bool
    {
        return $this->isHit;
    }

    public function set(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function getTtl(): ?int
    {
        return $this->ttl;
    }

    /**
     * Native param type intentionally omitted: psr/cache 1.0 (shipped by Magento 2.4.4/2.4.5) declares the untyped
     * expiresAt($expiration), so a typed hint here would be an illegal narrowing override under PHP 8.1. Symfony's
     * ItemInterface does not redeclare this method, so the binding signature comes straight from psr/cache.
     *
     * @param ?DateTimeInterface $expiration
     */
    public function expiresAt($expiration): static
    {
        $this->ttl = $expiration !== null ? $expiration->getTimestamp() - time() : null;

        return $this;
    }

    /**
     * Native param type intentionally omitted — see expiresAt() for the psr/cache 1.0 compatibility rationale.
     *
     * @param DateInterval|int|null $time
     */
    public function expiresAfter($time): static
    {
        if ($time instanceof DateInterval) {
            $this->ttl = $time->days * 86400 + $time->h * 3600 + $time->i * 60 + $time->s;
        } else {
            $this->ttl = $time;
        }

        return $this;
    }

    public function tag($tags): static
    {
        $this->tags = array_merge($this->tags, (array) $tags);

        return $this;
    }

    /**
     * @return array<string, string[]>
     */
    public function getMetadata(): array
    {
        return [self::METADATA_TAGS => $this->tags];
    }

    /**
     * Replaces all tags on the item (used by CacheManager::set() via instanceof ItemInterface check).
     *
     * @param string[] $tags
     */
    public function setTags(array $tags): static
    {
        $this->tags = $tags;

        return $this;
    }

    /** @return string[] */
    public function getTags(): array
    {
        return $this->tags;
    }
}

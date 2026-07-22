<?php

/**
 * Stubs for Magento factory/generated classes that do not exist as real PHP source files.
 *
 * Magento's DI compiler generates *Factory classes at build time. They are never shipped as
 * source files, so a plain PHPUnit environment cannot autoload them. These minimal stubs
 * exist solely so PHPUnit's mock generator can create doubles without throwing
 * UnknownTypeException.
 */

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses

namespace Magento\Catalog\Model\ResourceModel\Category;

if (!class_exists(Collection::class, false)) {
    /** @implements \IteratorAggregate<int, object> */
    class Collection implements \IteratorAggregate
    {
        /** @var list<object> */
        private array $items = [];

        public function addFieldToFilter(string $field, mixed $condition): static
        {
            return $this;
        }

        public function addAttributeToFilter(string $attribute, mixed $condition = null): static
        {
            return $this;
        }

        /**
         * @param string|array<int, string> $attributes
         */
        public function addAttributeToSelect(string|array $attributes): static
        {
            return $this;
        }

        /**
         * @param list<object> $items
         */
        public function setTestItems(array $items): static
        {
            $this->items = $items;

            return $this;
        }

        /** @return \ArrayIterator<int, object> */
        public function getIterator(): \ArrayIterator
        {
            return new \ArrayIterator($this->items);
        }
    }
}

if (!class_exists(CollectionFactory::class, false)) {
    class CollectionFactory
    {
        public function create(): Collection
        {
            return new Collection();
        }
    }
}

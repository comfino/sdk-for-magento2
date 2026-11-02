<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Order
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Order;

use Comfino\Shop\Cart;
use Comfino\Shop\Order\AbstractCartBuilder;
use Comfino\Shop\Order\Cart\CartItem;
use Comfino\Shop\Order\Cart\Product;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order as MagentoOrder;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * Magento 2 implementation of AbstractCartBuilder.
 *
 * Converts Magento Quote/Order entities to ComfinoPay Cart DTOs by implementing the platform-specific extraction methods
 * required by AbstractCartBuilder. Also supports building a single-product Cart for the widget / product type filter
 * use case.
 */
class MagentoCartBuilder extends AbstractCartBuilder
{
    public function __construct(
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly CatalogHelper $catalogHelper,
        private readonly StoreManagerInterface $storeManager,
    ) {
    }

    /**
     * {@inheritDoc}
     *
     * Extracts cart items from a Magento Quote or Order.
     *
     * @param Quote|MagentoOrder $platformCart
     *
     * @return CartItem[]
     *
     * @throws LocalizedException
     */
    protected function extractCartItems(mixed $platformCart): array
    {
        $cartItems = [];

        foreach ($platformCart->getAllVisibleItems() as $item) {
            // $item is \Magento\Quote\Model\Quote\Item for Quote, \Magento\Sales\Model\Order\Item for Order.
            $product = $item->getProduct();

            $productName = $item->getName();

            /* When taxPercent is null, the product is VAT-free (taxRate = null); when it is 0, the rate is explicit
               0% VAT (taxRate = 0). In both cases net price equals gross price and tax value is 0. */
            $taxPercent = $item->getTaxPercent();
            $hasTax = ($taxPercent !== null && (float) $taxPercent > 0.0);
            $isVatFree = ($taxPercent === null);
            $grossPrice = $this->toMinorUnits($item->getPriceInclTax());
            $netPrice = $hasTax ? $this->toMinorUnits($item->getPrice()) : $grossPrice;
            $taxValue = $hasTax ? $grossPrice - $netPrice : 0;
            $taxRate = $isVatFree ? null : ($hasTax ? (int) $taxPercent : 0);
            $quantity = $platformCart instanceof Quote ? (int) $item->getQty() : (int) $item->getQtyOrdered();

            if ($product !== null) {
                $productId = (string) $product->getId();
                $categoryIds = array_map('intval', $product->getCategoryIds());
                $categoryNames = $this->resolveCategoryNames($categoryIds);
                $categories = !empty($categoryNames) ? implode('→', $categoryNames) : null;
                $ean = $product->getSku();
                $imageUrl = $this->getProductImageUrl($product);
            } else {
                // Product may be null for deleted products — degrade gracefully.
                $productId = null;
                $categoryIds = [];
                $categories = null;
                $ean = null;
                $imageUrl = null;
            }

            $cartItems[] = new CartItem(
                new Product(
                    $productName,
                    $grossPrice,
                    $productId,
                    $categories,
                    $ean,
                    $imageUrl,
                    $categoryIds,
                    $netPrice,
                    $taxRate,
                    $taxValue
                ),
                $quantity
            );
        }

        return $cartItems;
    }

    /**
     * {@inheritDoc}
     *
     * @param Quote|MagentoOrder $platformCart
     */
    protected function extractDeliveryCostGross(mixed $platformCart): int
    {
        if ($platformCart instanceof Quote) {
            return $this->toMinorUnits($platformCart->getShippingAddress()?->getShippingInclTax());
        }

        return $this->toMinorUnits($platformCart->getShippingInclTax());
    }

    /**
     * {@inheritDoc}
     *
     * Returns null only when delivery is free (gross = 0). When delivery carries no VAT (0% or VAT-free), returns the
     * gross cost so that the parent's tax-value computation yields 0 and the tax-rate computation yields null
     * (VAT-free semantics; override extractDeliveryTaxRate if explicit 0% needs to be signalled instead).
     *
     * @param Quote|MagentoOrder $platformCart
     */
    protected function extractDeliveryCostNet(mixed $platformCart): ?int
    {
        $deliveryCostGross = $this->extractDeliveryCostGross($platformCart);

        if ($deliveryCostGross === 0) {
            return null;
        }

        if ($platformCart instanceof Quote) {
            $shippingAddress = $platformCart->getShippingAddress();

            if ($shippingAddress !== null && (float) $shippingAddress->getShippingTaxAmount() > 0.0) {
                return $this->toMinorUnits($shippingAddress->getShippingAmount());
            }

            return $deliveryCostGross;
        }

        if ((float) $platformCart->getShippingTaxAmount() > 0.0) {
            return $this->toMinorUnits($platformCart->getShippingAmount());
        }

        return $deliveryCostGross;
    }

    /**
     * {@inheritDoc}
     *
     * @param Quote|MagentoOrder $platformCart
     */
    protected function extractCartTotalGross(mixed $platformCart): int
    {
        return $this->toMinorUnits($platformCart->getGrandTotal());
    }

    /**
     * {@inheritDoc}
     *
     * Builds a single-item Cart from a Magento product — used by the widget / product type filter.
     *
     * @param \Magento\Catalog\Model\Product $platformProduct
     *
     * @throws LocalizedException
     */
    protected function extractSingleProductData(mixed $platformProduct): Cart
    {
        $finalPrice = $platformProduct->getFinalPrice();

        $grossPrice = $this->toMinorUnits($this->catalogHelper->getTaxPrice($platformProduct, $finalPrice, true));
        $netPrice = $this->toMinorUnits($this->catalogHelper->getTaxPrice($platformProduct, $finalPrice, false));

        /* The catalog helper exposes gross vs. net price but cannot distinguish explicit 0% VAT from VAT-exempt;
           taxRate is therefore null whenever gross equals net, covering both no-VAT cases uniformly. */
        $hasTax = ($netPrice > 0 && $netPrice !== $grossPrice);
        $taxValue = $hasTax ? $grossPrice - $netPrice : 0;
        $taxRate = $hasTax ? (int) round(($grossPrice - $netPrice) / $netPrice * 100) : null;
        $netPrice = $hasTax ? $netPrice : $grossPrice;

        $categoryIds = array_map('intval', $platformProduct->getCategoryIds());
        $categoryNames = $this->resolveCategoryNames($categoryIds);
        $categories = !empty($categoryNames) ? implode('→', $categoryNames) : null;

        return new Cart(
            $grossPrice,
            $netPrice,
            $taxValue,
            0,
            null,
            null,
            null,
            [new CartItem(
                new Product(
                    $platformProduct->getName(),
                    $grossPrice,
                    (string) $platformProduct->getId(),
                    $categories,
                    $platformProduct->getSku(),
                    $this->getProductImageUrl($platformProduct),
                    $categoryIds,
                    $netPrice,
                    $taxRate,
                    $taxValue
                ),
                1
            )]
        );
    }

    /**
     * Converts a Magento decimal amount (float, numeric string or null) to integer minor units (e.g. grosz).
     *
     * Magento getters are documented as float but often return DB strings such as "5.0000", which round() rejects
     * under strict_types. The inner round() settles values with more than 2 decimals before scaling.
     */
    private function toMinorUnits(mixed $amount): int
    {
        return (int) round(round((float) $amount, 2) * 100);
    }

    /**
     * Returns a list of category names walking from the root of the catalog tree to the deepest assigned leaf, ordered
     * ancestor-first. Magento's product-to-category assignment usually only lists the leaf (e.g. "Laptopy"), so the
     * full breadcrumb is reconstructed by reading the deepest assigned category's `path` attribute (slash-separated
     * ancestor IDs) and resolving every node along the way to its display name.
     *
     * Inactive categories and the two top-level Magento bookkeeping nodes are skipped: the catalog root (level 0,
     * "Root Catalog") and the store root (level 1, typically "Default Category"). Neither represents a real
     * classification level — they're Magento's tree-wiring scaffolding, not customer-visible categories. Inactive
     * intermediate ancestors are dropped silently so a single hidden mid-tree node doesn't blank out the whole
     * breadcrumb.
     *
     * @param int[] $categoryIds Category IDs the product is directly assigned to
     *
     * @return string[] Names ordered root → leaf, ready for `implode('→', ...)`
     *
     * @throws LocalizedException
     */
    private function resolveCategoryNames(array $categoryIds): array
    {
        if (empty($categoryIds)) {
            return [];
        }

        // First pass: load assigned categories with their `path` so we can pick the deepest one.
        $assignedCollection = $this->categoryCollectionFactory->create();
        $assignedCollection->addFieldToFilter('entity_id', ['in' => $categoryIds]);
        $assignedCollection->addAttributeToFilter('is_active', 1);
        $assignedCollection->addAttributeToSelect(['name', 'path']);

        $deepestPath = null;
        $deepestDepth = -1;

        foreach ($assignedCollection as $cat) {
            $path = (string) $cat->getPath();

            if ($path === '') {
                continue;
            }

            $depth = substr_count($path, '/');

            if ($depth > $deepestDepth) {
                $deepestDepth = $depth;
                $deepestPath = $path;
            }
        }

        if ($deepestPath === null) {
            return [];
        }

        /* Second pass: load all ancestors (and the leaf itself) along the deepest path so we can build the name chain
           in tree order. Skip Magento's bookkeeping nodes (level 0 root catalog and level 1 store root); fetch `level`
           to filter them out without hardcoding entity IDs (multi-store installs use different store-root IDs). */
        $pathIds = array_values(array_unique(array_map('intval', explode('/', $deepestPath))));

        $pathCollection = $this->categoryCollectionFactory->create();
        $pathCollection->addFieldToFilter('entity_id', ['in' => $pathIds]);
        $pathCollection->addAttributeToFilter('is_active', 1);
        $pathCollection->addAttributeToFilter('level', ['gt' => 1]);
        $pathCollection->addAttributeToSelect('name');

        $namesById = [];

        foreach ($pathCollection as $cat) {
            $namesById[(int) $cat->getId()] = (string) $cat->getName();
        }

        // Preserve tree order (root → leaf) and silently drop inactive intermediate nodes.
        $names = [];

        foreach ($pathIds as $id) {
            if (isset($namesById[$id]) && $namesById[$id] !== '') {
                $names[] = $namesById[$id];
            }
        }

        return $names;
    }

    /**
     * Returns the full URL of the product's main image, or null if no image is set.
     */
    private function getProductImageUrl(\Magento\Catalog\Model\Product $product): ?string
    {
        $image = $product->getImage();

        if (empty($image) || $image === 'no_selection') {
            return null;
        }

        try {
            $mediaUrl = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        } catch (Throwable) {
            return null;
        }

        return rtrim($mediaUrl, '/') . '/catalog/product' . $image;
    }
}

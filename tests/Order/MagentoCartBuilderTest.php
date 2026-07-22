<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Order
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Order;

use Comfino\Magento\Order\MagentoCartBuilder;
use Comfino\Shop\Cart;
use Comfino\Shop\Order\AbstractCartBuilder;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\Collection as CategoryCollection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address as QuoteAddress;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Sales\Model\Order as MagentoOrder;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MagentoCartBuilderTest extends TestCase
{
    private CategoryCollectionFactory&MockObject $categoryCollectionFactory;
    private CatalogHelper&MockObject $catalogHelper;
    private StoreManagerInterface&MockObject $storeManager;
    private MagentoCartBuilder $builder;

    protected function setUp(): void
    {
        $this->categoryCollectionFactory = $this->createMock(CategoryCollectionFactory::class);
        $this->catalogHelper = $this->createMock(CatalogHelper::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $this->builder = new MagentoCartBuilder(
            $this->categoryCollectionFactory,
            $this->catalogHelper,
            $this->storeManager
        );
    }

    /**
     * Creates a Quote mock with addMethods for magic @method fields.
     *
     * @return Quote&MockObject
     */
    private function mockQuote(): Quote&MockObject
    {
        return $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->addMethods(['getGrandTotal'])
            ->onlyMethods(['getAllVisibleItems', 'getShippingAddress'])
            ->getMock();
    }

    /**
     * Creates a QuoteAddress mock with addMethods for magic @method fields.
     *
     * @return QuoteAddress&MockObject
     */
    private function mockQuoteAddress(): QuoteAddress&MockObject
    {
        return $this->getMockBuilder(QuoteAddress::class)
            ->disableOriginalConstructor()
            ->addMethods(['getShippingInclTax', 'getShippingTaxAmount', 'getShippingAmount'])
            ->getMock();
    }

    /**
     * Creates a QuoteItem mock with addMethods for magic @method fields.
     *
     * @return QuoteItem&MockObject
     */
    private function mockQuoteItem(): QuoteItem&MockObject
    {
        return $this->getMockBuilder(QuoteItem::class)
            ->disableOriginalConstructor()
            ->addMethods(['getTaxPercent', 'getPriceInclTax'])
            ->onlyMethods(['getProduct', 'getQty', 'getPrice', 'getName'])
            ->getMock();
    }

    public function testMagentoCartBuilderExtendsAbstractCartBuilder(): void
    {
        $this->assertInstanceOf(AbstractCartBuilder::class, $this->builder);
    }

    public function testMagentoCartBuilderHasRequiredExtractionMethods(): void
    {
        $methods = [
            'extractCartItems',
            'extractDeliveryCostGross',
            'extractDeliveryCostNet',
            'extractDeliveryTaxRate',
            'extractDeliveryTaxValue',
            'extractCartTotalGross',
            'extractSingleProductData',
        ];

        foreach ($methods as $method) {
            $this->assertTrue(method_exists(MagentoCartBuilder::class, $method), "Method {$method} not found");
        }
    }

    public function testExtractionMethodsAreProtected(): void
    {
        $reflection = new \ReflectionClass(MagentoCartBuilder::class);

        $this->assertTrue($reflection->getMethod('extractCartItems')->isProtected());
        $this->assertTrue($reflection->getMethod('extractDeliveryCostGross')->isProtected());
    }

    public function testMagentoCartBuilderHasPrivateHelperMethods(): void
    {
        $reflection = new \ReflectionClass(MagentoCartBuilder::class);

        $this->assertTrue($reflection->hasMethod('resolveCategoryNames'));
        $this->assertTrue($reflection->hasMethod('getProductImageUrl'));
    }

    public function testBuildCartFromEmptyOrderReturnsZeroTotals(): void
    {
        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([]);
        $order->method('getGrandTotal')->willReturn(0.0);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertInstanceOf(Cart::class, $cart);
        $this->assertSame(0, $cart->getTotalValue());
        $this->assertSame([], $cart->getCartItems());
    }

    public function testBuildCartFromOrderWithDeliveryCost(): void
    {
        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([]);
        $order->method('getGrandTotal')->willReturn(100.00);
        $order->method('getShippingInclTax')->willReturn(12.30);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertSame(10000, $cart->getTotalValue());
        $this->assertSame(1230, $cart->getDeliveryCost());
    }

    public function testBuildCartFromOrderWithDeliveryTax(): void
    {
        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([]);
        $order->method('getGrandTotal')->willReturn(0.0);
        $order->method('getShippingInclTax')->willReturn(12.30);
        $order->method('getShippingTaxAmount')->willReturn(2.30);
        $order->method('getShippingAmount')->willReturn(10.00);

        $cart = $this->builder->buildCart($order);

        $this->assertSame(1230, $cart->getDeliveryCost());
        $this->assertSame(1000, $cart->getDeliveryNetCost());
        $this->assertSame(230, $cart->getDeliveryTaxValue());
        $this->assertSame(23, $cart->getDeliveryTaxRate());
    }

    public function testBuildCartFromQuoteWithShippingAddress(): void
    {
        $shippingAddress = $this->mockQuoteAddress();
        $shippingAddress->method('getShippingInclTax')->willReturn(9.99);
        $shippingAddress->method('getShippingTaxAmount')->willReturn(0.0);

        $quote = $this->mockQuote();
        $quote->method('getAllVisibleItems')->willReturn([]);
        $quote->method('getGrandTotal')->willReturn(49.99);
        $quote->method('getShippingAddress')->willReturn($shippingAddress);

        $cart = $this->builder->buildCart($quote);

        $this->assertSame(4999, $cart->getTotalValue());
        $this->assertSame(999, $cart->getDeliveryCost());
        $this->assertSame(999, $cart->getDeliveryNetCost());
    }

    public function testBuildCartFromQuoteWithNullShippingAddress(): void
    {
        $quote = $this->mockQuote();
        $quote->method('getAllVisibleItems')->willReturn([]);
        $quote->method('getGrandTotal')->willReturn(20.00);
        $quote->method('getShippingAddress')->willReturn(null);

        $cart = $this->builder->buildCart($quote);

        $this->assertSame(2000, $cart->getTotalValue());
        $this->assertSame(0, $cart->getDeliveryCost());
    }

    public function testBuildCartFromOrderItemWithNullProduct(): void
    {
        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn(null);
        $item->method('getTaxPercent')->willReturn(0.0);
        $item->method('getName')->willReturn('Deleted Product');
        $item->method('getPriceInclTax')->willReturn(10.00);
        $item->method('getPrice')->willReturn(10.00);
        $item->method('getQtyOrdered')->willReturn(2.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(20.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertCount(1, $cart->getCartItems());
        $cartItem = $cart->getCartItems()[0];
        $this->assertSame('Deleted Product', $cartItem->getProduct()->getName());
        $this->assertSame(1000, $cartItem->getProduct()->getPrice());
        $this->assertSame(2, $cartItem->getQuantity());
        $this->assertNull($cartItem->getProduct()->getId());
    }

    public function testBuildCartFromOrderItemWithProductNoCategories(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(42);
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getSku')->willReturn('SKU-001');
        $product->method('getImage')->willReturn('no_selection');

        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn($product);
        $item->method('getTaxPercent')->willReturn(23.0);
        $item->method('getName')->willReturn('Test Product');
        $item->method('getPriceInclTax')->willReturn(12.30);
        $item->method('getPrice')->willReturn(10.00);
        $item->method('getQtyOrdered')->willReturn(1.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(12.30);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertCount(1, $cart->getCartItems());
        $cartItem = $cart->getCartItems()[0];
        $this->assertSame('Test Product', $cartItem->getProduct()->getName());
        $this->assertSame(1230, $cartItem->getProduct()->getPrice());
        $this->assertSame(1000, $cartItem->getProduct()->getNetPrice());
        $this->assertSame(230, $cartItem->getProduct()->getTaxValue());
        $this->assertSame(23, $cartItem->getProduct()->getTaxRate());
        $this->assertSame('42', $cartItem->getProduct()->getId());
        $this->assertSame('SKU-001', $cartItem->getProduct()->getEan());
        $this->assertNull($cartItem->getProduct()->getPhotoUrl());
    }

    public function testBuildCartFromQuoteItemWithProductNoCategories(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(7);
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getSku')->willReturn('PROD-007');
        $product->method('getImage')->willReturn('');

        $item = $this->mockQuoteItem();
        $item->method('getProduct')->willReturn($product);
        $item->method('getTaxPercent')->willReturn(0.0);
        $item->method('getName')->willReturn('Quote Item');
        $item->method('getPriceInclTax')->willReturn(5.00);
        $item->method('getPrice')->willReturn(5.00);
        $item->method('getQty')->willReturn(3.0);

        $shippingAddress = $this->mockQuoteAddress();
        $shippingAddress->method('getShippingInclTax')->willReturn(0.0);
        $shippingAddress->method('getShippingTaxAmount')->willReturn(0.0);

        $quote = $this->mockQuote();
        $quote->method('getAllVisibleItems')->willReturn([$item]);
        $quote->method('getGrandTotal')->willReturn(15.00);
        $quote->method('getShippingAddress')->willReturn($shippingAddress);

        $cart = $this->builder->buildCart($quote);

        $this->assertCount(1, $cart->getCartItems());
        $cartItem = $cart->getCartItems()[0];
        $this->assertSame(3, $cartItem->getQuantity());
        $this->assertSame(500, $cartItem->getProduct()->getPrice());
        $this->assertSame(500, $cartItem->getProduct()->getNetPrice());
    }

    public function testBuildCartAppliesPriceModifier(): void
    {
        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([]);
        $order->method('getGrandTotal')->willReturn(100.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order, 500);

        $this->assertSame(10500, $cart->getTotalValue());
    }

    public function testDeliveryTaxRateIsNullWhenNoDeliveryTax(): void
    {
        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([]);
        $order->method('getGrandTotal')->willReturn(0.0);
        $order->method('getShippingInclTax')->willReturn(10.00);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertNull($cart->getDeliveryTaxRate());
        $this->assertSame(0, $cart->getDeliveryTaxValue());
        $this->assertSame(1000, $cart->getDeliveryNetCost());
    }

    public function testBuildCartItemVatFreeWhenTaxPercentIsNull(): void
    {
        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn(null);
        $item->method('getTaxPercent')->willReturn(null);
        $item->method('getName')->willReturn('VAT-free Product');
        $item->method('getPriceInclTax')->willReturn(25.00);
        $item->method('getPrice')->willReturn(25.00);
        $item->method('getQtyOrdered')->willReturn(1.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(25.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $cartItem = $cart->getCartItems()[0];
        $this->assertNull($cartItem->getProduct()->getTaxRate());
        $this->assertSame(2500, $cartItem->getProduct()->getPrice());
        $this->assertSame(2500, $cartItem->getProduct()->getNetPrice());
        $this->assertSame(0, $cartItem->getProduct()->getTaxValue());
    }

    public function testBuildCartFromQuoteWithShippingAddressHavingTax(): void
    {
        $shippingAddress = $this->mockQuoteAddress();
        $shippingAddress->method('getShippingInclTax')->willReturn(12.30);
        $shippingAddress->method('getShippingTaxAmount')->willReturn(2.30);
        $shippingAddress->method('getShippingAmount')->willReturn(10.00);

        $quote = $this->mockQuote();
        $quote->method('getAllVisibleItems')->willReturn([]);
        $quote->method('getGrandTotal')->willReturn(12.30);
        $quote->method('getShippingAddress')->willReturn($shippingAddress);

        $cart = $this->builder->buildCart($quote);

        $this->assertSame(1230, $cart->getDeliveryCost());
        $this->assertSame(1000, $cart->getDeliveryNetCost());
        $this->assertSame(230, $cart->getDeliveryTaxValue());
    }

    public function testGetProductImageUrlReturnsFullUrlWhenImageIsSet(): void
    {
        $store = new class {
            public function getBaseUrl(string $type = ''): string
            {
                return 'https://example.com/pub/media/';
            }
        };

        $this->storeManager->method('getStore')->willReturn($store);

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(99);
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getSku')->willReturn('IMG-001');
        $product->method('getImage')->willReturn('/p/r/product.jpg');

        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn($product);
        $item->method('getTaxPercent')->willReturn(0.0);
        $item->method('getName')->willReturn('Image Product');
        $item->method('getPriceInclTax')->willReturn(10.00);
        $item->method('getPrice')->willReturn(10.00);
        $item->method('getQtyOrdered')->willReturn(1.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(10.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertSame(
            'https://example.com/pub/media/catalog/product/p/r/product.jpg',
            $cart->getCartItems()[0]->getProduct()->getPhotoUrl()
        );
    }

    public function testGetProductImageUrlReturnsNullWhenStoreThrows(): void
    {
        $this->storeManager->method('getStore')->willThrowException(new \RuntimeException('store unavailable'));

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(10);
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getSku')->willReturn('SKU-THROW');
        $product->method('getImage')->willReturn('/x/y/img.jpg');

        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn($product);
        $item->method('getTaxPercent')->willReturn(0.0);
        $item->method('getName')->willReturn('Throw Product');
        $item->method('getPriceInclTax')->willReturn(5.00);
        $item->method('getPrice')->willReturn(5.00);
        $item->method('getQtyOrdered')->willReturn(1.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(5.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertNull($cart->getCartItems()[0]->getProduct()->getPhotoUrl());
    }

    public function testResolveCategoryNamesBuildsHierarchyFromPath(): void
    {
        $assignedCat = new class {
            public function getPath(): string
            {
                return '1/2/5';
            }
        };

        $pathCat = new class {
            public function getId(): int
            {
                return 5;
            }

            public function getName(): string
            {
                return 'Electronics';
            }
        };

        $assignedCollection = (new CategoryCollection())->setTestItems([$assignedCat]);
        $pathCollection = (new CategoryCollection())->setTestItems([$pathCat]);

        $this->categoryCollectionFactory->method('create')
            ->willReturnOnConsecutiveCalls($assignedCollection, $pathCollection);

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(7);
        $product->method('getCategoryIds')->willReturn([5]);
        $product->method('getSku')->willReturn('SKU-CAT');
        $product->method('getImage')->willReturn('no_selection');

        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn($product);
        $item->method('getTaxPercent')->willReturn(0.0);
        $item->method('getName')->willReturn('Category Product');
        $item->method('getPriceInclTax')->willReturn(10.00);
        $item->method('getPrice')->willReturn(10.00);
        $item->method('getQtyOrdered')->willReturn(1.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(10.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertSame('Electronics', $cart->getCartItems()[0]->getProduct()->getCategory());
    }

    public function testResolveCategoryNamesReturnsNullWhenAllCategoriesInactive(): void
    {
        // All assigned categories are inactive — deepestPath stays null → categories = null.
        $assignedCollection = new CategoryCollection();
        // Empty collection: no active categories found.

        $this->categoryCollectionFactory->method('create')->willReturn($assignedCollection);

        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(8);
        $product->method('getCategoryIds')->willReturn([99]);
        $product->method('getSku')->willReturn('SKU-INACTIVE');
        $product->method('getImage')->willReturn('no_selection');

        $item = $this->createMock(OrderItem::class);
        $item->method('getProduct')->willReturn($product);
        $item->method('getTaxPercent')->willReturn(0.0);
        $item->method('getName')->willReturn('Inactive Category Product');
        $item->method('getPriceInclTax')->willReturn(10.00);
        $item->method('getPrice')->willReturn(10.00);
        $item->method('getQtyOrdered')->willReturn(1.0);

        $order = $this->createMock(MagentoOrder::class);
        $order->method('getAllVisibleItems')->willReturn([$item]);
        $order->method('getGrandTotal')->willReturn(10.00);
        $order->method('getShippingInclTax')->willReturn(null);
        $order->method('getShippingTaxAmount')->willReturn(0.0);

        $cart = $this->builder->buildCart($order);

        $this->assertNull($cart->getCartItems()[0]->getProduct()->getCategory());
    }

    public function testBuildCartFromSingleProductWithTax(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('getFinalPrice')->willReturn(10.00);
        $product->method('getName')->willReturn('Widget');
        $product->method('getId')->willReturn(1);
        $product->method('getSku')->willReturn('WGT-001');
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getImage')->willReturn('no_selection');

        $this->catalogHelper->method('getTaxPrice')
            ->willReturnCallback(static function (mixed $prod, float $price, bool $includeTax): float {
                return $includeTax ? 12.30 : 10.00;
            });

        $cart = $this->builder->buildCartFromSingleProduct($product);

        $this->assertInstanceOf(Cart::class, $cart);
        $this->assertSame(1230, $cart->getTotalValue());
        $this->assertCount(1, $cart->getCartItems());

        $cartItem = $cart->getCartItems()[0];
        $this->assertSame(1230, $cartItem->getProduct()->getPrice());
        $this->assertSame(1000, $cartItem->getProduct()->getNetPrice());
        $this->assertSame(230, $cartItem->getProduct()->getTaxValue());
        $this->assertSame(23, $cartItem->getProduct()->getTaxRate());
        $this->assertSame('Widget', $cartItem->getProduct()->getName());
        $this->assertSame('1', $cartItem->getProduct()->getId());
        $this->assertSame('WGT-001', $cartItem->getProduct()->getEan());
        $this->assertSame(1, $cartItem->getQuantity());
    }

    public function testBuildCartFromSingleProductWithNoTax(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('getFinalPrice')->willReturn(10.00);
        $product->method('getName')->willReturn('Tax-Free Widget');
        $product->method('getId')->willReturn(2);
        $product->method('getSku')->willReturn('TFW-002');
        $product->method('getCategoryIds')->willReturn([]);
        $product->method('getImage')->willReturn('no_selection');

        $this->catalogHelper->method('getTaxPrice')->willReturn(10.00);

        $cart = $this->builder->buildCartFromSingleProduct($product);

        $cartItem = $cart->getCartItems()[0];
        $this->assertSame(1000, $cartItem->getProduct()->getPrice());
        $this->assertSame(1000, $cartItem->getProduct()->getNetPrice());
        $this->assertSame(0, $cartItem->getProduct()->getTaxValue());
        $this->assertNull($cartItem->getProduct()->getTaxRate());
    }

    public function testBuildCartFromSingleProductWithCategories(): void
    {
        $assignedCat = new class {
            public function getPath(): string
            {
                return '1/2/10';
            }
        };

        $pathCat = new class {
            public function getId(): int
            {
                return 10;
            }

            public function getName(): string
            {
                return 'Computers';
            }
        };

        $assignedCollection = (new CategoryCollection())->setTestItems([$assignedCat]);
        $pathCollection = (new CategoryCollection())->setTestItems([$pathCat]);

        $this->categoryCollectionFactory->method('create')
            ->willReturnOnConsecutiveCalls($assignedCollection, $pathCollection);

        $product = $this->createMock(Product::class);
        $product->method('getFinalPrice')->willReturn(50.00);
        $product->method('getName')->willReturn('Laptop');
        $product->method('getId')->willReturn(42);
        $product->method('getSku')->willReturn('LAP-042');
        $product->method('getCategoryIds')->willReturn([10]);
        $product->method('getImage')->willReturn('no_selection');

        $this->catalogHelper->method('getTaxPrice')
            ->willReturnCallback(static function (mixed $prod, float $price, bool $includeTax): float {
                return $includeTax ? 61.50 : 50.00;
            });

        $cart = $this->builder->buildCartFromSingleProduct($product);

        $cartItem = $cart->getCartItems()[0];
        $this->assertSame('Computers', $cartItem->getProduct()->getCategory());
        $this->assertSame(6150, $cartItem->getProduct()->getPrice());
    }
}

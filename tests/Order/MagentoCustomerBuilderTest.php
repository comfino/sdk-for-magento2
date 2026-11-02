<?php

/**
 * ComfinoPay PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the ComfinoPay PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Tests\Order
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 by ComfinoPay sp. z o.o.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Tests\Order;

use Comfino\Magento\Order\MagentoCustomerBuilder;
use Comfino\Shop\Order\Customer;
use Magento\Sales\Model\Order as MagentoOrder;
use Magento\Sales\Model\Order\Address as OrderAddress;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MagentoCustomerBuilderTest extends TestCase
{
    private MagentoOrder&MockObject $order;
    private OrderAddress&MockObject $billingAddress;
    private OrderAddress&MockObject $shippingAddress;
    private MagentoCustomerBuilder $builder;

    protected function setUp(): void
    {
        $this->order = $this->createMock(MagentoOrder::class);
        $this->billingAddress = $this->createMock(OrderAddress::class);
        $this->shippingAddress = $this->createMock(OrderAddress::class);

        $this->builder = new MagentoCustomerBuilder();
    }

    public function testBuildCustomerWithCompleteAddresses(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('john@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('123456789');
        $this->billingAddress->method('getVatId')->willReturn('PL1234567890');
        $this->billingAddress->method('getStreet')->willReturn(['ul. Kwiatowa 15']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getTelephone')->willReturn('987654321');
        $this->shippingAddress->method('getFirstname')->willReturn('');
        $this->shippingAddress->method('getLastname')->willReturn('');
        $this->shippingAddress->method('getStreet')->willReturn(['ul. Różana 20A']);
        $this->shippingAddress->method('getPostcode')->willReturn('00-002');
        $this->shippingAddress->method('getCity')->willReturn('Warsaw');
        $this->shippingAddress->method('getCountryId')->willReturn('PL');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);

        $this->assertSame('John', $customer->getFirstName());
        $this->assertSame('Doe', $customer->getLastName());
        $this->assertSame('john@example.com', $customer->getEmail());
        $this->assertSame('987654321', $customer->getPhoneNumber());
        $this->assertSame('PL1234567890', $customer->getTaxId());
        $this->assertSame('192.168.1.1', $customer->getIp());
        $this->assertTrue($customer->isLogged());
        $this->assertTrue($customer->isRegular());
    }

    public function testBuildCustomerWithVirtualOrder(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn(null);
        $this->order->method('getCustomerEmail')->willReturn('jane@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('Jane');
        $this->billingAddress->method('getLastname')->willReturn('Smith');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['ul. Nowa 5']);
        $this->billingAddress->method('getPostcode')->willReturn('00-003');
        $this->billingAddress->method('getCity')->willReturn('Krakow');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $customer = $this->builder->buildCustomer($this->order, '10.0.0.1', false, false);

        $this->assertSame('Jane', $customer->getFirstName());
        $this->assertSame('Smith', $customer->getLastName());
        $this->assertSame('jane@example.com', $customer->getEmail());
        $this->assertSame('', $customer->getPhoneNumber());
    }

    public function testBuildCustomerWithNameFallbackToShipping(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('');
        $this->billingAddress->method('getLastname')->willReturn('');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['Street 1']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('City');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getFirstname')->willReturn('Alice');
        $this->shippingAddress->method('getLastname')->willReturn('Johnson');
        $this->shippingAddress->method('getTelephone')->willReturn('555666777');
        $this->shippingAddress->method('getStreet')->willReturn(['Street 2']);
        $this->shippingAddress->method('getPostcode')->willReturn('00-002');
        $this->shippingAddress->method('getCity')->willReturn('City2');
        $this->shippingAddress->method('getCountryId')->willReturn('US');

        $customer = $this->builder->buildCustomer($this->order, '127.0.0.1', true, true);

        $this->assertSame('Alice', $customer->getFirstName());
        $this->assertSame('Johnson', $customer->getLastName());
    }

    public function testBuildCustomerWithNullAddresses(): void
    {
        $this->order->method('getBillingAddress')->willReturn(null);
        $this->order->method('getShippingAddress')->willReturn(null);
        $this->order->method('getCustomerEmail')->willReturn('missing@example.com');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', false, false);

        $this->assertSame('', $customer->getFirstName());
        $this->assertSame('', $customer->getLastName());
        $this->assertSame('missing@example.com', $customer->getEmail());
        $this->assertNull($customer->getAddress());
    }

    public function testBuildCustomerParsesStreetAddress(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('123456789');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['ul. Kwiatowa 15A']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getPostcode')->willReturn(null);
        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);
        $address = $customer->getAddress();

        $this->assertNotNull($address);
        $this->assertSame('ul. Kwiatowa', $address->getStreet());
        $this->assertSame('15A', $address->getBuildingNumber());
        $this->assertNull($address->getApartmentNumber());
    }

    public function testBuildCustomerWithMultilineStreetAddress(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['ul. Main Street 42', 'Apt 5B']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getPostcode')->willReturn(null);
        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);
        $address = $customer->getAddress();

        $this->assertNotNull($address);
        $this->assertSame('ul. Main Street', $address->getStreet());
        $this->assertSame('42', $address->getBuildingNumber());
        $this->assertSame('Apt 5B', $address->getApartmentNumber());
    }

    public function testBuildCustomerNormalizesPhoneNumber(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('+48 (123) 456-7890');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['Street 1']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);

        $this->assertSame('+481234567890', $customer->getPhoneNumber());
    }

    public function testBuildCustomerValidatesTaxId(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('PL-12345678');
        $this->billingAddress->method('getStreet')->willReturn(['Street 1']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);

        $this->assertSame('PL12345678', $customer->getTaxId());
    }

    public function testBuildCustomerRejectsInvalidTaxId(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('INVALID');
        $this->billingAddress->method('getStreet')->willReturn(['Street 1']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);

        $this->assertNull($customer->getTaxId());
    }

    public function testBuildCustomerDefaultsCountryToPL(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John');
        $this->billingAddress->method('getLastname')->willReturn('Doe');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['Street 1']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('');

        $this->shippingAddress->method('getPostcode')->willReturn(null);
        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);
        $address = $customer->getAddress();

        $this->assertNotNull($address);
        $this->assertSame('PL', $address->getCountryCode());
    }

    public function testBuildCustomerParsesFullNameWhenLastNameEmpty(): void
    {
        $this->order->method('getBillingAddress')->willReturn($this->billingAddress);
        $this->order->method('getShippingAddress')->willReturn($this->shippingAddress);
        $this->order->method('getCustomerEmail')->willReturn('test@example.com');

        $this->billingAddress->method('getFirstname')->willReturn('John Michael');
        $this->billingAddress->method('getLastname')->willReturn('');
        $this->billingAddress->method('getTelephone')->willReturn('');
        $this->billingAddress->method('getVatId')->willReturn('');
        $this->billingAddress->method('getStreet')->willReturn(['Street 1']);
        $this->billingAddress->method('getPostcode')->willReturn('00-001');
        $this->billingAddress->method('getCity')->willReturn('Warsaw');
        $this->billingAddress->method('getCountryId')->willReturn('PL');

        $this->shippingAddress->method('getPostcode')->willReturn(null);
        $this->shippingAddress->method('getTelephone')->willReturn('');

        $customer = $this->builder->buildCustomer($this->order, '192.168.1.1', true, true);

        $this->assertSame('John', $customer->getFirstName());
        $this->assertSame('Michael', $customer->getLastName());
    }
}

<?php

/**
 * Comfino PHP SDK adapter for Magento 2
 *
 * Magento 2 adapter layer that wires Magento native services into the Comfino PHP SDK's PSR interfaces.
 *
 * @package Comfino\Magento\Order
 * @author Artur Kozubski <a.kozubski@artkosoft.pl>
 * @copyright Copyright (c) 2026 Comfino by Comperia.pl S.A.
 * @license https://opensource.org/licenses/BSD-3-Clause BSD 3-Clause License
 * @link https://github.com/comfino/sdk-for-magento2
 */

declare(strict_types=1);

namespace Comfino\Magento\Order;

use Comfino\Shop\Order\AbstractCustomerBuilder;
use Comfino\Shop\Order\Customer\ShippingAddressData;
use Magento\Sales\Model\Order as MagentoOrder;

/**
 * Magento 2 implementation of AbstractCustomerBuilder.
 *
 * Extracts customer data from a Magento Order entity and maps it to a Comfino Customer DTO. Handles address fallback
 * logic for virtual orders and name resolution from billing/shipping addresses.
 */
class MagentoCustomerBuilder extends AbstractCustomerBuilder
{
    /**
     * {@inheritDoc}
     *
     * Falls back to shipping firstname/lastname when billing has no firstname.
     *
     * @param MagentoOrder $platformOrder
     */
    protected function extractFirstName(mixed $platformOrder): string
    {
        $billingFirst = trim($platformOrder->getBillingAddress()?->getFirstname() ?? '');

        if ($billingFirst !== '') {
            return $billingFirst;
        }

        return trim($platformOrder->getShippingAddress()?->getFirstname() ?? '');
    }

    /**
     * {@inheritDoc}
     *
     * Returns the last name from the same address as the resolved first name: billing when billing has a firstname,
     * shipping otherwise.
     *
     * @param MagentoOrder $platformOrder
     */
    protected function extractLastName(mixed $platformOrder): string
    {
        if (!empty(trim($platformOrder->getBillingAddress()?->getFirstname() ?? ''))) {
            return trim($platformOrder->getBillingAddress()?->getLastname() ?? '');
        }

        return trim($platformOrder->getShippingAddress()?->getLastname() ?? '');
    }

    /**
     * {@inheritDoc}
     *
     * @param MagentoOrder $platformOrder
     */
    protected function extractEmail(mixed $platformOrder): string
    {
        return (string) $platformOrder->getCustomerEmail();
    }

    /**
     * {@inheritDoc}
     *
     * Returns billing phone, overridden by shipping phone when available.
     *
     * @param MagentoOrder $platformOrder
     */
    protected function extractPhone(mixed $platformOrder): string
    {
        $billingPhone = trim($platformOrder->getBillingAddress()?->getTelephone() ?? '');
        $shippingPhone = trim($platformOrder->getShippingAddress()?->getTelephone() ?? '');

        return !empty($shippingPhone) ? $shippingPhone : $billingPhone;
    }

    /**
     * {@inheritDoc}
     *
     * @param MagentoOrder $platformOrder
     */
    protected function extractTaxId(mixed $platformOrder): string
    {
        return (string) $platformOrder->getBillingAddress()?->getVatId();
    }

    /**
     * {@inheritDoc}
     *
     * Prefers the shipping address; falls back to billing for virtual orders. Magento street line 2 is passed as
     * `apartment` so the parent uses it directly without re-parsing.
     *
     * @param MagentoOrder $platformOrder
     */
    protected function extractShippingAddress(mixed $platformOrder): ?ShippingAddressData
    {
        $billingAddress = $platformOrder->getBillingAddress();
        $shippingAddress = $platformOrder->getShippingAddress() ?? $billingAddress;

        if ($shippingAddress === null) {
            return null;
        }

        // Prefer the address that has a postal code (shipping); fall back to billing for virtual orders.
        $deliveryAddress = !empty($shippingAddress->getPostcode()) ? $shippingAddress
            : ($billingAddress ?? $shippingAddress);

        $streetLines = $deliveryAddress->getStreet() ?? [];
        $streetLine2 = trim($streetLines[1] ?? '');

        return new ShippingAddressData(
            street: trim($streetLines[0] ?? ''),
            apartmentNumber: $streetLine2 !== '' ? $streetLine2 : null,
            postalCode: $deliveryAddress->getPostcode() ?: null,
            city: $deliveryAddress->getCity() ?: null,
            country: $deliveryAddress->getCountryId() ?: 'PL'
        );
    }
}

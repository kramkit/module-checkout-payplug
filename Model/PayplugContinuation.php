<?php
declare(strict_types=1);

namespace KramKit\CheckoutPayplug\Model;

use KramKit\Checkout\Api\CartEligibilityInterface;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\ScopeInterface;
use Payplug\Payments\Helper\Phone;

class PayplugContinuation implements PaymentContinuationInterface, CartEligibilityInterface
{
    private const CARD = 'payplug_payments_standard';
    private const METHODS = [
        self::CARD => 'Payplug Cards',
        'payplug_payments_bancontact' => 'Payplug Bancontact',
        'payplug_payments_bizum' => 'Payplug Bizum',
        'payplug_payments_ideal' => 'Payplug iDEAL',
        'payplug_payments_mybank' => 'Payplug MyBank',
        'payplug_payments_satispay' => 'Payplug Satispay',
        'payplug_payments_scalapay' => 'Payplug Scalapay',
        'payplug_payments_wero' => 'Payplug Wero',
    ];

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly Manager $modules,
        private readonly Phone $phone
    ) {
    }

    public function labels(): array
    {
        return array_map(static fn (string $label): string => (string)__($label), self::METHODS);
    }

    private function setting(string $key, int $store): string
    {
        return trim((string)$this->config->getValue("payplug_payments/$key", ScopeInterface::SCOPE_STORE, $store));
    }

    public function available(string $code, int $storeId): bool
    {
        if (!isset(self::METHODS[$code]) || $storeId <= 0 || !$this->modules->isEnabled('Payplug_Payments')
            || !$this->config->isSetFlag("payment/$code/active", ScopeInterface::SCOPE_STORE, $storeId)
            || $this->setting('general/payment_page', $storeId) !== 'redirect') {
            return false;
        }
        $mode = $this->setting('general/environmentmode', $storeId);
        if (!in_array($mode, ['test', 'live'], true) || ($mode === 'test' && $code !== self::CARD)) {
            return false;
        }
        // Presence only. Token renewal and payment creation belong to the installed gateway.
        if ($this->setting('oauth2/email', $storeId) !== '') {
            return $this->setting('oauth2/client_data', $storeId) !== '';
        }
        return $this->setting("general/{$mode}_api_key", $storeId) !== '';
    }

    public function supports(Quote $quote, string $code): bool
    {
        if (!isset(self::METHODS[$code])) {
            return false;
        }
        if ($code === self::CARD) {
            return true;
        }
        $store = (int)$quote->getStoreId();
        $filter = $this->setting('general/apm_filtering_mode', $store);
        if (!in_array($filter, ['shipping_address', 'billing_address'], true)) {
            return false;
        }
        $address = $filter === 'billing_address' ? $quote->getBillingAddress() : $quote->getShippingAddress();
        $country = (string)$address?->getCountryId();
        if ($country === '') {
            return false;
        }
        $field = 'general/' . substr($code, strlen('payplug_payments_')) . '_countries';
        foreach ([$field . '_override', $field] as $path) {
            $value = $this->setting($path, $store);
            if ($value === '') {
                continue;
            }
            $countries = json_decode($value, true);
            if (!is_array($countries)) {
                return false;
            }
            if ($countries) {
                return in_array($country, $countries, true)
                    && ($code !== 'payplug_payments_bizum' || $this->hasRegionalMobiles($quote));
            }
        }
        return false;
    }

    private function hasRegionalMobiles(Quote $quote): bool
    {
        $addresses = [$quote->getBillingAddress()];
        if (!$quote->isVirtual()) {
            $addresses[] = $quote->getShippingAddress();
        }
        foreach ($addresses as $address) {
            $number = trim((string)$address?->getTelephone());
            $country = (string)$address?->getCountryId();
            if ($number === '' || $country === '' || empty($this->phone->getPhoneInfo($number, $country, true)['mobile'])) {
                return false;
            }
        }
        return true;
    }

    public function prepare(Quote $quote, string $code): array
    {
        if (!$quote->getId() || !$quote->getIsActive() || !$this->available($code, (int)$quote->getStoreId())
            || !$this->supports($quote, $code)) {
            throw new LocalizedException(__('Choose an available Payplug payment method.'));
        }
        return ['route' => 'payplug_payments/payment/standard', 'params' => []];
    }
}

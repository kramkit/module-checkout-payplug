<?php
declare(strict_types=1);

namespace KramKit\CheckoutPayplug\Test\Unit;

use KramKit\CheckoutPayplug\Model\PayplugContinuation;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Payplug\Payments\Helper\Phone;
use PHPUnit\Framework\TestCase;

class PayplugContinuationTest extends TestCase
{
    private function provider(array $overrides = []): PayplugContinuation
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(static fn ($key, $scope, $store) =>
            $store === 7 && $scope === 'store' && str_ends_with($key, '/active'));
        $values = $overrides + [
            'general/payment_page' => 'redirect',
            'general/environmentmode' => 'test',
            'general/test_api_key' => 'configured',
            'general/apm_filtering_mode' => 'shipping_address',
            'general/ideal_countries' => '["NL"]',
        ];
        $config->method('getValue')->willReturnCallback(static fn ($key, $scope, $store) =>
            $store === 7 && $scope === 'store' ? $values[substr($key, strlen('payplug_payments/'))] ?? null : null);
        $phone = $this->createStub(Phone::class);
        $phone->method('getPhoneInfo')->willReturnCallback(static fn ($number, $country, $regional) =>
            $country === 'ES' && $regional ? ['mobile' => $number === '+34612345678'] : null);
        return new PayplugContinuation($config, $modules, $phone);
    }

    private function cart(): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getStoreId')->willReturn(7);
        $quote->method('getId')->willReturn(12);
        $quote->method('getIsActive')->willReturn(true);
        $shipping = $this->createStub(Address::class);
        $shipping->method('getCountryId')->willReturn('NL');
        $billing = $this->createStub(Address::class);
        $billing->method('getCountryId')->willReturn('BE');
        $quote->method('getShippingAddress')->willReturn($shipping);
        $quote->method('getBillingAddress')->willReturn($billing);
        return $quote;
    }

    public function testBizumChecksEveryAddressSentToPayplug(): void
    {
        $provider = $this->provider(['general/bizum_countries' => '["ES"]']);
        foreach ([
            ['+34612345678', '+34612345678', true],
            ['+34612345678', '', false],
            ['+34912345678', '+34612345678', false],
        ] as [$shipping, $billing, $expected]) {
            $quote = $this->createStub(Quote::class);
            $quote->method('getStoreId')->willReturn(7);
            $quote->method('isVirtual')->willReturn(false);
            foreach (['getShippingAddress' => $shipping, 'getBillingAddress' => $billing] as $getter => $number) {
                $address = $this->createStub(Address::class);
                $address->method('getTelephone')->willReturn($number);
                $address->method('getCountryId')->willReturn('ES');
                $quote->method($getter)->willReturn($address);
            }
            self::assertSame($expected, $provider->supports($quote, 'payplug_payments_bizum'));
        }
    }

    public function testTestModeOnlyListsHostedCards(): void
    {
        $provider = $this->provider();
        self::assertCount(8, $provider->labels());
        foreach (array_keys($provider->labels()) as $code) {
            self::assertSame($code === 'payplug_payments_standard', $provider->available($code, 7));
            self::assertFalse($provider->available($code, 8));
        }
        self::assertSame(['route' => 'payplug_payments/payment/standard', 'params' => []],
            $provider->prepare($this->cart(), 'payplug_payments_standard'));
    }

    public function testIntegratedFieldsAndMissingLiveConfigurationAreExcluded(): void
    {
        foreach ([
            ['general/payment_page' => 'integrated'],
            ['general/payment_page' => 'embedded'],
            ['general/environmentmode' => 'live'],
            ['oauth2/email' => 'merchant@example.invalid'],
        ] as $settings) {
            self::assertFalse($this->provider($settings)->available('payplug_payments_standard', 7));
        }
        self::assertFalse($this->provider()->available('payplug_payments_apple_pay', 7));
    }

    public function testAlternativeMethodsHonorCountryAndOverrides(): void
    {
        $settings = ['general/environmentmode' => 'live', 'oauth2/email' => 'a@example.invalid',
            'oauth2/client_data' => 'configured'];
        $code = 'payplug_payments_ideal';
        $cart = $this->cart();
        self::assertSame('payplug_payments/payment/standard', $this->provider($settings)->prepare($cart, $code)['route']);
        foreach (['["BE"]', 'not-json'] as $override) {
            self::assertFalse($this->provider($settings + ['general/ideal_countries_override' => $override])
                ->supports($cart, $code));
        }
        self::assertFalse($this->provider($settings)->supports($cart, 'payplug_payments_wero'));
        $this->expectException(LocalizedException::class);
        $this->provider($settings + ['general/apm_filtering_mode' => 'billing_address'])->prepare($cart, $code);
    }
}

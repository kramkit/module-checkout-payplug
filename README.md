# KramKit Checkout for Payplug

This optional adapter connects KramKit Checkout 0.6.2 or a later 0.6 release to the redirect payment page of [Payplug for Magento 2](https://support.payplug.com/hc/en-gb/articles/360030868451-Payplug-is-now-available-on-Magento-2). Magento creates the order and passes control to the Payplug payment controller. Payplug manages authentication, payment, the return and notifications.

## Install with Composer

This release candidate is for staging and provider sandbox testing. From your staging Magento project root, install the exact candidate with Composer.

```sh
composer require 'kramkit/module-checkout-payplug:0.1.0-rc.1'
```

## Store setup

1. Install `payplug/payplug-magento2:~4.9.0` and enable `Payplug_Payments`. Configure the merchant connection in Payplug and choose the redirect payment page.
2. Extract this adapter to `app/code/KramKit/CheckoutPayplug`. Enable `KramKit_CheckoutPayplug` and `KramKit_Checkout`, then run Magento setup and deployment.
3. In the relevant store view, enable the desired Payplug methods. Search for Payplug under **Sales → KramKit Checkout → Supported payment methods** and select those same methods.
4. Test hosted cards in Payplug test mode. Check guest and account orders, return, cancellation, notifications, currency and payment status before fulfillment. Test mode exposes only the standard card method. Keep alternative methods off until you have a provider-approved way to verify them for the merchant account.

## Hosted options

The method codes start with `payplug_payments_`.

| Payment option | Code suffix |
| --- | --- |
| Cards | `standard` |
| Bancontact | `bancontact` |
| Bizum | `bizum` |
| iDEAL | `ideal` |
| MyBank | `mybank` |
| Satispay | `satispay` |
| Scalapay | `scalapay` |
| Wero | `wero` |

For alternatives, choose billing or shipping country filtering in Payplug and check its configured country lists and overrides. The adapter hides these methods if the chosen address or eligible country list is missing. Bizum also requires a mobile number recognized by Payplug for each address sent. Magento and Payplug enforce account, cart and amount rules. Integrated card fields, wallets, saved cards and installment flows requiring extra inputs stay in the regular checkout.

## Third-party software

KramKit develops this extension independently. Product names identify compatible services and software. The trademarks belong to their respective owners. References to these products do not imply sponsorship or endorsement. The [MIT license](LICENSE) covers KramKit code. Each external package or service retains its own terms.

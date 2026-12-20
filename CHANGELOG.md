# Changelog

## 0.9.0 - 2026-12-20

### Added

- One Subscribe button for both coins (requires `p2flux/sdk-php` `^0.18.0`): `tron_recipient` on
  `createSubscription()` makes one setup the buyer's wallet decides (USDC on Base or USDT on Tron);
  `handleSubscriptionCreated()` confirms either signup. Dual subscription links with `dual` / `single`.
  README "One subscription setup for both coins". Shops with one wallet change nothing.

## 0.8.0 - 2026-12-18

### Added

- USDT on Tron (requires `p2flux/sdk-php` `^0.17.0`). The same
  client and facade route a `T...` address, a Tron token or a Tron payment link to P2Flux's Tron API;
  see the README's "USDT on Tron".
- Config `p2flux.tron_api_url` (`P2FLUX_TRON_API_URL`), passed to the client as `tronApiUrl` only when
  set. Empty (the default) is the SDK default: `<api_url>/tron` for `https://api.p2flux.com` and
  `https://api-test.p2flux.com`; any other `api_url` needs it for Tron calls (`TRON_NOT_CONFIGURED`
  otherwise).
- Facade `@method` lines for `capabilities(?string $network)`, `normalizeWebhookEvent()`,
  `tronMerchantTokenMessage()`, `subscriptionRegistered()` and `tronPost()`, and for the sdk-php A-H additions
  `subscriptionBySetup()`, `redeliverSubscriptionCreated()` and `refundInProgress()`.
- README "Paid twice (duplicates)": a dual order is paid once; duplicates recorded apart and refunded by
  `refund_reference`, `notify_duplicates`, and the reasons to branch on (`DUPLICATE_PAYMENT`,
  `DUPLICATE_SETUP_USE`, `REFUND_IN_PROGRESS`). The second-client example keeps `tronApiUrl` and `timeout`.

### Unchanged for Base

- Every existing config key and its default. A Base-only application builds the same client as 0.7
  (no `tronApiUrl` option is passed when the setting is empty), sends the same requests and gets the
  same answers; `tests/TronTest.php` checks this with a 0.7-style three-argument transport.
- The `p2flux.paywall` middleware stays Base only (x402). A `T...` recipient throws instead of
  serving the route, also with `on_unavailable` 'free'.
- This package has no transport of its own: the client uses the SDK's curl transport, which sends
  Tron's GET calls and headers itself.

## 0.7.0 - 2026-11-27

### Added

- Facade: pay from an exchange (needs `p2flux/sdk-php` 0.16) - `P2Flux::startExchangePayment()`,
  `exchangePaymentStatus()`, `acceptExchangePayment()`, `setExchangeSeller()`, `exchangeSellerStatus()` and
  `exchangeOptInMessage()`. `P2Flux::createPayment()` takes `exchange` / `exchange_tolerance_bps` unchanged.
- Facade: contracts v2 (needs `p2flux/sdk-php` 0.16) - `P2Flux::resolvePayment($intent, $sponsored = false)` and
  `P2Flux::prepareAllowanceRevocation($contractVersion = null)`; `createPayment()` / `createSubscription()` take
  `contract_version` unchanged.

## 0.6.0 - 2026-11-04

### Added

- Requires `p2flux/sdk-php` 0.15 (the facade and README use its new methods): signed webhooks (`P2Flux::verifyWebhook()`, or `'signature'` in
  `handleNotification()`), `merchant_ref` on creates and `P2Flux::charge($ref, $merchantRef)`,
  `checkMerchantRef()`, `webhookDeliveries()` / `redeliverWebhook()`. The facade documents them; the
  README has a middleware example for signed webhooks.
- The rest of sdk-php 0.15 works through the same client: `P2Flux::rates()` (`/v1/rates`) and
  `P2Flux::createMerchantToken()` (higher limits) on the facade; the statement is
  `P2Flux\Statement::statement()` / `Statement::toCsv()` (static, no facade); a refund sent from a Safe
  verifies with `P2Flux::verifyRefund()` like any other.

## 0.5.2 - 2026-10-27

### Changed

- Allows `p2flux/sdk-php` 0.14: `'private_payment' => 'hinkal'` on `P2Flux::createPayment()` /
  `createPaymentLink()` (`once` and `reusable` links, not subscriptions) adds "Pay privately with Hinkal" to the hosted checkout; a
  verification's `accounting.refundable === false` marks a payment to refund by hand.
  (https://p2flux.com/docs/payments.html#private)

## 0.5.1 - 2026-10-22

### Changed

- Allows `p2flux/sdk-php` 0.13: `return_url` on `P2Flux::createPayment()` / `createPaymentLink()`
  sends the buyer back to your site after paying on the hosted checkout, and the answer carries
  `checkout_url`. The facade passes both through; nothing else changes.

## 0.5.0 - 2026-10-15

### Added

- Optional webhooks through the facade: `notify_url` on `P2Flux::createPayment()` /
  `createPaymentLink()`, and `P2Flux::handleNotification()` to confirm a notification before you
  fulfil (p2flux/sdk-php 0.12). See the README.

### Changed

- Accepts `p2flux/sdk-php` `^0.10.0 || ^0.11.0 || ^0.12.0`.

## 0.4.1 - 2026-10-08

### Changed

- Accepts `p2flux/sdk-php` `^0.10.0 || ^0.11.0`. With 0.11 the facade's errors know the sanctions
  screening codes `PAYER_SANCTIONED` (stop the subscription) and `RECIPIENT_SANCTIONED` (do not
  retry), and `verifyPayment()` passes through `screening`.

## 0.4.0 - 2026-10-04

### Added

- Payment links through the facade: `P2Flux::createPaymentLink()`, `paymentLinkStatus()`,
  `collectPaymentLink()`, `stopPaymentLink()`, `openPaymentLink()`, `subscribePaymentLink()` (p2flux/sdk-php 0.10).

### Changed

- Requires `p2flux/sdk-php` `^0.10.0`.

## 0.3.0 - 2026-10-03

### Added

- **`checkout_url` config** (`P2FLUX_CHECKOUT_URL`) — where buyers open the checkout, passed to the
  SDK. Empty means P2Flux's hosted checkout for `P2FLUX_API_URL`; set it when you host the checkout
  yourself (https://p2flux.com/docs/self-hosted-checkout.html).
- `P2Flux::checkoutLink($page, $token)` on the facade (PHP SDK 0.9).

### Changed

- Requires `p2flux/sdk-php` ^0.9.0.
- The examples and docs build checkout links with `checkoutLink()` instead of an application
  `services.p2flux.checkout_url` value.

## 0.2.0 - 2026-10-01

### Added

- **`p2flux.paywall` middleware** — charge AI agents for a route over x402:
  `->middleware('p2flux.paywall')`, `:0.20` for a route's own price, `,agents` to let browsers pass
  free. Config `p2flux.paywall` (`recipient`, `price`, `prepaid`, `on_unavailable`). It is the PHP
  SDK's `P2Flux\Paywall` with Laravel's request, response and cache. Requests signed as bots (Web Bot
  Auth) count as agents under `,agents`. Usage pricing: `P2Flux\Paywall::usage()` of the PHP SDK.
- Requires `p2flux/sdk-php` ^0.8.0.

## 0.1.1 - 2026-09-07

A pre-publication review of v0.1.0 before its first Packagist submission. Two medium findings, two
low, three informational; all fixed. Full write-up:
[`docs/pre-packagist-security-review-2026-09-07.md`](docs/pre-packagist-security-review-2026-09-07.md).

### Fixed

- **A mistyped `P2FLUX_TIMEOUT` silently removed every request timeout.** `(int) env(...)` turned
  `abc`, an empty value or `0` into `0`, which curl reads as "wait forever". The provider now
  refuses a non-positive or non-numeric timeout by name, at the moment the client is first resolved,
  and `artisan about` shows the offending value marked invalid rather than throwing.
- **An empty `P2FLUX_API_URL`** now fails with a message naming the environment variable and the
  config key, instead of the SDK's more general refusal. Whitespace is trimmed.
- **A failed refund prepare stranded the order.** The example reserved before preparing, which is
  right, but did not release the reservation when preparing threw - leaving the order permanently
  un-refundable after a transient error.
- **A recovery failure abandoned an entire renewal run.** `recoverCharge()` after `ALREADY_CHARGED`
  could throw and end the loop, skipping every remaining subscription. The collection is now
  recorded either way, with `evidence_pending` marking that the transaction hash is not known yet,
  and the sweep fills it in later. A charge result is acted on only when its subscription and period
  match what the application expected; a mismatch is flagged for review and writes nothing.

### Added

- **Two examples for workflows that had none**: `RestoreAllowanceController` (the approve session
  that repairs `INSUFFICIENT_ALLOWANCE`) and `CancelSubscriptionController` (stopping collection,
  and the browser-safe session for the customer's own on-chain revocation).
- **The examples are executed, not just published.** `tests/Examples/` runs every controller and
  command against a canned P2Flux API with in-memory application models: 32 scenarios covering
  valid, confirming, rejected, malformed, unreachable, rate-limited, already-charged, mismatched and
  recovery-failure paths, plus an assertion that no example response ever contains a capability.
- Boundary tests for every configuration value, and tests proving the package makes no network call
  during boot and registers no scheduled task.

### Changed

- Examples use plain Eloquent `create()`/`update()` with named columns instead of invented model
  methods, so they can be copied verbatim. `examples/README.md` lists the columns each one expects
  and states plainly that these are application files, not routes the package installs.

## 0.1.0 - 2026-09-07

First release.

### Added

- **`P2FluxServiceProvider`**, registered by Laravel's package discovery: binds the PHP SDK's
  `P2Flux\P2FluxClient` as a singleton, configured from `config/p2flux.php`. Constructor injection
  works immediately, and nothing needs registering by hand.
- **`config/p2flux.php`** with `api_url` and `timeout` — the SDK's own options, and only those.
  Defaults work without publishing; `php artisan vendor:publish --tag=p2flux-config` copies the file.
  There is no API key, because P2Flux v1 has no API authentication.
- **`P2Flux\Laravel\Facades\P2Flux`**, an optional facade over the same singleton, imported
  explicitly. No global alias is registered.
- **A P2Flux section in `php artisan about`**: API URL, timeout, and the installed SDK version.
- **Documentation and examples** for Laravel: payments, the USDC network fee, subscriptions with
  your own scheduler, testing with a fake transport, and a production checklist. Examples are
  application code, labelled as such, and ship with the package.

### Tested

Laravel 12 and 13 on PHP 8.2–8.4, against the lowest and the latest dependency sets.

Laravel 11 is deliberately not supported. Every 11.x release is covered by an unpatched security
advisory (PKSA-mdq4-51ck-6kdq affects `>=11.0.0,<12.0.0`), so Composer's default policy refuses to
install it and a package claiming that support would only be helping someone past the warning. The
12 and 13 floors are the first patches clear of the current advisories. The suite
runs under Orchestra Testbench with package discovery on, proves configuration reaches the SDK
rather than only Laravel, and repeats the checks against a cached config, which is how production
boots.

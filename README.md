# P2Flux for Laravel

[![Packagist](https://img.shields.io/packagist/v/p2flux/laravel)](https://packagist.org/packages/p2flux/laravel)
[![PHP](https://img.shields.io/packagist/dependency-v/p2flux/laravel/php)](https://packagist.org/packages/p2flux/laravel)

```bash
composer require p2flux/laravel
```

The official Laravel integration for [P2Flux](https://p2flux.com): USDC payments and subscriptions
on Base, and USDT on Tron, that settle **straight to your own wallet**. No custody, no payout step, no account balance.

This package is deliberately thin. It binds the official
[PHP SDK](https://github.com/P2Flux/sdk-php)'s `P2Flux\P2FluxClient` into the container from your
config, adds a facade, a publishable config file, an `artisan about` section and an optional
`p2flux.paywall` middleware that charges AI agents for a route. No tables, no models, no routes, no
scheduler, no second SDK to keep in sync.

```
p2flux/laravel  ->  p2flux/sdk-php  ->  the P2Flux API
```

## Requirements

| | |
|---|---|
| PHP | 8.2+ (8.3+ on Laravel 13) |
| Laravel | 12.61.1+, 13.12+ |
| Dependencies | `p2flux/sdk-php`, `illuminate/support`, `illuminate/contracts` |

Those floors are not arbitrary. Every Laravel 11 release, and the earlier 12 and 13 patches, carry
an unresolved security advisory, so Composer refuses to install them by default. Requiring versions
below the floor would mean shipping you a framework your own `composer audit` flags.

## Nothing to register

Laravel's package discovery registers the service provider. There is no
`bootstrap/providers.php` edit, and the defaults work immediately — publishing the config file is
optional:

```bash
php artisan vendor:publish --tag=p2flux-config
```

Configure through the environment:

```dotenv
P2FLUX_API_URL=https://api-test.p2flux.com   # default: https://api.p2flux.com
P2FLUX_TIMEOUT=60
P2FLUX_TRON_API_URL=                         # only with an API URL of your own (see USDT on Tron)
```

**There is no API key.** P2Flux v1 has no API authentication: a payment is bound to its recipient
and amount by the customer's own signature, and the contract refuses a second charge in a period.
Anything asking for a P2Flux key is describing a product that does not exist.

## Five-minute payment

Inject the SDK client anywhere Laravel resolves classes:

```php
use P2Flux\P2FluxClient;

final class CreatePaymentController extends Controller
{
    public function __construct(private readonly P2FluxClient $p2flux)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $order = Order::create(['user_id' => $request->user()->id, 'amount' => '12.50', 'status' => 'pending']);

        // The recipient and the amount come from your config and your records - never the request.
        $payment = $this->p2flux->createPayment([
            'recipient' => config('services.p2flux.recipient'),
            'amount' => $order->amount,
        ]);

        $order->update(['p2flux_intent' => $payment['intent']]);

        return response()->json([
            'order' => $order->id,
            'checkout' => 'https://pay.p2flux.com/#/pay/' . rawurlencode($payment['intent']),
        ]);
    }
}
```

## Hosted checkout

Send the buyer to the checkout URL. Their wallet pays, and the checkout reports back to the page
that opened it:

```js
const win = window.open(checkoutUrl, 'p2flux', 'width=460,height=680')

addEventListener('message', (event) => {
    if (event.origin !== new URL(CHECKOUT).origin) return

    if (event.data?.type === 'p2flux.ready') {
        win.postMessage({ type: 'p2flux.hello' }, new URL(CHECKOUT).origin)
    }

    if (event.data?.type === 'p2flux.payment.completed') {
        fetch('/payments/verify', {            // hand it to Laravel; decide nothing here
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order: ORDER_ID, tx_hash: event.data.tx_hash }),
        })
    }
})
```

## Verify before fulfilling

**Webhooks are optional and never decide.** The browser message (or a webhook) says what happened;
your Laravel backend's verdict is what decides.

```php
$verdict = $this->p2flux->verifyPayment($order->p2flux_intent, $txHash, $settlementReceipt);

if (($verdict['valid'] ?? false) !== true) {
    return ($verdict['code'] ?? '') === 'PAYMENT_CONFIRMING'
        ? response()->json(['status' => 'confirming'], 202)   // poll the same hash
        : response()->json(['status' => 'unsettled', 'code' => $verdict['code'] ?? null]);
}

// Fulfil exactly once: re-check the status inside the lock.
DB::transaction(function () use ($order, $verdict): void {
    $fresh = Order::whereKey($order->id)->lockForUpdate()->first();
    if ($fresh->status === 'paid') {
        return;
    }
    $fresh->update(['status' => 'paid', 'tx_hash' => $verdict['tx_hash']]);
});
```

Lost the hash entirely? `recoverPayment($intent)` finds the settlement from the intent alone.
Full walk-through: [payments](docs/payments.md).

### Optional webhooks

With `p2flux/sdk-php` 0.12+, add `notify_url` when creating a payment (or a payment link) and P2Flux
POSTs to it once the payment is verified on chain - no queue worker or scheduler of your own needed:

```php
$payment = P2Flux::createPayment([
    'recipient'  => config('p2flux.recipient'),
    'amount'     => $order->total,
    'notify_url' => route('p2flux.notify', $order),   // a public https URL, excluded from CSRF
]);

// routes/web.php: Route::post('/p2flux/notify/{order}', ...)->name('p2flux.notify');
$result = P2Flux::handleNotification($request->getContent(), ['reference' => $order->p2flux_reference]);
if ($result['confirmed']) {
    $order->markPaidOnce($result['dedupe_key']);   // idempotent, under lockForUpdate()
}
return response()->noContent();   // a P2FluxException (not final yet) becomes a 5xx: it is sent again
```

`handleNotification` asks the API again and checks the answer is for this order; the notification
itself carries no secret. If the create response has no `notify_url`, the payment is not watched -
keep verifying as above. Details: https://p2flux.com/docs/webhooks.html

### Signed webhooks

With `p2flux/sdk-php` 0.15+, every delivery carries `p2flux-signature: t=<unix>,kid=<id>,v1=<Ed25519>`
over `{$t}.{$rawBody}`, signed with P2Flux's public key (from `capabilities()`; no shared secret, needs
`ext-sodium`, bundled with PHP); the API signs from release 2026-11, so a delivery from an older API has
no header. Check it on the raw body before anything else - a small middleware that skips a request
without the header and refuses (4xx/5xx, never 2xx) one whose signature is present but bad:

```php
// app/Http/Middleware/P2FluxSignature.php
use Closure;
use Illuminate\Http\Request;
use P2Flux\Laravel\Facades\P2Flux;
use P2Flux\P2FluxException;

final class P2FluxSignature
{
    public function handle(Request $request, Closure $next)
    {
        $signature = $request->header('p2flux-signature');
        if ($signature === null) {
            // No header: an API before the signing release. Let it through - handleNotification's API
            // check decides on money either way. Only a present-but-bad signature is refused.
            return $next($request);
        }
        try {
            P2Flux::verifyWebhook($request->getContent(), (string) $signature);
        } catch (P2FluxException $e) {
            // WEBHOOK_TOO_OLD usually means this server's clock is off by more than 5 minutes; every retry
            // would fail the same way, so let it through - handleNotification's API check decides.
            if ($e->status === 'WEBHOOK_TOO_OLD') {
                return $next($request);
            }
            // WEBHOOK_SIGNATURE_INVALID is a refusal; anything else (the keys could not be fetched) is
            // temporary, so answer 5xx and P2Flux sends it again.
            abort($e->action === 'INVALID_REQUEST' ? 401 : 503);
        }

        return $next($request);
    }
}

// routes/web.php
Route::post('/p2flux/notify/{order}', NotifyController::class)
    ->middleware(P2FluxSignature::class)->name('p2flux.notify');
```

Or in one step in the controller: `P2Flux::handleNotification($request->getContent(), ['reference' =>
$order->p2flux_reference, 'signature' => $request->header('p2flux-signature')])` (null when absent) answers
`confirmed => false` with `reason` `WEBHOOK_SIGNATURE_INVALID` / `WEBHOOK_TOO_OLD` for a bad one.
A signature proves P2Flux sent the message, not that money moved: keep `handleNotification`, which
still asks the API. `P2Flux::webhookDeliveries(['intent' => ...])` shows each attempt (7 days) and
`P2Flux::redeliverWebhook($token, $eventId)` sends a pending one now.

`merchant_ref` (your order number: ASCII letters, digits and `. _ : / # -`, 1-64 characters) passes
through `createPayment`, `createPaymentLink`, `createSubscription` and `P2Flux::charge($ref,
$merchantRef)`; an API that does not support it yet refuses the field. Full reference:
[sdk-php README](https://github.com/P2Flux/sdk-php#readme).

## Pay the network fee in USDC

A buyer holding USDC and **no ETH** can still pay. They sign a token authorization, the P2Flux
relayer submits the transaction and pays the Base network fee in ETH, and the buyer reimburses that
exact cost in USDC in the same transaction. Nothing is waived: the fee is quoted before they sign,
and they pay it in USDC rather than in ETH.

```php
$usdc = collect($this->p2flux->capabilities()['tokens'])->firstWhere('symbol', 'USDC');
$sponsored = $usdc && in_array('payment_token', $usdc['gas_payment_modes'], true);

$payment = $this->p2flux->createPayment([
    'recipient' => config('services.p2flux.recipient'),
    'amount' => '12.50',
    'gas_payment_mode' => $sponsored ? 'payment_token' : 'native',
]);
```

Ask `capabilities()` first: support is a fact about a deployment, not about a token.
Details: [paying the network fee in USDC](docs/network-fee-in-usdc.md).

## Contracts v2

`'contract_version' => 2` on `createPayment()` or `createSubscription()` (passed through unchanged,
`p2flux/sdk-php` 0.16) settles through the v2 contracts, live on Base Mainnet since 27 November 2026:
1% on a one-time payment (a no-ETH payment's merchant-funded fixed fee is 0.05 USDC, 0.10 on v1),
and 1.5% plus 0.05 USDC on each subscription charge (v1: 2% plus 0.10 USDC; existing subscriptions
stay on v1). Omit it and nothing changes. An API without v2 answers `INVALID_REQUEST` with
`raw['reason']` `CONTRACTS_V2_UNAVAILABLE`: create it again without `contract_version`. A v2 renewal
refused with `AMOUNT_BELOW_FEES` no longer covers the fees: stop renewing it.

## Subscriptions

P2Flux schedules nothing, and **this package starts no billing**. Your application decides a period
is due and calls `charge()` from your own command or job:

```php
$result = $p2flux->charge($subscription->capability);

if ($result->ok) {
    return;                             // CHARGED or ALREADY_CHARGED - the period is paid
}
match ($result->action) {
    'WAIT' => null,                                        // confirming; the money moved
    'RETRY_LATER' => $this->retryLater(),
    'CUSTOMER_ACTION_REQUIRED' => $subscription->needsCustomer($result->status),
    'STOP_SUBSCRIPTION' => $subscription->stop($result->status),
    default => $result->status === 'AMOUNT_BELOW_FEES'
        ? $subscription->stop($result->status)             // v2: the amount no longer covers the fees - stop renewing
        : $this->retryLater(),                             // anything else unknown: never stop a subscription on it
};
```

`charge()` never throws on a payment outcome. Schedule it yourself:

```php
Schedule::command('p2flux:charge-due')->hourly()->withoutOverlapping();
```

See [subscriptions](docs/subscriptions.md) and
[`examples/Console/ChargeDueSubscriptions.php`](examples/Console/ChargeDueSubscriptions.php).

## USDT on Tron

Needs `p2flux/sdk-php` 0.17. The same client, the same facade and the same calls take USDT on Tron:
the SDK sends a `T...` address, a Tron token (`p2t...`) or a Tron payment link to P2Flux's Tron API
and everything else to Base, exactly as before. There is no second client to bind and no new
required setting.

- **Base only** - nothing changes. A `0x` recipient goes to the Base API and the answer comes back
  as before; no key is added to a Base answer.
- **Tron only** - pass your `T...` address as `recipient`.
- **Both** - pass your `0x` address as `recipient` and your Tron address as `tron_recipient`. The
  buyer picks the network in the hosted checkout. The order is counted once: a second payment (on the
  other network, or twice) is a duplicate to refund, never a second sale - see **Paid twice** below.

```php
$order = P2Flux::createPayment(['recipient' => 'TLa2f6VPqDgRE67v1736s7bJ8Ray5wYjU7', 'amount' => '25.00']);
// Redirect to $order['checkout_url'] (or P2Flux::checkoutLink('pay', $order['intent'])).

$v = P2Flux::verifyPayment($order['intent'], '');   // Tron: '' lets the API find the payment
if ($v['valid']) {
    $this->fulfil($v['network'], $v['tx_id']);      // 'tron' and the Tron transaction id
}
```

A Tron answer carries `network` 'tron' and, wherever a Base answer has `tx_hash`, a Tron one has it
too (`0x` + the Tron `tx_id`). An answer without `network` is a Base one. Subscriptions are per
network: a `T...` recipient makes a Tron subscription whose capability (`p2ts1...`) you `charge()`,
`status()` and cancel exactly like a Base one. A Tron renewal can answer `NETWORK_FEE_HIGH`
(`RETRY_LATER`: try again later in the same period), which the `match` in
[Subscriptions](#subscriptions) already handles.

**One subscription setup for both coins** (needs sdk-php 0.18; the API must have it on). Show ONE Subscribe button, never a coin choice: pass your `0x` address as
`recipient` and your Tron address as `tron_recipient`. The buyer's wallet in the hosted checkout
decides - an EVM wallet subscribes in USDC on Base, TronLink in USDT on Tron, at the same price - and
renewals stay on that network. Terms the Tron side refuses (under 1 USDT, its period rules) answer
`raw['reason']` `TRON_SIDE_REFUSED`. Store the setup's Base `salt` and pass it, with the same
`tron_recipient`, to `handleSubscriptionCreated()`: a Tron signup's capability carries a salt derived
from it, which the SDK checks. Take the network from that event (`network` 'tron', a `p2ts1...`
capability), never from your order. A Tron signup's first period is paid at signup: never charge
period 0 of it, and treat the order as paid only once its status shows that period charged. An API
with the feature off answers `INVALID_REQUEST`, `raw['reason']` `DUAL_SUBSCRIPTIONS_OFF`: create the
setup again without `tron_recipient` (USDC on Base, as before). Subscription links take both coins
only with `'dual' => true` (or `'single' => true`, one subscriber in total) beside `tron_recipient`.
Shops with one wallet change nothing.

```php
$setup = P2Flux::createSubscription([
    'recipient' => '0xYourBaseWallet', 'tron_recipient' => 'TYourTronWallet',
    'amount' => '9.99', 'period' => 30 * 86400, 'notify_url' => route('p2flux.subscription-created'),
]);
$order->update(['p2flux_salt' => $setup['salt']]);
// Its Tron side's token, to ask P2Flux about a Tron signup later (by-setup):
$twin = P2Flux::tronPost('/v1/subscriptions/for-base', ['setup' => $setup['setup_token']]);

// In the subscription.created webhook:
$r = P2Flux::handleSubscriptionCreated($raw, $signature, ['salt' => $order->p2flux_salt, 'tron_recipient' => 'TYourTronWallet']);
```

**Where the Tron API is.** `p2flux.tron_api_url` (`P2FLUX_TRON_API_URL`) is empty by default, which
means the SDK's default: your API URL plus `/tron`, for `https://api.p2flux.com` and
`https://api-test.p2flux.com` only. With an API URL of your own, set it too; otherwise a Tron call
throws `TRON_NOT_CONFIGURED` (action `INVALID_REQUEST`) and nothing is sent. Base calls never use
it. If you published `config/p2flux.php` before 0.8, add the `tron_api_url` line from the package's
file only if you need it.

**Webhooks** from both APIs are signed with the same key, so the signature middleware above needs no
change. `P2Flux::normalizeWebhookEvent($event)` gives one shape for both networks (`type`,
`network`, `tx_id`, `event_id`, `event_created_at` and the event's data). It checks nothing: never
fulfil from it, least of all for `payment.duplicate` or an event carrying `duplicate_of`. Keep deciding with
`P2Flux::handleNotification()`: a Tron `payment.paid` is verified by its transaction like a Base one,
and a payment link's `subscription.held` (this period's renewal is on hold, `held_reason` such as
`NETWORK_FEE_HIGH`) is answered like `subscription.updated`. An answer with `reason`
`NEEDS_LINK_STATUS` or `UNKNOWN_EVENT` is not confirmed and not an error: answer 2xx and reconcile
with `paymentLinkStatus()` or `status()` (a reusable link: count a payment on its other network only
when the link view lists it with the same `reference` and transaction and `final` true, and count it once on
`reference` + transaction). Mark a one-time order paid once per `reference`, whichever event arrives. Which handler answers which event:
[sdk-php USDT on Tron](https://github.com/P2Flux/sdk-php#usdt-on-tron).

**Merchant-only calls** (Tron refunds, `subscriptionRegistered()`, turning on the exchange path for
a Tron wallet) need a merchant token for the Tron wallet, signed over
`P2Flux::tronMerchantTokenMessage()`. A token is for one wallet, so build a second client for it
next to the container's one:

```php
$tron = new \P2Flux\P2FluxClient(array_filter([
    'apiUrl' => config('p2flux.api_url'),
    'tronApiUrl' => config('p2flux.tron_api_url') ?: null, // only when set, as the container's client
    'timeout' => (int) config('p2flux.timeout'),
    'merchantToken' => config('services.p2flux.tron_token'),
], static fn ($v) => $v !== null));
$refund = $tron->prepareRefund(['intent' => $order->p2flux_intent, 'tx_hash' => $order->p2flux_tx_id], '25000000');
```

**Paid twice (duplicates).** A dual order is paid once; a second payment is a duplicate to refund.
`P2Flux::verifyPayment()` / `recoverPayment()` answer the order's one payment with its `refund_reference`
and every other final payment in `duplicates` (each with its own `refund_reference`;
`duplicates_incomplete`: the other network could not be read now, ask again). Record each duplicate once,
apart from sales, keyed on its `refund_reference`, and refund it by that reference - the Tron payment of a
Base order too, with the Tron wallet's client:
`$tron->prepareRefund(['intent' => $order->p2flux_intent, 'refund_reference' => $dup['refund_reference']], $dup['amount_units'])`.
Pass `'notify_duplicates' => true` (with `notify_url`) to also get `payment.duplicate`. Branch on the
`reason` of what the SDK returns:

- `DUPLICATE_PAYMENT` (`handleNotification()`, never confirmed): a refund due, from `duplicate`. Never fulfil.
- `DUPLICATE_SETUP_USE` (`handleSubscriptionCreated()`, never confirmed, no capability): a second Tron
  subscription of one setup. Never activate or extend it; `charge()` refuses it (`STOP_SUBSCRIPTION`). For the
  manual refund use its `duplicate` evidence (also on `subscriptionRegistered()` and
  `P2Flux::subscriptionBySetup($setup)['duplicates']`): `original_tx_id`, `duplicate_tx_id`,
  `merchant_received`, `refund_to`. Tron has no API refund for subscription payments: send it from the Tron wallet.
- `SETUP_ALREADY_USED` (thrown by `finalizeSubscription()`): one setup gives one subscription. Base, reason
  `SETUP_USED_BY_OTHER_WALLET`: make a new setup for that wallet, never a second charge for a paid order.
- `REFUND_IN_PROGRESS` (thrown by `prepareRefund()`, action `WAIT`): the payment already has an open refund.
  Show `P2Flux::refundInProgress($e)` (amount, expiry, reserved); never prepare another.

A cron that missed `subscription.created` reads `P2Flux::subscriptionBySetup($setup)` (activate only when
`subscribed` and no `duplicate_of`) and asks `redeliverSubscriptionCreated($setup)` (merchant token) for the
event again. Details: [sdk-php USDT on Tron](https://github.com/P2Flux/sdk-php#usdt-on-tron).

Base-only options and methods (`gas_payment_mode`, `contract_version`, `private_payment`,
`exchange`, `finalizeSubscription()`, `recoverCharge()`, the allowance restore calls, ...) are
refused on Tron before any request, with `raw['reason']` `BASE_ONLY_OPTION` or
`TRON_NOT_SUPPORTED_HERE`. The x402 paywall below is Base only: a `T...` `P2FLUX_RECIPIENT` makes
the middleware throw rather than serve the route.

**Tests with a fake transport.** Tron's GET calls pass the headers and `'GET'` as a fourth and fifth
argument, so a fake used for Tron takes
`(string $url, array $payload, int $timeout, array $headers = [], string $method = 'POST')`; a
shorter one is refused with `TRANSPORT_TOO_OLD`. Base calls still pass three arguments. This package
binds the SDK's own curl transport, which takes all five.

## Charge AI agents (x402 paywall)

AI agents pay for a route in USDC, per request, with the open x402 standard. Set your wallet and put
a middleware on the route:

```dotenv
P2FLUX_RECIPIENT=0xYourWallet
```

```php
Route::get('/report', ReportController::class)->middleware('p2flux.paywall');        // config price (0.05)
Route::get('/data', DataController::class)->middleware('p2flux.paywall:0.20');        // this route's price
Route::get('/article/{id}', ArticleController::class)->middleware('p2flux.paywall:0.05,agents');
```

- A request without payment gets `402 Payment Required` with the price; the agent pays and repeats
  it. The payment is settled **before** the route runs, and serves one response.
- `,agents` charges AI agents and programs only — browsers and search engines pass free. Without it
  every caller pays, which is what an API wants.
- Agents pay per request (P2Flux keeps 1%, at least 0.003 USDC) or from a prepaid balance with no
  transaction per request (3%). `p2flux.paywall.prepaid => false` offers pay-per-request only.
- The payment requirement is kept in your default cache for an hour.

Money goes to your wallet; the fee is taken on chain. No account, no API key. Every setting, the
test-to-live checklist: [paywall](docs/paywall.md).

## Facade

Optional, and imported explicitly — this package registers no global alias:

```php
use P2Flux\Laravel\Facades\P2Flux;

$caps = P2Flux::capabilities();
```

It resolves the same container singleton. Constructor injection stays the recommended interface,
because it is what makes your own classes testable.

Every `P2FluxClient` method works through it, including `P2Flux::rates()` and
`P2Flux::createMerchantToken()`; the accounting statement is `P2Flux\Statement::statement()` (static),
and a refund sent from a Safe verifies with `P2Flux::verifyRefund()` like any other.

## Testing

Your application never needs to spend crypto to be tested. The SDK takes a `transport` callable, so
a fake replaces HTTP entirely and the container carries it everywhere:

```php
$this->app->instance(P2FluxClient::class, new P2FluxClient([
    'apiUrl' => 'https://api.example',
    'transport' => fn (string $url, array $payload, int $timeout): array
        => [200, ['valid' => true, 'tx_hash' => '0xabc']],
]));
```

Recipes per outcome: [testing](docs/testing.md).

## Documentation

| | |
|---|---|
| [Getting started](docs/getting-started.md) | Install, configuration, injection, the facade |
| [Payments](docs/payments.md) | Create, hosted checkout, verify, recover |
| [Paying the network fee in USDC](docs/network-fee-in-usdc.md) | Buyers with no ETH |
| [Subscriptions](docs/subscriptions.md) | Signup, your renewal job, recovery |
| [Charge AI agents](docs/paywall.md) | The `p2flux.paywall` middleware, its settings, test to live |
| [Testing](docs/testing.md) | Fake transports, canned answers |
| [Production checklist](docs/production-checklist.md) | Before real money |
| [Examples](examples/) | Controllers, commands and a test, as application code |
| [Pre-publication review](docs/pre-packagist-security-review-2026-09-07.md) | The audit this package passed before release |

Protocol detail lives in the PHP SDK's own documentation:
[sdk-php](https://github.com/P2Flux/sdk-php) · [p2flux.com/docs](https://p2flux.com/docs/)

## The other official packages

| | |
|---|---|
| PHP SDK | `composer require p2flux/sdk-php` — [Packagist](https://packagist.org/packages/p2flux/sdk-php) · [GitHub](https://github.com/P2Flux/sdk-php) |
| JavaScript / TypeScript SDK | `npm install @p2flux/sdk` — [npm](https://www.npmjs.com/package/@p2flux/sdk) · [GitHub](https://github.com/P2Flux/sdk-js) |

## License

MIT.

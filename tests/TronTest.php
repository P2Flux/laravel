<?php

declare(strict_types=1);

namespace P2Flux\Laravel\Tests;

use Illuminate\Support\Facades\Route;
use P2Flux\Laravel\Facades\P2Flux;
use P2Flux\P2FluxClient;
use P2Flux\P2FluxException;
use PHPUnit\Framework\Attributes\Test;

/**
 * USDT on Tron through the same client: `p2flux.tron_api_url` reaches the SDK, the facade forwards the
 * Tron calls, and a Base-only application builds and uses exactly the client it did before.
 */
final class TronTest extends TestCase
{
    private const TRON = 'TLa2f6VPqDgRE67v1736s7bJ8Ray5wYjU7';
    private const BASE = '0x1111111111111111111111111111111111111111';

    private function client(): P2FluxClient
    {
        $this->app->forgetInstance(P2FluxClient::class);

        return $this->app->make(P2FluxClient::class);
    }

    private function bind(FakeTransport $transport): void
    {
        $this->app->instance(P2FluxClient::class, $this->fakeClient($transport));
        P2Flux::clearResolvedInstances();
    }

    #[Test]
    public function unset_the_tron_api_is_the_sdk_default_on_p2flux_hosts(): void
    {
        $this->assertNull(config('p2flux.tron_api_url'));
        $this->assertSame('https://api.p2flux.com/tron', $this->clientProperty($this->client(), 'tronApiUrl'));

        config(['p2flux.api_url' => 'https://api-test.p2flux.com']);
        $this->assertSame('https://api-test.p2flux.com/tron', $this->clientProperty($this->client(), 'tronApiUrl'));

        // A blank env value is "unset" too, not a Tron API at ''.
        config(['p2flux.tron_api_url' => '  ']);
        $this->assertSame('https://api-test.p2flux.com/tron', $this->clientProperty($this->client(), 'tronApiUrl'));
    }

    #[Test]
    public function a_configured_tron_api_reaches_the_sdk_and_receives_the_tron_calls(): void
    {
        config(['p2flux.api_url' => 'https://p2flux.internal.example', 'p2flux.tron_api_url' => 'https://tron.internal.example/']);
        $this->assertSame('https://tron.internal.example', $this->clientProperty($this->client(), 'tronApiUrl'));

        $transport = new FakeTransport(['/v1/payments' => [200, ['intent' => 'p2t2.x', 'amount' => '5.000000']]]);
        $this->bind($transport);

        $made = P2Flux::createPayment(['recipient' => self::TRON, 'amount' => '5.00']);

        $this->assertSame('https://tron.internal.example/v1/payments', $transport->calls[0]['url']);
        $this->assertSame(['recipient' => self::TRON, 'amount' => '5.00'], $transport->calls[0]['payload']);
        $this->assertSame('tron', $made['network']);
    }

    #[Test]
    public function an_own_api_url_without_a_tron_api_refuses_tron_and_sends_nothing(): void
    {
        config(['p2flux.api_url' => 'https://p2flux.internal.example']);
        $this->assertSame('', $this->clientProperty($this->client(), 'tronApiUrl'));

        $transport = new FakeTransport();
        $this->bind($transport);

        try {
            P2Flux::createPayment(['recipient' => self::TRON, 'amount' => '5.00']);
            $this->fail('a Tron call without a Tron API must throw');
        } catch (P2FluxException $e) {
            $this->assertSame('TRON_NOT_CONFIGURED', $e->status);
            $this->assertSame('INVALID_REQUEST', $e->action);
        }
        $this->assertSame([], $transport->calls);

        // Base on the same client is untouched.
        P2Flux::createPayment(['recipient' => self::BASE, 'amount' => '5.00']);
        $this->assertSame('https://p2flux.internal.example/v1/payments', $transport->calls[0]['url']);
    }

    #[Test]
    public function base_users_get_the_same_client_and_the_same_requests_as_before(): void
    {
        // The client the provider builds equals one built with the 0.7 options only: nothing Tron is passed.
        $this->assertEquals(
            new P2FluxClient(['apiUrl' => 'https://api.p2flux.com', 'timeout' => 60]),
            $this->client(),
        );
        config(['p2flux.checkout_url' => 'https://pay.example.com']);
        $this->assertEquals(
            new P2FluxClient(['apiUrl' => 'https://api.p2flux.com', 'timeout' => 60, 'checkoutUrl' => 'https://pay.example.com']),
            $this->client(),
        );

        // A 0.7-style three-argument transport: Base calls arrive exactly as before, answers come back untouched.
        $calls = [];
        $answer = ['intent' => 'p2f1.x', 'reference' => '0x1', 'amount' => '5.00'];
        $this->app->instance(P2FluxClient::class, new P2FluxClient([
            'apiUrl' => 'https://api.p2flux.com',
            'transport' => static function (string $url, array $payload, int $timeout) use (&$calls, $answer): array {
                $calls[] = [$url, $payload, $timeout, func_num_args()];

                return [200, $answer];
            },
        ]));
        P2Flux::clearResolvedInstances();

        $made = P2Flux::createPayment(['recipient' => self::BASE, 'amount' => '5.00']);

        $this->assertSame([['https://api.p2flux.com/v1/payments', ['recipient' => self::BASE, 'amount' => '5.00'], 60, 3]], $calls);
        $this->assertSame($answer, $made, 'no key (not even network) is added to a Base answer');
    }

    #[Test]
    public function tron_capabilities_go_out_as_a_get(): void
    {
        $transport = new FakeTransport(['/tron/v1/capabilities' => [200, ['network' => 'tron', 'token' => ['symbol' => 'USDT'], 'operations' => []]]]);
        $this->bind($transport);

        P2Flux::capabilities('tron');

        $this->assertSame('https://api.p2flux.com/tron/v1/capabilities', $transport->calls[0]['url']);
        $this->assertSame('GET', $transport->calls[0]['method']);
    }

    #[Test]
    public function the_facade_forwards_the_new_tron_helpers(): void
    {
        $event = ['id' => 'evt_1', 'type' => 'subscription.held', 'created_at' => 1765800000, 'data' => ['network' => 'tron', 'tx_id' => '0x' . str_repeat('ab', 32), 'reason' => 'NETWORK_FEE_HIGH']];

        $this->assertSame(P2FluxClient::normalizeWebhookEvent($event), P2Flux::normalizeWebhookEvent($event));
        $this->assertSame('tron', P2Flux::normalizeWebhookEvent($event)['network']);
        $this->assertSame(str_repeat('ab', 32), P2Flux::normalizeWebhookEvent($event)['tx_id']);
        $this->assertSame(
            P2FluxClient::tronMerchantTokenMessage(728126428, self::TRON, 1765800000, 'https://api.p2flux.com/tron'),
            P2Flux::tronMerchantTokenMessage(728126428, self::TRON, 1765800000, 'https://api.p2flux.com/tron'),
        );

        // A Base event keeps its own shape: network 'base', tx_id = the 0x hash.
        $base = P2Flux::normalizeWebhookEvent(['type' => 'payment.paid', 'data' => ['tx_hash' => '0x' . str_repeat('cd', 32)]]);
        $this->assertSame(['type' => 'payment.paid', 'network' => 'base', 'tx_id' => '0x' . str_repeat('cd', 32), 'tx_hash' => '0x' . str_repeat('cd', 32)], $base);
    }

    #[Test]
    public function one_dual_subscription_setup_goes_to_base_with_the_tron_wallet(): void
    {
        // P2F-DUAL-SUB-001: ONE setup, ONE Subscribe button; the buyer's wallet picks the network.
        $transport = new FakeTransport([
            '/tron/v1/subscriptions/for-base' => [200, ['setup_token' => 'p2tsetup1.k1.twin.mac']],
            '/v1/subscriptions' => [200, ['setup_token' => 'p2s2.k1.dual.mac', 'salt' => '4242', 'amount' => '9.99', 'expires_at' => 1765800900]],
        ]);
        $this->bind($transport);

        $setup = P2Flux::createSubscription(['recipient' => self::BASE, 'tron_recipient' => self::TRON, 'amount' => '9.99', 'period' => 2592000]);
        $twin = P2Flux::tronPost('/v1/subscriptions/for-base', ['setup' => $setup['setup_token']]);

        $this->assertSame('https://api.p2flux.com/v1/subscriptions', $transport->calls[0]['url'], 'a 0x recipient: the Base API');
        $this->assertSame(self::TRON, $transport->calls[0]['payload']['tron_recipient']);
        $this->assertSame('4242', $setup['salt'], 'keep the Base salt: a Tron signup is confirmed by it');
        $this->assertSame('https://api.p2flux.com/tron/v1/subscriptions/for-base', $transport->calls[1]['url']);
        $this->assertSame('p2tsetup1.k1.twin.mac', $twin['setup_token']);

        // A Tron recipient cannot name a second Tron wallet: refused before any request.
        try {
            P2Flux::createSubscription(['recipient' => self::TRON, 'tron_recipient' => self::TRON, 'amount' => '9.99', 'period' => 2592000]);
            $this->fail('tron_recipient is a Base-only option');
        } catch (P2FluxException $e) {
            $this->assertSame('INVALID_REQUEST', $e->action);
        }
        $this->assertCount(2, $transport->calls);
    }

    #[Test]
    public function the_paywall_never_serves_free_for_a_tron_recipient(): void
    {
        // x402 is Base only. A T... wallet in the paywall config is a deployment mistake: it must fail loudly,
        // even with on_unavailable 'free', and never reach the API.
        config(['p2flux.paywall.recipient' => self::TRON, 'p2flux.paywall.on_unavailable' => 'free']);
        $transport = new FakeTransport();
        $this->bind($transport);
        Route::get('/tron-report', static fn (): string => 'PAID CONTENT')->middleware('p2flux.paywall');

        $response = $this->get('/tron-report', ['User-Agent' => 'curl/8.0']);
        $response->assertStatus(500);
        $this->assertStringNotContainsString('PAID CONTENT', (string) $response->getContent());

        $this->withoutExceptionHandling();
        try {
            $this->get('/tron-report', ['User-Agent' => 'curl/8.0']);
            $this->fail('a Tron paywall recipient must throw');
        } catch (P2FluxException $e) {
            $this->assertSame('TRON_NOT_SUPPORTED_HERE', $e->raw['reason'] ?? null);
        }
        $this->assertSame([], $transport->calls);
    }
}

<?php

declare(strict_types=1);

namespace P2Flux\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use P2Flux\P2FluxClient;

/**
 * Optional convenience over the container binding.
 *
 * Import it explicitly - `use P2Flux\Laravel\Facades\P2Flux;` - because this package registers no
 * global alias. Constructor injection of `P2Flux\P2FluxClient` stays the recommended interface: it
 * is what makes a class testable without touching a facade root.
 *
 * Every call below is forwarded to the same singleton the container holds. There is no second
 * implementation here to drift from the SDK. USDT on Tron goes through the same calls: the SDK
 * routes a T... address or a Tron token to the Tron API itself.
 *
 * @method static array<string, mixed> capabilities(?string $network = null)
 * @method static array<string, mixed> createPayment(array<string, mixed> $terms)
 * @method static string checkoutLink(string $page, string $token)
 * @method static array<string, mixed> resolvePayment(string $intent, bool $sponsored = false)
 * @method static array<string, mixed> verifyPayment(string $intent, string $txHash, ?string $settlementReceipt = null)
 * @method static array<string, mixed> recoverPayment(string $intent)
 * @method static array<string, mixed> sponsorPayment(string $intent, string $quote, string $payer, string $signature)
 * @method static array<string, mixed> createSubscription(array<string, mixed> $terms)
 * @method static array<string, mixed> handleSubscriptionCreated(string $rawBody, string $signature, array<string, mixed> $expect)
 * @method static array<string, mixed> resolveSubscription(string $setupToken, ?string $gasPaymentMode = null, ?string $payer = null)
 * @method static array<string, mixed> finalizeSubscription(string $setupToken, string $payer, string $signature, array<string, string>|null $sponsorship = null)
 * @method static \P2Flux\ChargeResult charge(string $subscriptionRef, ?string $merchantRef = null)
 * @method static array<string, mixed> status(string $subscriptionRef)
 * @method static array<string, mixed> recoverCharge(string $subscriptionRef, int $periodIndex, array{attempted_at?: int, block?: int}|null $hint = null)
 * @method static array<string, mixed> createCancellationSession(string $subscriptionRef)
 * @method static array<string, mixed> prepareSubscriptionCancellation(string $subscriptionRef)
 * @method static array<string, mixed> prepareAllowanceRevocation(?int $contractVersion = null)
 * @method static array<string, mixed> createAllowanceRestoreSession(string $subscriptionRef)
 * @method static array<string, mixed> resolveAllowanceRestore(string $approveToken, ?string $gasPaymentMode = null)
 * @method static array<string, mixed> submitAllowanceRestore(string $approveToken, string $quote, string $permitSignature, string $networkFeeSignature, ?string $allowanceUnits = null, ?string $permitNonce = null)
 * @method static array<string, mixed> prepareRefund(array<string, mixed> $original, string $amountUnits)
 * @method static array<string, mixed> verifyRefund(array<string, mixed> $original, string $amountUnits, string $refundTxHash)
 * @method static array<string, mixed> resolveRefund(string $refundToken)
 * @method static array<string, mixed> createPaymentLink(array<string, mixed> $terms)
 * @method static array<string, mixed> openPaymentLink(string $link, ?string $payer = null)
 * @method static \P2Flux\ChargeResult subscribePaymentLink(string $link, string $subscriptionRef)
 * @method static array<string, mixed> paymentLinkStatus(array<string, string> $token)
 * @method static \P2Flux\ChargeResult collectPaymentLink(string $manage, string $subscriptionId)
 * @method static array<string, mixed> stopPaymentLink(string $manage, string $subscriptionId)
 * @method static array<string, mixed> handleNotification(string|array<string, mixed> $notification, array<string, mixed> $expect)
 * @method static array<string, mixed> verifyWebhook(string $rawBody, string $header, array{keys?: array<string, string>, tolerance_sec?: int, now?: int} $options = [])
 * @method static bool checkMerchantRef(string $reference, string $salt, string $merchantRef)
 * @method static array<string, mixed> webhookDeliveries(array{intent?: string, manage?: string} $token)
 * @method static array<string, mixed> redeliverWebhook(array{intent?: string, manage?: string} $token, string $eventId)
 * @method static array<string, mixed> rates(array{from: string, to: string} $range)
 * @method static string merchantTokenMessage(int $chainId, string $wallet, int $issuedAt, string $apiUrl)
 * @method static array<string, mixed> createMerchantToken(array{wallet: string, signature: string, issued_at: int} $proof)
 * @method static array<string, mixed> startExchangePayment(string $intent)
 * @method static array<string, mixed> exchangePaymentStatus(string $intent)
 * @method static array<string, mixed> acceptExchangePayment(string $intent, string $txHash, int $logIndex)
 * @method static array<string, mixed> setExchangeSeller(array{wallet: string, action: string, issued_at?: int, signature?: string} $request)
 * @method static array<string, mixed> exchangeSellerStatus(string $wallet)
 * @method static string exchangeOptInMessage(int $chainId, string $wallet, string $action, int $issuedAt, string $apiUrl)
 * @method static string tronMerchantTokenMessage(int $chainId, string $wallet, int $issuedAt, string $apiUrl)
 * @method static array<string, mixed> normalizeWebhookEvent(array<string, mixed> $event)
 * @method static array<string, mixed> subscriptionRegistered(array{subscription_id: string, network: 'tron'} $input)
 * @method static array<string, mixed> tronPost(string $path, array<string, mixed> $body = [])
 * @method static array<string, mixed> subscriptionBySetup(string $setup)
 * @method static array<string, mixed> redeliverSubscriptionCreated(string $setup)
 * @method static array<string, mixed>|null refundInProgress(\Throwable $e)
 * @method static array<string, mixed> paywallChallenge(string $recipient, string $price, bool $usage = false)
 * @method static array<string, mixed> paywallVerify(string $recipient, string $maxPrice, string $paymentHeader)
 * @method static array<string, mixed> paywallRedeem(string $recipient, string $price, string $paymentHeader, string $resource = '', ?string $amount = null)
 *
 * @see \P2Flux\P2FluxClient
 */
final class P2Flux extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return P2FluxClient::class;
    }
}

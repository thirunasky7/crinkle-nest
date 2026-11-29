<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin Razorpay client (Orders + Payments + Refunds REST API) driven by
 * Admin → Settings → Payment Gateway. No SDK dependency — uses Laravel's HTTP client.
 *
 * Flow: create a Razorpay order for our Order → customer pays in Checkout.js →
 * verify the signature server side (and/or via webhook) → markPaid().
 */
class Razorpay
{
    public const API = 'https://api.razorpay.com/v1';

    public function mode(): string
    {
        return setting('razorpay_mode', 'test') === 'live' ? 'live' : 'test';
    }

    public function keyId(): ?string
    {
        return trim((string) setting('razorpay_'.$this->mode().'_key_id', env('RAZORPAY_KEY_ID'))) ?: null;
    }

    protected function keySecret(): ?string
    {
        return trim((string) setting('razorpay_'.$this->mode().'_key_secret', env('RAZORPAY_KEY_SECRET'))) ?: null;
    }

    protected function webhookSecret(): ?string
    {
        return trim((string) setting('razorpay_webhook_secret', env('RAZORPAY_WEBHOOK_SECRET'))) ?: null;
    }

    public function isConfigured(): bool
    {
        return $this->keyId() && $this->keySecret();
    }

    /** Switched on in admin and has keys for the selected mode. */
    public function isEnabled(): bool
    {
        return setting('razorpay_enabled', '0') === '1' && $this->isConfigured();
    }

    public function hasWebhookSecret(): bool
    {
        return (bool) $this->webhookSecret();
    }

    /** Order total in the smallest currency unit (paise). */
    public static function amountFor(Order $order): int
    {
        return (int) round((float) $order->total * 100);
    }

    public function currency(): string
    {
        return strtoupper(setting('currency_code', 'INR'));
    }

    protected function request(string $method, string $path, array $payload = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay API keys are not set for '.$this->mode().' mode.');
        }

        $http = Http::withBasicAuth($this->keyId(), $this->keySecret())->acceptJson()->asJson()->timeout(20);
        $response = $method === 'GET' ? $http->get(self::API.$path, $payload) : $http->post(self::API.$path, $payload);

        if ($response->failed()) {
            $message = $response->json('error.description') ?: 'Razorpay request failed (HTTP '.$response->status().').';
            Log::warning('Razorpay API error', ['path' => $path, 'status' => $response->status(), 'error' => $response->json('error')]);
            throw new RuntimeException($message);
        }

        return $response->json() ?? [];
    }

    /** Create (or reuse) the Razorpay order for this order. Returns the Razorpay order id. */
    public function createOrderFor(Order $order): string
    {
        if ($order->razorpay_order_id) {
            return $order->razorpay_order_id;
        }

        $rzp = $this->request('POST', '/orders', [
            'amount' => self::amountFor($order),
            'currency' => $this->currency(),
            'receipt' => $order->order_number,
            'notes' => ['order_number' => $order->order_number, 'order_id' => (string) $order->id],
        ]);

        $order->forceFill(['razorpay_order_id' => $rzp['id']])->save();

        return $rzp['id'];
    }

    public function fetchPayment(string $paymentId): array
    {
        return $this->request('GET', '/payments/'.$paymentId);
    }

    /** Capture an authorized payment (only needed when auto-capture is off in the Razorpay dashboard). */
    public function capture(string $paymentId, int $amount): array
    {
        return $this->request('POST', '/payments/'.$paymentId.'/capture', ['amount' => $amount, 'currency' => $this->currency()]);
    }

    public function refund(string $paymentId, ?int $amount = null): array
    {
        return $this->request('POST', '/payments/'.$paymentId.'/refund', array_filter(['amount' => $amount, 'speed' => 'normal']));
    }

    /** Lightweight credentials check for the admin “Test connection” button. */
    public function ping(): void
    {
        $this->request('GET', '/orders', ['count' => 1]);
    }

    public function verifyPaymentSignature(string $razorpayOrderId, string $paymentId, string $signature): bool
    {
        $secret = $this->keySecret();

        return $secret && hash_equals(hash_hmac('sha256', $razorpayOrderId.'|'.$paymentId, $secret), $signature);
    }

    public function verifyWebhookSignature(string $body, ?string $signature): bool
    {
        $secret = $this->webhookSecret();

        return $secret && $signature && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    /**
     * Confirm a payment with Razorpay and mark the order paid.
     * Checks the payment belongs to this order and covers the full amount; captures if only authorized.
     * Idempotent: returns true only the first time an order transitions to paid.
     */
    public function confirmPayment(Order $order, string $paymentId, ?string $signature = null): bool
    {
        $payment = $this->fetchPayment($paymentId);

        if (($payment['order_id'] ?? null) !== $order->razorpay_order_id) {
            throw new RuntimeException('Payment does not belong to this order.');
        }
        if ((int) ($payment['amount'] ?? 0) !== self::amountFor($order) || strtoupper($payment['currency'] ?? '') !== $this->currency()) {
            throw new RuntimeException('Payment amount does not match the order total.');
        }
        if (($payment['status'] ?? null) === 'authorized') {
            $payment = $this->capture($paymentId, (int) $payment['amount']);
        }
        if (($payment['status'] ?? null) !== 'captured') {
            throw new RuntimeException('Payment is '.($payment['status'] ?? 'not complete').'.');
        }

        return $this->markPaid($order, $paymentId, $signature, $payment['method'] ?? null);
    }

    public function markPaid(Order $order, string $paymentId, ?string $signature = null, ?string $method = null): bool
    {
        return DB::transaction(function () use ($order, $paymentId, $signature, $method) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || in_array($locked->payment_status, ['paid', 'refunded'], true)) {
                return false;
            }

            $locked->forceFill([
                'payment_status' => 'paid',
                'status' => $locked->status === 'pending_payment' ? 'confirmed' : $locked->status,
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $signature ?? $locked->razorpay_signature,
                'payment_note' => trim('Razorpay'.($method ? ' • '.strtoupper($method) : '')),
                'paid_at' => now(),
            ])->save();

            if ($locked->coupon_code) {
                \App\Models\Coupon::where('code', $locked->coupon_code)->increment('used_count');
            }

            $order->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}

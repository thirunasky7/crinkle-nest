<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Razorpay;
use App\Support\Cart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Razorpay checkout: payment page, browser-side verification and server-to-server webhook. */
class PaymentController extends Controller
{
    public function __construct(protected Razorpay $razorpay)
    {
    }

    protected function findOwned(Request $request, string $number): Order
    {
        $order = Order::where('order_number', $number)->with('items')->firstOrFail();
        $user = $request->user();
        $allowed = ($user && ($user->is_admin || $order->user_id === $user->id))
            || in_array($order->id, session('guest_orders', []), true);
        abort_unless($allowed, 403);

        return $order;
    }

    protected function fill(string $template, Order $order): string
    {
        return str_replace('{order}', $order->order_number, $template);
    }

    /** Payment page: opens Razorpay Checkout for an order that is awaiting payment. */
    public function show(Request $request, string $number)
    {
        seo()->page('payment')->noindex();
        $order = $this->findOwned($request, $number);

        if (! $order->awaitingPayment()) {
            return redirect()->route('orders.index')->with('success', 'Order #'.$order->order_number.' is already '.strtolower($order->payment_status === 'paid' ? 'paid' : $order->statusLabel()).'.');
        }
        if (! $this->razorpay->isEnabled()) {
            return redirect()->route('orders.index')->with('error', 'Online payment is unavailable right now. Please contact us on WhatsApp to complete order #'.$order->order_number.'.');
        }

        try {
            $razorpayOrderId = $this->razorpay->createOrderFor($order);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('cart.index')->with('error', 'We could not start the payment: '.$e->getMessage());
        }

        $siteName = setting('site_name', 'Crinkle Nest');
        $logo = setting('razorpay_checkout_logo') ?: setting('logo');

        return view('pages.pay', [
            'order' => $order,
            'message' => $this->fill(setting('razorpay_pending_message', 'Complete your payment to confirm order #{order}.'), $order),
            'options' => [
                'key' => $this->razorpay->keyId(),
                'order_id' => $razorpayOrderId,
                'amount' => Razorpay::amountFor($order),
                'currency' => $this->razorpay->currency(),
                'name' => setting('razorpay_checkout_name') ?: $siteName,
                'description' => $this->fill(setting('razorpay_checkout_description', 'Order #{order}'), $order),
                'image' => $logo ? media($logo) : null,
                'prefill' => array_filter(['name' => $order->name, 'email' => $order->email, 'contact' => $order->phone]),
                'notes' => ['order_number' => $order->order_number],
                'theme' => ['color' => setting('razorpay_theme_color', '#8e4e08')],
            ],
        ]);
    }

    /** Checkout.js success handler posts here; we verify the signature and confirm with Razorpay. */
    public function verify(Request $request, string $number)
    {
        $order = $this->findOwned($request, $number);
        $data = $request->validate([
            'razorpay_payment_id' => 'required|string|max:100',
            'razorpay_order_id' => 'required|string|max:100',
            'razorpay_signature' => 'required|string|max:255',
        ]);

        if ($data['razorpay_order_id'] !== $order->razorpay_order_id
            || ! $this->razorpay->verifyPaymentSignature($order->razorpay_order_id, $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            Log::warning('Razorpay signature mismatch', ['order' => $order->order_number]);

            return redirect()->route('payment.show', $order->order_number)->with('error', 'We could not verify that payment. If money was debited, it will be confirmed automatically or refunded by Razorpay.');
        }

        try {
            $firstTime = $this->razorpay->confirmPayment($order, $data['razorpay_payment_id'], $data['razorpay_signature']);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('payment.show', $order->order_number)->with('error', 'Payment not completed: '.$e->getMessage());
        }

        $this->finishCheckout($order->fresh('items'), $firstTime);

        return redirect()->route('orders.index')->with('success', $this->fill(setting('razorpay_success_message', 'Payment received! Order #{order} is confirmed.'), $order));
    }

    /** Checkout.js "payment.failed" event — record it so the customer and admin can see why. */
    public function failed(Request $request, string $number)
    {
        $order = $this->findOwned($request, $number);
        if ($order->awaitingPayment()) {
            $reason = mb_substr((string) $request->input('reason', 'Payment failed'), 0, 110);
            $order->forceFill(['payment_status' => 'failed', 'payment_note' => 'Razorpay: '.$reason])->save();
        }

        return response()->json(['ok' => true]);
    }

    /** Server-to-server confirmation (configure in Razorpay Dashboard → Webhooks). */
    public function webhook(Request $request)
    {
        $body = $request->getContent();
        if (! $this->razorpay->verifyWebhookSignature($body, $request->header('X-Razorpay-Signature'))) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        $event = (string) $request->input('event');
        $payment = (array) $request->input('payload.payment.entity', []);
        $order = ! empty($payment['order_id']) ? Order::where('razorpay_order_id', $payment['order_id'])->first() : null;
        if (! $order) {
            return response()->json(['ok' => true, 'ignored' => 'unknown order']);
        }

        try {
            if (in_array($event, ['payment.captured', 'order.paid', 'payment.authorized'], true)) {
                $this->razorpay->confirmPayment($order, $payment['id']);
            } elseif ($event === 'payment.failed' && $order->awaitingPayment()) {
                $order->forceFill([
                    'payment_status' => 'failed',
                    'payment_note' => mb_substr('Razorpay: '.($payment['error_description'] ?? 'Payment failed'), 0, 120),
                ])->save();
            }
        } catch (Throwable $e) {
            Log::warning('Razorpay webhook not applied', ['event' => $event, 'order' => $order->order_number, 'error' => $e->getMessage()]);
        }

        return response()->json(['ok' => true]);
    }

    /** Clear the basket and fire the purchase event once payment is confirmed in this browser. */
    protected function finishCheckout(Order $order, bool $firstTime): void
    {
        Cart::clear();
        if (! $firstTime && session('tracked_purchase') === $order->order_number) {
            return;
        }
        session()->put('tracked_purchase', $order->order_number);
        track_event('purchase', [
            'transaction_id' => $order->order_number,
            'value' => (float) $order->total,
            'currency' => setting('currency_code', 'INR'),
            'shipping' => (float) $order->delivery_fee,
            'coupon' => $order->coupon_code,
            'payment_type' => 'razorpay',
            'items' => $order->items->map(fn ($i) => [
                'item_id' => (string) $i->product_id, 'item_name' => $i->name, 'price' => (float) $i->price, 'quantity' => $i->qty,
            ])->values()->all(),
        ]);
    }
}

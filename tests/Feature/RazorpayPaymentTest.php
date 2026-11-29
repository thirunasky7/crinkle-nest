<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\DeliverySlot;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected const SECRET = 'test_secret_123';

    protected const WEBHOOK_SECRET = 'whsec_abc';

    protected function enableRazorpay(): void
    {
        foreach ([
            'razorpay_enabled' => '1', 'razorpay_mode' => 'test',
            'razorpay_test_key_id' => 'rzp_test_KEY', 'razorpay_test_key_secret' => self::SECRET,
            'razorpay_webhook_secret' => self::WEBHOOK_SECRET,
        ] as $k => $v) {
            Setting::where('key', $k)->update(['value' => $v]);
        }
        Setting::flush();
    }

    protected function fakeApi(string $status = 'captured', ?int $amount = null): void
    {
        Http::fake(function ($request) use ($status, $amount) {
            if (str_ends_with($request->url(), '/orders') && $request->method() === 'POST') {
                return Http::response(['id' => 'order_RZP1', 'amount' => $request['amount'], 'currency' => 'INR', 'status' => 'created']);
            }
            if (str_contains($request->url(), '/payments/pay_1/refund')) {
                return Http::response(['id' => 'rfnd_1', 'amount' => $request['amount'] ?? 79000]);
            }
            if (str_contains($request->url(), '/payments/pay_1/capture')) {
                return Http::response(['id' => 'pay_1', 'order_id' => 'order_RZP1', 'amount' => $request['amount'], 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi']);
            }
            if (str_contains($request->url(), '/payments/pay_1')) {
                $order = Order::where('razorpay_order_id', 'order_RZP1')->first();

                return Http::response(['id' => 'pay_1', 'order_id' => 'order_RZP1', 'amount' => $amount ?? (int) round($order->total * 100), 'currency' => 'INR', 'status' => $status, 'method' => 'upi']);
            }

            return Http::response(['items' => []]);
        });
    }

    protected function checkoutOnline(): Order
    {
        $product = Product::where('name', 'Fudgy Walnut Brownie Slab')->firstOrFail();
        $this->post(route('cart.add', $product));
        $this->post(route('cart.coupon'), ['code' => 'sweetbirthday']);
        $this->patch(route('cart.update', $product), ['qty' => 2]);
        $slot = DeliverySlot::where('is_custom', false)->first();

        $res = $this->post('/checkout', [
            'name' => 'Online Buyer', 'phone' => '9999999999', 'email' => 'buyer@example.com', 'address' => '1 Lane', 'city' => 'Bangalore',
            'slot_id' => $slot->id, 'payment_method' => 'online',
        ]);
        $order = Order::where('name', 'Online Buyer')->latest('id')->firstOrFail();
        $res->assertRedirect(route('payment.show', $order->order_number));

        return $order;
    }

    public function test_without_razorpay_online_checkout_keeps_manual_flow(): void
    {
        $product = Product::firstOrFail();
        $this->post(route('cart.add', $product));
        $this->post('/checkout', ['name' => 'Manual', 'phone' => '1', 'address' => 'a', 'city' => 'b', 'payment_method' => 'online'])
            ->assertRedirect(route('orders.index'));
        $this->assertSame('confirmed', Order::where('name', 'Manual')->value('status'));
    }

    public function test_full_browser_payment_flow(): void
    {
        $this->enableRazorpay();
        $this->fakeApi();
        $usedBefore = Coupon::where('code', 'SWEETBIRTHDAY')->value('used_count');

        $order = $this->checkoutOnline();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('razorpay', $order->payment_method);
        $this->assertSame($usedBefore, Coupon::where('code', 'SWEETBIRTHDAY')->value('used_count'), 'coupon not consumed before payment');
        $this->get('/cart')->assertSee('Fudgy Walnut Brownie Slab'); // basket kept

        $this->get(route('payment.show', $order->order_number))
            ->assertOk()->assertSee('checkout.razorpay.com/v1/checkout.js', false)->assertSee('order_RZP1')->assertSee('rzp_test_KEY')
            ->assertDontSee(self::SECRET);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/orders') && $r['amount'] === 79000 && $r['receipt'] === $order->order_number);

        // Tampered signature is rejected.
        $this->post(route('payment.verify', $order->order_number), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_RZP1', 'razorpay_signature' => 'bad',
        ])->assertRedirect(route('payment.show', $order->order_number));
        $this->assertSame('pending', $order->fresh()->payment_status);

        $sig = hash_hmac('sha256', 'order_RZP1|pay_1', self::SECRET);
        $this->post(route('payment.verify', $order->order_number), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_RZP1', 'razorpay_signature' => $sig,
        ])->assertRedirect(route('orders.index'))->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('pay_1', $order->razorpay_payment_id);
        $this->assertNotNull($order->paid_at);
        $this->assertSame($usedBefore + 1, Coupon::where('code', 'SWEETBIRTHDAY')->value('used_count'));
        $this->get('/cart')->assertSee('Your basket is waiting');

        // Late webhook for the same payment is idempotent.
        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_RZP1']]]]);
        $this->call('POST', '/razorpay/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK_SECRET)], $body)->assertOk();
        $this->assertSame($usedBefore + 1, Coupon::where('code', 'SWEETBIRTHDAY')->value('used_count'));
    }

    public function test_webhook_marks_order_paid_and_rejects_bad_signature(): void
    {
        $this->enableRazorpay();
        $this->fakeApi('authorized');
        $order = $this->checkoutOnline();
        $this->get(route('payment.show', $order->order_number))->assertOk();

        $body = json_encode(['event' => 'payment.authorized', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_RZP1']]]]);
        $this->call('POST', '/razorpay/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'nope'], $body)->assertStatus(400);
        $this->assertSame('pending', $order->fresh()->payment_status);

        $this->call('POST', '/razorpay/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, self::WEBHOOK_SECRET)], $body)->assertOk();
        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/payments/pay_1/capture'));
    }

    public function test_amount_mismatch_is_not_marked_paid(): void
    {
        $this->enableRazorpay();
        $this->fakeApi('captured', 100);
        $order = $this->checkoutOnline();
        $this->get(route('payment.show', $order->order_number));

        $sig = hash_hmac('sha256', 'order_RZP1|pay_1', self::SECRET);
        $this->post(route('payment.verify', $order->order_number), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_RZP1', 'razorpay_signature' => $sig,
        ])->assertRedirect(route('payment.show', $order->order_number));
        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_admin_payment_settings_and_refund(): void
    {
        $admin = User::where('email', 'admin@crinklenest.com')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.settings', ['group' => 'payment']))
            ->assertOk()->assertSee('Razorpay')->assertSee(route('payment.webhook'));

        $this->post(route('admin.settings.save'), ['group' => 'payment', 'values' => [
            'razorpay_enabled' => '1', 'razorpay_mode' => 'test', 'razorpay_test_key_id' => 'rzp_test_KEY', 'razorpay_test_key_secret' => 'sek',
        ]])->assertSessionHas('success');
        // Blank secret keeps the saved one; invalid mode is ignored.
        $this->post(route('admin.settings.save'), ['group' => 'payment', 'values' => [
            'razorpay_enabled' => '1', 'razorpay_mode' => 'bogus', 'razorpay_test_key_id' => 'rzp_test_KEY', 'razorpay_test_key_secret' => '',
        ]]);
        $this->assertSame('sek', Setting::where('key', 'razorpay_test_key_secret')->value('value'));
        $this->assertSame('test', Setting::where('key', 'razorpay_mode')->value('value'));
        $this->get(route('admin.settings', ['group' => 'payment']))->assertDontSee('value="sek"', false);

        $this->fakeApi();
        $order = Order::firstOrFail();
        $order->forceFill(['payment_status' => 'paid', 'razorpay_order_id' => 'order_RZP1', 'razorpay_payment_id' => 'pay_1'])->save();
        $this->get(route('admin.orders.show', $order))->assertSee('Refund via Razorpay');
        $this->post(route('admin.orders.refund', $order))->assertSessionHas('success');
        $this->assertSame('refunded', $order->fresh()->payment_status);
    }
}

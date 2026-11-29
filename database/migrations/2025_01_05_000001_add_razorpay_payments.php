<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Razorpay online payments: gateway references on orders, plus the
 * Admin → Settings → Payment Gateway group.
 *
 * Settings are inserted here (insertOrIgnore) rather than in SettingSeeder,
 * because the seeder uses updateOrCreate and re-seeding would wipe saved API keys.
 */
return new class extends Migration
{
    // [key, label, value, type, help]
    protected array $rows = [
        ['razorpay_enabled', 'Enable Razorpay online payments', '0', 'boolean', 'When on, the “Pay Online” checkout button opens Razorpay (UPI, cards, netbanking, wallets). When off, Pay Online orders fall back to the manual payment-link message.'],
        ['razorpay_mode', 'Mode', 'test', 'select', 'Use Test mode with test keys until you have placed a successful test order.'],
        ['razorpay_test_key_id', 'Test Key ID', null, 'text', 'Starts with rzp_test_. Razorpay Dashboard → Account & Settings → API Keys (Test mode).'],
        ['razorpay_test_key_secret', 'Test Key Secret', null, 'secret', 'Stored on the server only. Leave blank to keep the saved value.'],
        ['razorpay_live_key_id', 'Live Key ID', null, 'text', 'Starts with rzp_live_. Generate it in Live mode on the Razorpay Dashboard.'],
        ['razorpay_live_key_secret', 'Live Key Secret', null, 'secret', 'Stored on the server only. Leave blank to keep the saved value.'],
        ['razorpay_webhook_secret', 'Webhook secret', null, 'secret', 'The secret you type when creating the webhook in Razorpay (events: payment.captured, payment.failed, order.paid). Lets orders be marked paid even if the customer closes the browser.'],
        ['razorpay_checkout_name', 'Name shown in the payment popup', null, 'text', 'Defaults to the site name.'],
        ['razorpay_checkout_description', 'Description shown in the payment popup', 'Order #{order}', 'text', '{order} is replaced with the order number.'],
        ['razorpay_checkout_logo', 'Logo in the payment popup', null, 'image', 'Square image works best. Defaults to the site logo.'],
        ['razorpay_theme_color', 'Popup accent colour', '#8e4e08', 'color', null],
        ['razorpay_success_message', 'Message after a successful payment', 'Payment received! Order #{order} is confirmed and our bakers are on it.', 'textarea', '{order} is replaced with the order number.'],
        ['razorpay_pending_message', 'Message on the payment page', 'Complete your payment to confirm order #{order}. Your basket is saved until payment succeeds.', 'textarea', '{order} is replaced with the order number.'],
    ];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('razorpay_order_id')->nullable()->index()->after('payment_note');
            $table->string('razorpay_payment_id')->nullable()->index()->after('razorpay_order_id');
            $table->string('razorpay_signature')->nullable()->after('razorpay_payment_id');
            $table->timestamp('paid_at')->nullable()->after('razorpay_signature');
            $table->timestamp('refunded_at')->nullable()->after('paid_at');
        });

        foreach ($this->rows as $sort => [$key, $label, $value, $type, $help]) {
            DB::table('settings')->insertOrIgnore([
                'key' => $key, 'label' => $label, 'value' => $value, 'type' => $type, 'help' => $help,
                'group' => 'payment', 'sort' => $sort, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::forget('site_settings');
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature', 'paid_at', 'refunded_at']);
        });
        DB::table('settings')->whereIn('key', array_column($this->rows, 0))->delete();
        Cache::forget('site_settings');
    }
};

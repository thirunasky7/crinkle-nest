@extends('layouts.app')

@section('title', 'Complete Payment · #'.$order->order_number)

@section('content')
<div class="relative w-full overflow-hidden">
    <div class="absolute -top-24 right-1/4 w-96 h-96 bg-secondary-fixed/40 rounded-full blur-3xl pointer-events-none -z-10"></div>
    <div class="max-w-xl mx-auto px-margin-mobile md:px-margin pt-6 md:pt-10 pb-space-xl">
        <div class="bg-surface-container-lowest rounded-2xl p-space-md md:p-space-lg shadow-[0_4px_20px_-2px_rgba(61,35,20,0.06)] flex flex-col gap-space-md">
            <div class="flex items-center gap-space-sm">
                <div class="w-12 h-12 rounded-full bg-secondary-fixed flex items-center justify-center text-on-secondary-fixed shrink-0"><span class="material-symbols-outlined">lock</span></div>
                <div>
                    <h1 class="font-headline-md text-headline-md text-primary font-serif">Complete your payment</h1>
                    <p class="font-body-sm text-body-sm text-on-surface-variant">Order #{{ $order->order_number }}</p>
                </div>
            </div>

            <p class="font-body-md text-body-md text-on-surface">{{ $message }}</p>

            @if($order->payment_status === 'failed' && $order->payment_note)
            <div class="p-space-sm rounded-xl bg-error-container text-on-error-container font-body-sm text-body-sm flex items-start gap-2"><span class="material-symbols-outlined text-[18px]">error</span>Last attempt: {{ $order->payment_note }}</div>
            @endif

            <div class="rounded-xl bg-surface-container-low p-space-sm divide-y divide-surface-container">
                @foreach($order->items as $it)
                <div class="flex justify-between gap-3 py-1.5 font-body-sm text-body-sm"><span class="text-on-surface">{{ $it->name }} × {{ $it->qty }}</span><span class="text-on-surface-variant">{{ money($it->total) }}</span></div>
                @endforeach
                @if($order->delivery_fee > 0)<div class="flex justify-between py-1.5 font-body-sm text-body-sm"><span>Delivery</span><span>{{ money($order->delivery_fee) }}</span></div>@endif
                @if($order->discount > 0)<div class="flex justify-between py-1.5 font-body-sm text-body-sm text-secondary"><span>Discount{{ $order->coupon_code ? ' ('.$order->coupon_code.')' : '' }}</span><span>-{{ money($order->discount) }}</span></div>@endif
                <div class="flex justify-between pt-2 font-title-md text-title-md text-primary font-bold"><span>Amount to pay</span><span>{{ money($order->total) }}</span></div>
            </div>

            <button id="rzpPay" type="button" class="w-full py-space-sm px-space-md bg-secondary text-on-secondary rounded-full font-label-lg text-label-lg flex items-center justify-center gap-2 shadow-[0_8px_20px_rgba(142,78,8,0.28)] hover:bg-primary hover:text-on-primary transition-all duration-300">
                <span class="material-symbols-outlined text-[20px]">credit_card</span>
                <span>Pay {{ money($order->total) }}</span>
            </button>
            <p id="rzpStatus" class="font-body-sm text-[12px] text-center text-on-surface-variant" aria-live="polite">Secured by Razorpay · UPI, cards, netbanking &amp; wallets</p>

            <div class="flex flex-wrap justify-center gap-space-sm font-label-md text-label-md">
                <a href="{{ route('cart.index') }}" class="text-on-surface-variant hover:text-primary underline underline-offset-4">Back to basket</a>
                <a href="{{ wa_link('Hi! I need help paying for order #'.$order->order_number) }}" target="_blank" rel="noopener" class="text-secondary hover:text-primary underline underline-offset-4">Need help? WhatsApp us</a>
            </div>

            <form id="rzpVerify" method="POST" action="{{ route('payment.verify', $order->order_number) }}" class="hidden">
                @csrf
                <input type="hidden" name="razorpay_payment_id">
                <input type="hidden" name="razorpay_order_id">
                <input type="hidden" name="razorpay_signature">
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function () {
    var btn = document.getElementById('rzpPay');
    var status = document.getElementById('rzpStatus');
    var form = document.getElementById('rzpVerify');
    var failedUrl = @json(route('payment.failed', $order->order_number));
    var csrf = @json(csrf_token());
    var options = @json($options, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (typeof Razorpay === 'undefined') {
        status.textContent = 'The payment window could not load. Check your connection or ad blocker and refresh this page.';
        btn.disabled = true;
        return;
    }

    options.handler = function (res) {
        btn.disabled = true;
        status.textContent = 'Payment received — confirming your order…';
        form.razorpay_payment_id.value = res.razorpay_payment_id;
        form.razorpay_order_id.value = res.razorpay_order_id;
        form.razorpay_signature.value = res.razorpay_signature;
        form.submit();
    };
    options.modal = { ondismiss: function () { status.textContent = 'Payment window closed. Your order is saved — tap Pay to try again.'; } };

    var rzp = new Razorpay(options);
    rzp.on('payment.failed', function (res) {
        var reason = (res.error && (res.error.description || res.error.reason)) || 'Payment failed';
        status.textContent = reason + ' — you can try again.';
        fetch(failedUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: JSON.stringify({ reason: reason }) }).catch(function () {});
    });

    btn.addEventListener('click', function () { rzp.open(); });
    rzp.open();
})();
</script>
@endpush

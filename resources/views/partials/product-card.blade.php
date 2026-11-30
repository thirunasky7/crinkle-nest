{{-- $product, $variant: trending|category, $priceLabel (optional), $buttonText, $extraClass --}}
@php
    $isTrending = ($variant ?? 'category') === 'trending';
    $outer = $isTrending
        ? 'w-[200px] sm:w-[280px] md:w-[320px] bg-surface-container-lowest shadow-[0_4px_20px_-2px_rgba(61,35,20,0.06)] hover:shadow-[0_12px_32px_-4px_rgba(61,35,20,0.12)]'
        : 'w-[165px] sm:w-[270px] md:w-[300px] bg-surface-container-low shadow-[0_4px_20px_-2px_rgba(61,35,20,0.05)] hover:bg-surface-container-lowest hover:shadow-[0_10px_28px_-4px_rgba(61,35,20,0.1)]';
@endphp
{{-- Card is a full-height column: image, then a title/description block with reserved line heights,
     then the price/actions row pinned to the bottom, so cards in the same row line up. --}}
<div class="snap-start shrink-0 {{ $outer }} rounded-2xl p-2.5 sm:p-4 flex flex-col h-full transition-all {{ $extraClass ?? '' }}">
    <div class="relative rounded-2xl sm:rounded-xl overflow-hidden {{ $isTrending ? 'aspect-[4/3]' : 'aspect-square sm:aspect-[4/3]' }} mb-2.5 sm:mb-4 bg-surface-container">
        <img class="w-full h-full object-cover" alt="{{ $product->image_alt ?: $product->name }}" src="{{ media($product->image) }}" loading="lazy"/>
        @if($product->badge)
            <span class="absolute top-2 left-2 sm:top-3 sm:left-3 max-w-[calc(100%-1rem)] truncate px-2 sm:px-2.5 py-0.5 rounded-full {{ $product->badgeClasses() }} font-label-sm text-[10px] leading-[16px] sm:text-label-sm shadow-sm">{{ $product->badge }}</span>
        @endif
    </div>
    <h3 class="font-headline-sm text-headline-sm text-primary line-clamp-2 min-h-[46px] sm:min-h-[60px] text-left">{{ $product->name }}</h3>
    <p class="font-body-sm text-[12px] leading-[17px] sm:text-body-sm text-on-surface-variant mt-1 sm:mt-1.5 line-clamp-2 min-h-[34px] sm:min-h-[40px] text-left">{{ $product->short_description }}</p>
    <div class="mt-auto pt-2.5 sm:pt-4 flex items-center justify-between gap-1.5">
        <div class="min-w-0 flex flex-col justify-center leading-none">
            <span class="font-label-sm text-label-sm text-on-surface-variant hidden sm:block mb-1">{{ $product->price_label ?: ($priceLabel ?? 'Price') }}</span>
            <span class="font-title-md text-[16px] leading-[20px] sm:text-title-md text-primary font-bold whitespace-nowrap">{{ money($product->price) }}</span>
        </div>
        <div class="flex items-center gap-1.5 shrink-0">
            @if(setting('show_add_to_basket', '1') === '1')
            <form method="POST" action="{{ route('cart.add', $product) }}" class="flex">
                @csrf
                <button type="submit" aria-label="Add {{ $product->name }} to basket" title="Add to basket" class="w-9 h-9 rounded-full bg-surface-container-high text-primary hover:bg-secondary hover:text-on-secondary active:scale-95 transition-all flex items-center justify-center shadow-sm"><span class="material-symbols-outlined text-[18px] leading-none">add_shopping_cart</span></button>
            </form>
            @endif
            <a aria-label="Order {{ $product->name }} on WhatsApp" class="h-9 min-w-[36px] sm:px-3.5 {{ $isTrending ? 'sm:px-4 gap-1.5' : 'gap-1' }} rounded-full bg-whatsapp text-white font-label-md text-label-md leading-none shadow-sm hover:bg-whatsapp-dark active:scale-95 transition-all inline-flex items-center justify-center" href="{{ $product->whatsappLink() }}" rel="noopener noreferrer" target="_blank">
                <span class="material-symbols-outlined text-[17px] leading-none">chat</span><span class="hidden sm:inline">{{ $buttonText ?? ($isTrending ? 'Order' : 'WhatsApp') }}</span>
            </a>
        </div>
    </div>
</div>

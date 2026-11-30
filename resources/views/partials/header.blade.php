@php
    $navItems = \App\Models\Menu::at('header');
    $cartCount = \App\Support\Cart::count();
    $activeCls = 'whitespace-nowrap px-space-md py-space-xs rounded-full transition-all bg-surface-container-high text-primary font-bold shadow-sm';
    $idleCls = 'whitespace-nowrap px-space-md py-space-xs rounded-full font-label-lg text-label-lg text-on-surface-variant hover:text-on-surface hover:bg-surface-container transition-all';
@endphp
<header class="fixed top-0 inset-x-0 z-50 bg-surface/85 backdrop-blur-xl shadow-[0_4px_20px_-2px_rgba(61,35,20,0.05),0_2px_6px_-1px_rgba(200,125,56,0.04)]">
    @if($promoBar ?? false)
        @php
            $promoHref = setting('promo_bar_link') ? link_to_url(setting('promo_bar_link')) : null;
            $promoCls = 'h-8 lg:h-9 bg-primary text-on-primary flex items-center justify-center px-4 font-label-md text-label-md text-center hover:bg-primary-container transition-colors';
        @endphp
        @if($promoHref)
            <a href="{{ $promoHref }}" class="{{ $promoCls }}" @if(str_starts_with($promoHref, 'http')) target="_blank" rel="noopener noreferrer" @endif onclick="window.cnTrack && cnTrack('select_promotion', {promotion_name: @js(setting('promo_bar_text'))})">
                <span class="material-symbols-outlined text-[16px] text-secondary-container mr-1.5 hidden sm:inline">campaign</span><span class="truncate">{{ setting('promo_bar_text') }}</span>
            </a>
        @else
            <div class="{{ $promoCls }}"><span class="material-symbols-outlined text-[16px] text-secondary-container mr-1.5 hidden sm:inline">campaign</span><span class="truncate">{{ setting('promo_bar_text') }}</span></div>
        @endif
    @endif
    <div class="h-14 lg:h-20 max-w-[1280px] mx-auto px-4 md:px-margin flex items-center justify-between gap-space-sm lg:gap-space-md">
        <div class="flex items-center gap-space-sm">
            @if(setting('logo'))
                <a href="{{ route('home') }}"><img alt="{{ setting('site_name', 'Crinkle Nest') }} Logo" class="h-7 lg:h-8 w-auto object-contain rounded-md" src="{{ media(setting('logo')) }}"/></a>
            @endif
            <a class="flex flex-col" href="{{ route('home') }}">
                <span class="font-headline-sm text-headline-sm text-primary leading-none tracking-tight whitespace-nowrap max-lg:!text-[18px]">{{ setting('site_name', 'Crinkle Nest') }}</span>
                @if(setting('site_tagline'))<span class="font-label-sm text-label-sm text-secondary tracking-widest uppercase mt-0.5 whitespace-nowrap max-lg:!text-[9.5px] max-lg:!leading-[12px]">{{ setting('site_tagline') }}</span>@endif
            </a>
        </div>
        <nav class="hidden lg:flex items-center gap-space-xs bg-surface-container-low/70 p-1.5 rounded-full shadow-[0_2px_8px_rgba(61,35,20,0.03)]">
            @foreach($navItems as $item)
                <a @if($item->isCurrent()) aria-current="page" @endif class="{{ $item->isCurrent() ? $activeCls : $idleCls }}" href="{{ $item->href() }}" @if($item->new_tab) target="_blank" rel="noopener noreferrer" @endif>{{ $item->label }}</a>
            @endforeach
        </nav>
        <div class="flex items-center gap-1.5 lg:gap-space-sm">
            {{-- App-bar action on phones: chat on WhatsApp (replaces the floating bubble there) --}}
            <a aria-label="Chat on WhatsApp" class="lg:hidden w-10 h-10 rounded-full bg-whatsapp text-white flex items-center justify-center shadow-[0_4px_12px_-2px_rgba(30,126,72,0.4)] active:scale-95 transition-transform" href="{{ wa_link() }}" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" class="w-[20px] h-[20px]" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35M12.05 21.5h-.01a9.4 9.4 0 0 1-4.8-1.31l-.34-.2-3.57.93.95-3.48-.22-.36a9.4 9.4 0 0 1-1.44-5.01c0-5.2 4.24-9.44 9.45-9.44a9.4 9.4 0 0 1 9.44 9.45c0 5.2-4.24 9.43-9.45 9.43m8.04-17.47A11.3 11.3 0 0 0 12.05.7C5.78.7.68 5.8.68 12.06c0 2 .52 3.96 1.52 5.68L.58 23.7l6.1-1.6a11.3 11.3 0 0 0 5.37 1.37h.01c6.26 0 11.36-5.1 11.37-11.36 0-3.04-1.18-5.89-3.33-8.04"/></svg></a>
            @if(setting('header_cta_text'))
                <a class="hidden xl:inline-flex whitespace-nowrap items-center gap-space-xs px-space-md py-space-xs bg-secondary text-on-secondary rounded-full font-label-lg text-label-lg shadow-[0_4px_16px_rgba(142,78,8,0.25)] hover:bg-primary hover:text-on-primary transition-all duration-300 transform hover:-translate-y-0.5" href="{{ wa_link() }}" rel="noopener noreferrer" target="_blank"><span class="material-symbols-outlined text-[18px]">chat</span><span>{{ setting('header_cta_text') }}</span></a>
            @endif
            <a aria-label="Basket" class="hidden lg:flex relative w-9 h-9 rounded-full bg-surface-container-high text-primary flex items-center justify-center hover:bg-secondary hover:text-on-secondary transition-all" href="{{ route('cart.index') }}">
                <span class="material-symbols-outlined text-[20px]">shopping_basket</span>
                @if($cartCount)
                    <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-secondary text-on-secondary text-[10px] font-bold flex items-center justify-center">{{ $cartCount }}</span>
                @endif
            </a>
            <a aria-label="User Profile &amp; Preferences" class="hidden lg:flex group relative items-center justify-center p-0.5 rounded-full hover:ring-2 hover:ring-secondary/40 transition-all" href="{{ auth()->check() ? route('profile.index') : route('login') }}">
                @if(auth()->check() && auth()->user()->avatar)
                    <img class="w-9 h-9 rounded-full object-cover" src="{{ media(auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}">
                @else
                    <div class="w-9 h-9 rounded-full bg-primary flex items-center justify-center shadow-sm group-hover:bg-primary-container transition-colors"><span class="material-symbols-outlined text-on-primary text-[20px]">person</span></div>
                @endif
            </a>
            <button aria-label="More pages" aria-expanded="false" aria-controls="mobileMenu" id="mobileMenuToggle" class="lg:hidden w-10 h-10 flex items-center justify-center text-primary bg-surface-container-high rounded-full active:scale-95 transition-transform" type="button"><span class="material-symbols-outlined text-[22px]">more_horiz</span></button>
        </div>
    </div>
    <div id="mobileMenu" class="hidden lg:hidden px-4 pb-4">
        <nav class="flex flex-col gap-1 bg-surface-container-low rounded-2xl p-2 shadow-sm">
            @foreach($navItems as $item)
                <a class="{{ $item->isCurrent() ? $activeCls : $idleCls }} py-2.5" href="{{ $item->href() }}">{{ $item->label }}</a>
            @endforeach
            @if(setting('header_cta_text'))
                <a class="mt-1 inline-flex items-center justify-center gap-space-xs px-space-md py-2.5 bg-secondary text-on-secondary rounded-full font-label-lg text-label-lg" href="{{ wa_link() }}" target="_blank" rel="noopener noreferrer"><span class="material-symbols-outlined text-[18px]">chat</span>{{ setting('header_cta_text') }}</a>
            @endif
        </nav>
    </div>
</header>

@php
    // Tabs come from Admin → Menus → "Mobile: bottom tab bar". If none are set up yet,
    // fall back to the standard app tabs so phones always get app-style navigation.
    $tabs = \App\Models\Menu::at('mobile_tabbar')->take(5);
    if ($tabs->isEmpty()) {
        $tabs = collect([
            ['Home', 'home', '/', '/'],
            ['Menu', 'restaurant_menu', '/menu', 'menu'],
            ['Basket', 'shopping_basket', '/cart', 'cart'],
            ['Orders', 'receipt_long', '/orders', 'orders'],
            ['Profile', 'person', '/profile', 'profile'],
        ])->map(fn ($t) => new \App\Models\Menu(['label' => $t[0], 'icon' => $t[1], 'url' => $t[2], 'match' => $t[3]]));
    }
    $cartCount = \App\Support\Cart::count();
    $user = auth()->user();
@endphp
<nav class="lg:hidden fixed bottom-0 inset-x-0 z-50 pb-safe bg-surface/95 backdrop-blur-xl border-t border-surface-container shadow-[0_-6px_24px_-6px_rgba(61,35,20,0.12)]" aria-label="App navigation">
    <div class="grid h-[64px] max-w-md mx-auto" style="grid-template-columns: repeat({{ $tabs->count() }}, minmax(0, 1fr));">
        @foreach($tabs as $tab)
            @php
                $active = $tab->isCurrent();
                $isCart = str_contains((string) $tab->url, 'cart');
                $isProfile = str_contains((string) $tab->url, 'profile');
            @endphp
            @if($isCart)
                {{-- Raised centre basket button with live item count --}}
                <a href="{{ $tab->href() }}" @if($active) aria-current="page" @endif aria-label="{{ $tab->label }}{{ $cartCount ? ', '.$cartCount.' '.\Illuminate\Support\Str::plural('item', $cartCount) : ', empty' }}"
                   class="cn-tab relative flex flex-col items-center justify-end pb-1.5 gap-1">
                    <span class="absolute -top-5 left-1/2 -translate-x-1/2 w-14 h-14 rounded-full flex items-center justify-center ring-4 ring-surface shadow-[0_8px_20px_-4px_rgba(142,78,8,0.45)] transition-colors {{ $active ? 'bg-primary text-on-primary' : 'bg-secondary text-on-secondary' }}">
                        <span class="material-symbols-outlined text-[26px]" style="font-variation-settings: 'FILL' 1;">{{ $tab->icon ?: 'shopping_basket' }}</span>
                        <span data-cart-badge="{{ $cartCount }}" class="{{ $cartCount ? 'flex' : 'hidden' }} absolute -top-1 -right-1 min-w-[22px] h-[22px] px-1.5 rounded-full bg-primary-container text-on-primary text-[11px] font-bold items-center justify-center ring-2 ring-surface">{{ $cartCount > 99 ? '99+' : $cartCount }}</span>
                    </span>
                    <span class="text-[10.5px] leading-none {{ $active ? 'font-bold text-primary' : 'font-semibold text-secondary' }}">{{ $tab->label }}</span>
                </a>
            @else
                <a href="{{ $tab->href() }}" @if($tab->new_tab) target="_blank" rel="noopener noreferrer" @endif @if($active) aria-current="page" @endif
                   class="cn-tab relative flex flex-col items-center justify-center gap-1 {{ $active ? 'text-primary' : 'text-on-surface-variant' }}">
                    <span class="relative flex items-center justify-center w-14 h-8 rounded-full transition-colors {{ $active ? 'bg-secondary-fixed' : '' }}">
                        @if($isProfile && $user && $user->avatar)
                            <img src="{{ media($user->avatar) }}" alt="" class="w-6 h-6 rounded-full object-cover {{ $active ? 'ring-2 ring-primary' : '' }}">
                        @else
                            <span class="material-symbols-outlined text-[23px]" style="font-variation-settings: 'FILL' {{ $active ? 1 : 0 }};">{{ $tab->icon ?: 'circle' }}</span>
                        @endif
                    </span>
                    <span class="text-[10.5px] leading-none {{ $active ? 'font-bold' : 'font-medium' }}">{{ $tab->label }}</span>
                </a>
            @endif
        @endforeach
    </div>
</nav>
<script>
    // Bounce the basket badge when the item count goes up (e.g. right after "Add to basket").
    (function () {
        var b = document.querySelector('[data-cart-badge]');
        if (!b) return;
        var now = parseInt(b.getAttribute('data-cart-badge'), 10) || 0, prev = null;
        try { prev = parseInt(sessionStorage.getItem('cnCartCount'), 10); sessionStorage.setItem('cnCartCount', now); } catch (e) {}
        if (prev !== null && !isNaN(prev) && now > prev) b.classList.add('cn-bump');
    })();
</script>

{{--
    Redwood — Oracle Fusion Cloud-এর নিজের খোলস (25D "Home with Ask Oracle"; ১ ডিসেম্বর ২০২৬)।

    ── আসলটার মতো (CHECKLIST R1) ───────────────────────────────────────────
    গাঢ় ৪০px হেডার (#312d2a): বাঁয়ে ≡ (Navigator), তারপর লোগো; ডানে হোম, ঘণ্টা, ছবি। বাঁয়ের রেল নেই, নিচের বার নেই।
    ⓘ লোগো ABOS-এর — Oracle-এর নাম বা লোগো কোথাও নয়। বাকি সব (খোঁজা, কোম্পানি, ঘণ্টা, প্রোফাইল) শেয়ার করা টপবারের নিজের;
      এখানে কেবল যা Fusion-এর নিজের, আর গড়ন [[resources/css/redwood-look.css]]-এ, কেবল `[data-ui='redwood']`-এ।
    ⓘ আগের ৪px ইটরঙা পটি আর স্প্রিংবোর্ড উঠে গেছে — আসল Redwood-এ (25D) ওগুলো নেই (মালিক, ১ ডিসেম্বর ২০২৬: "100% সেই রকম")।

    ── Navigator কেন `popover` ──────────────────────────────────────────────
    HTML-এর নিজের popover উপরের স্তরে আঁকে (কিছুতে কাটা পড়ে না), Esc আর বাইরে চাপলে বন্ধ, কীবোর্ডে চলে — জাভাস্ক্রিপ্ট ছাড়া।
    দলের মাথা Fusion-এর (My Client Groups, Sales …), নিচে work area (ABOS মডিউল) — চাপলে তার পাতাগুলো খোলে (`<details>`)।
--}}

@if ($region === 'topbar-start')
    <button type="button" popovertarget="rw-navigator" data-rw-nav-btn class="rw-nav-btn"
            aria-label="{{ __('redwood.navigator') }}" title="{{ __('redwood.navigator') }}">
        <svg viewBox="0 0 16 16" class="size-4" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h12" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
    </button>
    <a href="{{ route('dashboard') }}" data-rw-header class="rw-brand">
        <img src="{{ asset('brand/abos-logo-lockup-transparent.png') }}" alt="abos" class="rw-logo">
    </a>
@endif


@if ($region === 'overlay')
    <div id="rw-navigator" popover data-rw-navigator class="rw-navigator" role="dialog" aria-label="{{ __('redwood.navigator') }}">
        <div class="rw-navigator-head">
            <a href="{{ route('dashboard') }}" class="rw-navigator-home">{{ __('redwood.home') }}</a>
            <button type="button" popovertarget="rw-navigator" popovertargetaction="hide" class="rw-navigator-close" aria-label="{{ __('redwood.close') }}">
                <svg viewBox="0 0 16 16" class="size-4" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            </button>
        </div>
        <nav aria-label="{{ __('redwood.navigator') }}">
            @foreach (\App\Core\Support\RedwoodLook::groups($menu) as $group)
                <section class="rw-nav-group" data-rw-group="{{ $group['key'] }}">
                    <h2 class="rw-nav-group-title">{{ $group['label'] }}</h2>
                    @foreach ($group['areas'] as $area)
                        <details class="rw-nav-area" @if ($area['active']) open @endif>
                            <summary @class(['rw-nav-area-title', 'is-on' => $area['active']])>{{ $area['label'] }}</summary>
                            <div class="rw-nav-rows">
                                @foreach ($area['rows'] as $row)
                                    <a @if (! empty($row['url']) && ! ($row['planned'] ?? false)) href="{{ $row['url'] }}" @else aria-disabled="true" @endif
                                       @class(['rw-nav-row', 'is-on' => $row['active'] ?? false])
                                       @if ($row['active'] ?? false) aria-current="page" @endif>{{ $row['label'] }}</a>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </section>
            @endforeach
        </nav>
    </div>
@endif

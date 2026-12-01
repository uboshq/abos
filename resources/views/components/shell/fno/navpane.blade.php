{{--
    ⭐ F&O-র navigation pane — Microsoft-এর নিজের ছবি (`navpaneexpanded`): Favorites · Recent · Workspaces · Modules; মডিউলে চাপলে
    ডানে তার পাতা — উপরে "Workspaces"-এর টালি, তারপর দলগুলো (বিষয়, "Inquiries and reports", "Setup")।

    ⓘ খোলা/বন্ধ লুকানো checkbox/radio-তে, CSS `:has()` দিয়ে — জাভাস্ক্রিপ্ট ছাড়া। ⓘ সারিগুলো ABOS-এর নিজের মেনু থেকে, একই অনুমতিতে
    ([[\App\Core\Support\FnoLook::modules()]]); মেনুতে যা নেই তা এখানেও নেই। ⛔ ABOS-এর নিজের তিন রূপে এই ফাইলটা ডাকাই হয় না।
--}}
@php
    $fnoModules = \App\Core\Support\FnoLook::modules($menu ?? []);
    $fnoWorkspaces = collect($fnoModules)->flatMap(fn ($m) => $m['groups'][__('fno.grp_workspaces')] ?? [])->filter(fn ($i) => ! empty($i['url']))->values();
@endphp

<div data-fno-pane id="fno-site-map" class="fno-pane" role="navigation" aria-label="{{ __('dynamic.all_menus') }}">
    <details class="fno-pane-sec">
        <summary>{{ __('fno.nav_favorites') }}</summary>
        <p class="fno-pane-note">{{ __('fno.nav_favorites_empty') }}</p>
    </details>
    {{-- ⓘ "Recent" — F&O-র ছবিতে আছে; ABOS শেষ খোলা পাতার তালিকা রাখে না, তাই খালি অংশটাই দেখায় (বানানো নয়) --}}
    <details class="fno-pane-sec">
        <summary>{{ __('fno.nav_recent') }}</summary>
    </details>
    <details class="fno-pane-sec">
        <summary>{{ __('fno.nav_workspaces') }}</summary>
        @foreach ($fnoWorkspaces as $item)
            <a href="{{ $item['url'] }}" class="fno-pane-link">{{ $item['label'] }}</a>
        @endforeach
    </details>
    <details class="fno-pane-sec" open>
        <summary>{{ __('fno.nav_modules') }}</summary>
        {{-- ⓘ মডিউলের রেডিওগুলো এক দল, নামসহ (২ ডিসেম্বর ২০২৬, web-design-guidelines) --}}
        <div role="radiogroup" aria-label="{{ __('fno.nav_modules') }}">
        @foreach ($fnoModules as $i => $module)
            <input type="radio" name="fno-mod" id="fno-mod-{{ $module['key'] }}" class="sr-only fno-mod-radio" data-fno-mod="{{ $module['key'] }}">
            <label for="fno-mod-{{ $module['key'] }}" class="fno-pane-mod">{{ $module['label'] }}</label>
            <div class="fno-flyout" data-fno-flyout="{{ $module['key'] }}">
                <p class="fno-flyout-title">{{ $module['label'] }}</p>
                <div class="fno-flyout-cols">
                    @foreach ($module['groups'] as $title => $items)
                        <div class="fno-flyout-group">
                            <p class="fno-flyout-head">{{ $title }}</p>
                            @foreach ($items as $item)
                                <a @if ($item['url']) href="{{ $item['url'] }}" @else aria-disabled="true" @endif
                                   @class(['fno-flyout-link', 'is-on' => $item['active'] ?? false])
                                   @if ($item['active'] ?? false) aria-current="page" @endif>{{ $item['label'] }}</a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
        </div>
    </details>
</div>

{{--
    ⭐ Redwood রূপের হোম — Oracle Fusion 25D "Home with Ask Oracle" (CHECKLIST R2): গাঢ় #201e1c পটিতে পুরো চওড়ার "Ask …" ঘর,
    নিচে product map — Navigator-এর একই দল, প্রতিটা work area একটা টিল টালি (#1c4651 / #2d5a66 / #376a76 / #407986), মোটা সাদা নাম।

    ⛔ একটাও সংখ্যা বাদ নয়: এই ফাইলটা [[workspace.home]]-এর ভিতর থেকে `@include` হয় — হোমের বাকি অংশ (চার্ট, সূচক, টাকার বাক্স,
    করণীয়) এর নিচে থেকেই যায়। টালিগুলো একই `$menu` থেকে ([[\App\Core\Support\RedwoodLook::groups()]]), একই অনুমতিতে।
    ⓘ "Ask" ঘরটা ABOS-এর কোপাইলটের প্রশ্নের পাতায় যায় (চাবি না থাকলে ঘরটাই নেই); Oracle-এর নাম কোথাও নয়।
--}}
@php
    $rwGroups = \App\Core\Support\RedwoodLook::groups($menu);
    $rwAsk = \App\Core\Support\RedwoodLook::askUrl();
@endphp

<section data-rw-home class="rw-home" aria-label="{{ __('redwood.home') }}">
    @if ($rwAsk)
        <form method="GET" action="{{ $rwAsk }}" class="rw-ask" role="search">
            <label for="rw-ask-q" class="sr-only">{{ __('redwood.ask_label') }}</label>
            <svg viewBox="0 0 16 16" class="rw-ask-i" aria-hidden="true"><path d="M8 1.5l1.6 4.9 4.9 1.6-4.9 1.6L8 14.5l-1.6-4.9L1.5 8l4.9-1.6z" fill="currentColor"/></svg>
            <input id="rw-ask-q" type="search" name="q" placeholder="{{ __('redwood.ask') }}" autocomplete="off">
        </form>
    @endif

    <div class="rw-map">
        @foreach ($rwGroups as $group)
            <div class="rw-map-col" data-rw-map-group="{{ $group['key'] }}">
                <h2 class="rw-map-title">{{ $group['label'] }}</h2>
                <div class="rw-map-tiles">
                    @foreach ($group['areas'] as $area)
                        @if ($area['url'])
                            <a href="{{ $area['url'] }}" class="rw-tile" style="background: {{ $group['colour'] }}" data-rw-tile="{{ $area['code'] }}">
                                <x-ui.icon :name="$area['icon']" :size="20" drawn />
                                <span>{{ $area['label'] }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</section>

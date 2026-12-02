{{--
    ⭐ লিকুইড গ্লাসের নিয়ন্ত্রণ — প্রোফাইল মেনুর "কাচ" অংশ (মালিক, ২ ডিসেম্বর ২০২৬; NEXUS-এর চূড়ান্ত নমুনার প্রোফাইল মেনু, ক্রম ৪):
    পটভূমির ছবি · স্বচ্ছতা · চকচকে · ঝাপসা · বাঁকানো আলো, আর তিন ধাঁচ — খুব স্বচ্ছ / স্বাভাবিক / ঘোলা কাচ।
    ⓘ বদল সাথে সাথে পর্দায়, আর সার্ভারে জমা ([[GlassPrefsController]]) — অন্য কম্পিউটার বা ফোনেও একই। কেবল লিকুইড গ্লাস রূপে।
--}}
@php
    $prefs = \App\Core\Support\GlassPrefs::of(auth()->user());
    $ranges = \App\Core\Support\GlassPrefs::RANGES;
    $steps = ['ga' => 0.01, 'gs' => 0.05, 'gb' => 1, 'lens' => 5];
@endphp
<div data-glass-controls x-data="glassControls" data-url="{{ route('look.glass') }}"
     class="border-t border-(--color-border) px-3 py-2 text-sm" role="group" aria-label="{{ __('glass.title') }}">
    <p class="mb-1.5 font-semibold">{{ __('glass.title') }}</p>

    <p class="mb-1 text-2xs text-(--color-ink-muted)">{{ __('glass.wall') }}</p>
    <div class="mb-2 grid grid-cols-6 gap-1.5" data-glass-walls>
        @foreach (\App\Core\Support\GlassWalls::all() as $key => $wall)
            <button type="button" data-wall="{{ $key }}" data-src="{{ asset('looks/glass/'.$wall['file']) }}" data-light="{{ $wall['light'] ? '1' : '0' }}"
                    aria-pressed="{{ $prefs['wall'] === $key ? 'true' : 'false' }}" title="{{ $wall['label'] }}" aria-label="{{ $wall['label'] }}"
                    @click="pickWall"
                    class="size-9 rounded-[10px] border-2 border-white/40 bg-cover bg-center aria-pressed:border-white aria-pressed:ring-2 aria-pressed:ring-[#0a84ff]"
                    style="background-image: url('{{ asset('looks/glass/'.$wall['file']) }}')"></button>
        @endforeach
    </div>

    @foreach (['ga' => 'transparency', 'gs' => 'gloss', 'gb' => 'blur', 'lens' => 'lens'] as $key => $label)
        <label class="mt-1 flex items-center justify-between gap-2 text-xs font-medium">
            <span>{{ __('glass.'.$label) }}</span>
            <input type="range" name="{{ $key }}" min="{{ $ranges[$key][0] }}" max="{{ $ranges[$key][1] }}" step="{{ $steps[$key] }}"
                   value="{{ $prefs[$key] }}" @input="slide" class="w-36 accent-[#0a84ff]">
        </label>
    @endforeach

    <div class="mt-2 flex gap-1.5">
        @foreach (\App\Core\Support\GlassPrefs::PRESETS as $name => $p)
            <button type="button" @click="preset" data-ga="{{ $p['ga'] }}" data-gs="{{ $p['gs'] }}" data-gb="{{ $p['gb'] }}" data-lens="{{ $p['lens'] }}"
                    class="h-8 flex-1 rounded-full border border-white/50 bg-white/20 px-2 text-xs font-semibold">{{ __('glass.preset_'.$name) }}</button>
        @endforeach
    </div>
</div>

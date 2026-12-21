{{--
    ⭐ দোকান যাচাইয়ের ফর্ম — কাগজের ফর্মের হুবহু ছয় ভাগ, ফোনে আগে (মালিক, ২১ ডিসেম্বর ২০২৬; [[ShopVisitController::create()]])।
    ⓘ মাঠে: GPS নিজে নেয় ([[shop-visit.js]]), ক্যামেরায় দোকানের ছবি। কাগজ থেকে তোলা: তারিখ পেছনে, ভরা ফর্মের ছবি লাগে।
    ⓘ প্রশ্ন ২–৪ কোম্পানির প্লেবুক থেকে — কোডে নয়; প্লেবুক না থাকলে সেই ভাগে একটা লাইন বলে কোথায় বসাতে হবে।
--}}
@php
    // ⓘ বদলের পাতায় যাচাইয়ের নিজের মান আগে থেকে ([[ShopVisitController::edit()]]; পরিকল্পনা ১৯)
    $visit ??= null;
    $editing = $visit !== null;
    $prior = $editing ? collect((array) $visit->answers)->mapWithKeys(fn ($a) => [(int) ($a['id'] ?? 0) => $a['value'] ?? null])->all() : [];
    $old = fn (string $k, $d = null) => old($k, $editing ? ($k === 'next_visit_at' ? $visit->next_visit_at?->format('Y-m-d\TH:i') : $visit->{$k}) ?? $d : $d);
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $h = 'mb-3 inline-block rounded-(--radius-field) bg-(--color-brand-600) px-3 py-1 text-sm font-semibold text-(--color-brand-ink)';
    $tick = 'flex min-h-(--spacing-touch) items-center gap-2 rounded-(--radius-field) border border-(--color-border) px-3 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $editing ? __('crm::shop_visit.edit').' · '.$visit->document_no : ($paper ? __('crm::shop_visit.new_paper') : __('crm::shop_visit.new')) }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$editing ? __('crm::shop_visit.edit').' · '.$visit->document_no : ($paper ? __('crm::shop_visit.new_paper') : __('crm::shop_visit.new'))" :subtitle="$editing ? __('crm::shop_visit.edit_note') : __('crm::shop_visit.form_note')" />
    </x-slot:header>

    @if (session('status'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('status') }}</div>
    @endif
    <x-ui.errors />

    <form method="POST" action="{{ $editing ? route('crm.shop_visit.update', $visit->public_id) : route('crm.shop_visit.store') }}" enctype="multipart/form-data" class="grid gap-4"
          data-shop-visit-form data-around="{{ route('crm.shop_visit.around') }}" data-near-m="{{ $nearM }}" data-gps-warn-m="{{ $gpsWarnM }}"
          data-paper="{{ $paper || $editing ? '1' : '0' }}"
          data-t-gps-wait="{{ __('crm::shop_visit.gps_wait') }}" data-t-gps-ok="{{ __('crm::shop_visit.gps_ok') }}" data-t-gps-weak="{{ __('crm::shop_visit.gps_weak') }}"
          data-t-gps-none="{{ __('crm::shop_visit.gps_none') }}" data-t-lead="{{ __('crm::shop_visit.same_lead') }}" data-t-near="{{ __('crm::shop_visit.near_list') }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        <input type="hidden" name="source" value="{{ $paper ? 'paper' : 'field' }}">
        <input type="hidden" name="playbook_id" value="{{ $playbook?->id }}">
        <input type="hidden" name="lat" value="{{ $old('lat') }}" data-gps-lat>
        <input type="hidden" name="lng" value="{{ $old('lng') }}" data-gps-lng>
        <input type="hidden" name="gps_accuracy_m" value="{{ $old('gps_accuracy_m') }}" data-gps-acc>

        {{-- মাথা — কবে, কোথায় (বদলের পাতায় নেই — তারিখ আর অবস্থান মাঠের প্রমাণ) --}}
        <section @class([$box, 'hidden' => $editing])>
            @if ($paper)
                <x-ui.field name="visited_at" type="datetime-local" required :value="$old('visited_at')" :label="__('crm::shop_visit.visited_on')"
                            :hint="__('crm::shop_visit.paper_hint', ['days' => $paperDays])" />
                <div class="mt-3"><x-ui.field name="paper_photo" type="file" accept="image/*" required :label="__('crm::shop_visit.paper_photo')" /></div>
            @endif
            <p class="mt-2 text-sm" data-gps-state role="status">{{ $paper ? __('crm::shop_visit.gps_optional') : __('crm::shop_visit.gps_wait') }}</p>
            <button type="button" class="mt-2 rounded-(--radius-field) border border-(--color-border) px-3 py-2 text-sm" data-gps-take>{{ __('crm::shop_visit.gps_take') }}</button>
        </section>

        {{-- ১ · দোকান ও মালিক --}}
        <section class="{{ $box }}">
            <h2 class="{{ $h }}">১ · {{ __('crm::shop_visit.s1') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.field name="shop_name" required maxlength="150" :value="$old('shop_name', request('shop'))" :label="__('crm::shop_visit.shop_name')" />
                <x-ui.field name="owner_name" maxlength="120" :value="$old('owner_name')" :label="__('crm::shop_visit.owner_name')" />
                <x-ui.field name="phone" inputmode="tel" maxlength="30" :value="$old('phone', request('phone'))" :label="__('crm::shop_visit.phone')" data-visit-phone />
                <x-ui.field name="whatsapp" inputmode="tel" maxlength="30" :value="$old('whatsapp')" :label="__('crm::shop_visit.whatsapp')" />
                <div class="sm:col-span-2"><x-ui.field name="address" maxlength="300" :value="$old('address')" :label="__('crm::shop_visit.address')" /></div>
                <x-ui.field name="web_page" maxlength="200" :value="$old('web_page')" :label="__('crm::shop_visit.web_page')" />
                <x-ui.field name="spoke_with" maxlength="120" :value="$old('spoke_with')" :label="__('crm::shop_visit.spoke_with')" />
                <x-ui.select name="decides" :label="__('crm::shop_visit.decides')" :selected="$old('decides')" placeholder="—"
                             :options="collect(\App\Modules\Crm\Models\ShopVisit::DECIDES)->mapWithKeys(fn ($k) => [$k => __('crm::shop_visit.decides_'.$k)])->all()" />
            </div>
            {{-- ⓘ এই ফোনের আগের লিড/যাচাই আর কাছের দোকান — shop-visit.js ভরে --}}
            <div class="mt-3 hidden rounded-(--radius-field) border border-(--color-warning) p-3 text-sm" data-visit-around></div>
            <div class="mt-3 hidden" data-near-reason-box>
                <x-ui.field name="near_reason" maxlength="300" :value="$old('near_reason')" :label="__('crm::shop_visit.near_reason')" />
            </div>
        </section>

        {{-- ২–৪ · প্রশ্ন — কোম্পানির প্লেবুক থেকে --}}
        <section class="{{ $box }}" data-visit-questions>
            <h2 class="{{ $h }}">২–৪ · {{ __('crm::shop_visit.s234') }}</h2>
            @if ($playbook === null || $playbook->questions->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('crm::shop_visit.no_playbook') }}</p>
                @can('crm.playbook.manage')
                    {{-- ⓘ ফর্মের ভেতরে ফর্ম চলে না — বোতাম নিচের আলাদা ফর্মের (form="…") --}}
                    <x-ui.button type="submit" form="shop-visit-seed" class="mt-2">{{ __('crm::shop_visit.seed_playbook') }}</x-ui.button>
                @endcan
            @else
                <div class="grid gap-4">
                    @foreach ($playbook->questions as $q)
                        @php $name = 'answers['.$q->id.']'; $given = old('answers.'.$q->id, $prior[$q->id] ?? null); @endphp
                        <fieldset class="grid gap-2" data-question="{{ $q->id }}">
                            <legend class="mb-1 text-sm font-semibold">{{ $q->question }} @if ($q->is_required)<span class="text-(--color-danger)">*</span>@endif</legend>
                            @switch($q->kind)
                                @case('multi')
                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        @foreach ($q->choiceList() as $c)
                                            <label class="{{ $tick }}"><input type="checkbox" name="{{ $name }}[]" value="{{ $c }}" @checked(in_array($c, (array) $given, true))> {{ $c }}</label>
                                        @endforeach
                                    </div>
                                    @break
                                @case('choice')
                                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                        @foreach ($q->choiceList() as $c)
                                            <label class="{{ $tick }}"><input type="radio" name="{{ $name }}" value="{{ $c }}" @checked($given === $c)> {{ $c }}</label>
                                        @endforeach
                                    </div>
                                    @break
                                @case('yes_no')
                                    <div class="grid grid-cols-2 gap-2 sm:max-w-xs">
                                        <label class="{{ $tick }}"><input type="radio" name="{{ $name }}" value="yes" @checked($given === 'yes')> {{ __('crm::shop_visit.yes') }}</label>
                                        <label class="{{ $tick }}"><input type="radio" name="{{ $name }}" value="no" @checked($given === 'no')> {{ __('crm::shop_visit.no_') }}</label>
                                    </div>
                                    @break
                                @case('number')
                                    <input type="number" min="0" step="1" name="{{ $name }}" value="{{ $given }}" inputmode="numeric"
                                           class="min-h-(--spacing-touch) w-40 rounded-(--radius-field) border border-(--color-border) px-3">
                                    @break
                                @default
                                    <input type="text" maxlength="500" name="{{ $name }}" value="{{ $given }}"
                                           class="min-h-(--spacing-touch) w-full rounded-(--radius-field) border border-(--color-border) px-3">
                            @endswitch
                        </fieldset>
                    @endforeach
                </div>
            @endif
            <div class="mt-4"><label for="crm-visit-own_words" class="mb-1 block text-sm font-medium">{{ __('crm::shop_visit.own_words') }}</label><textarea id="crm-visit-own_words" name="own_words" rows="2" maxlength="1000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ $old('own_words') }}</textarea></div>
        </section>

        {{-- ৫ · কী প্রস্তাব দেওয়া যায় --}}
        <section class="{{ $box }}">
            <h2 class="{{ $h }}">৫ · {{ __('crm::shop_visit.s5') }}</h2>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (\App\Modules\Crm\Models\ShopVisit::PACKAGES as $p)
                    <label class="{{ $tick }}"><input type="checkbox" name="package[]" value="{{ $p }}" @checked(in_array($p, (array) old('package', $editing ? (array) $visit->package : []), true))> {{ __('crm::shop_visit.pkg_'.$p) }}</label>
                @endforeach
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-ui.field name="users_count" type="number" min="0" numeric :value="$old('users_count')" :label="__('crm::shop_visit.users_count')" />
                <x-ui.field name="offered_price" type="number" min="0" step="1" numeric :value="$old('offered_price')" :label="__('crm::shop_visit.offered_price')" />
                <div class="sm:col-span-2"><label for="crm-visit-proposal_note" class="mb-1 block text-sm font-medium">{{ __('crm::shop_visit.proposal_note') }}</label><textarea id="crm-visit-proposal_note" name="proposal_note" rows="2" maxlength="1000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ $old('proposal_note') }}</textarea></div>
            </div>
        </section>

        {{-- ৬ · ফলাফল ও পরের ধাপ --}}
        <section class="{{ $box }}">
            <h2 class="{{ $h }}">৬ · {{ __('crm::shop_visit.s6') }}</h2>
            <fieldset class="grid grid-cols-3 gap-2 sm:max-w-md">
                <legend class="mb-1 text-sm font-semibold">{{ __('crm::shop_visit.interest') }} <span class="text-(--color-danger)">*</span></legend>
                @foreach (\App\Modules\Crm\Models\ShopVisit::INTEREST as $i)
                    <label class="{{ $tick }}"><input type="radio" name="interest" value="{{ $i }}" required @checked(old('interest', $editing ? $visit->interest : null) === $i)> {{ __('crm::shop_visit.interest_'.$i) }}</label>
                @endforeach
            </fieldset>
            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                <label class="{{ $tick }}"><input type="hidden" name="leaflet_given" value="0"><input type="checkbox" name="leaflet_given" value="1" @checked(old('leaflet_given', $editing ? $visit->leaflet_given : false))> {{ __('crm::shop_visit.leaflet_given') }}</label>
                <label class="{{ $tick }}"><input type="hidden" name="demo_shown" value="0"><input type="checkbox" name="demo_shown" value="1" @checked(old('demo_shown', $editing ? $visit->demo_shown : false))> {{ __('crm::shop_visit.demo_shown') }}</label>
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-ui.select name="next_step" :label="__('crm::shop_visit.next_step')" :selected="$old('next_step')" placeholder="—"
                             :options="collect(\App\Modules\Crm\Models\ShopVisit::NEXT_STEPS)->mapWithKeys(fn ($k) => [$k => __('crm::shop_visit.step_'.$k)])->all()" />
                <x-ui.field name="next_visit_at" type="datetime-local" :value="$old('next_visit_at')" :label="__('crm::shop_visit.next_visit_at')" :hint="__('crm::shop_visit.next_hint')" />
                <x-ui.field name="best_call_time" maxlength="80" :value="$old('best_call_time')" :label="__('crm::shop_visit.best_call_time')" />
                <div class="sm:col-span-2"><label for="crm-visit-objections" class="mb-1 block text-sm font-medium">{{ __('crm::shop_visit.objections') }}</label><textarea id="crm-visit-objections" name="objections" rows="2" maxlength="1000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ $old('objections') }}</textarea></div>
            </div>
            @unless ($paper)
                <div class="mt-3"><x-ui.field name="shop_photo" type="file" accept="image/*" capture="environment" :label="__('crm::shop_visit.shop_photo')" /></div>
            @endunless
        </section>

        {{-- সম্মতি --}}
        <section class="{{ $box }}">
            <label class="flex items-start gap-2 text-sm"><input type="hidden" name="consent" value="0"><input type="checkbox" name="consent" value="1" class="mt-1" @checked(old('consent', $editing ? $visit->consent : false))>
                <span>{{ __('crm::shop_visit.consent_text') }}</span></label>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('crm::shop_visit.consent_note') }}</p>
        </section>

        <div class="sticky bottom-0 bg-(--color-surface) py-2">
            <x-ui.button type="submit" tone="primary" class="w-full sm:w-auto">{{ __('crm::shop_visit.save') }}</x-ui.button>
        </div>
    </form>
    @can('crm.playbook.manage')
        <form id="shop-visit-seed" method="POST" action="{{ route('crm.shop_visit.seed') }}" class="hidden">
            @csrf
            @if ($paper)<input type="hidden" name="source" value="paper">@endif
        </form>
    @endcan
</x-layouts.app>

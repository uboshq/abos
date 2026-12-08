{{-- ⭐ নতুন API চাবি — পর্দা ১৯ (মালিক, ৫ ডিসেম্বর ২০২৬); চাবির লেখা জমার পরের পাতায় একবারই দেখায় --}}
@php
    use App\Modules\SalesIntel\Models\Connect\ApiKey;

    $kinds = collect(ApiKey::KINDS)->mapWithKeys(fn ($k) => [$k => __('sales_intel::connect.kind.'.$k)])->all();
    $picked = (array) old('scopes', ['read']);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::connect.new_key') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('sales_intel::connect.new_key')" :info="__('sales_intel::connect.new_key_info')" />
    </x-slot:header>

    <form method="POST" action="{{ route('sales_intel.connect.keys.store') }}" class="max-w-screen-2xl space-y-4">
        @csrf
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="name" :label="__('sales_intel::field.name')" :value="old('name')" autocomplete="off" required />
                <x-ui.select name="kind" :label="__('sales_intel::connect.field.kind')" :options="$kinds" :selected="old('kind', in_array(request('kind'), ApiKey::KINDS, true) ? request('kind') : 'api')" required />
                <x-ui.select name="distributor_id" :label="__('sales_intel::connect.field.whose')" :options="$distributors"
                             :selected="old('distributor_id')" :placeholder="__('sales_intel::connect.head_office')" />
                <x-ui.field name="remote_url" type="url" inputmode="url" spellcheck="false" :label="__('sales_intel::connect.field.remote_url')"
                            :value="old('remote_url')" placeholder="https://rahman.abos.com.bd…" />
            </div>
            {{-- ⭐ Google Sheet (মালিক, ৭ ডিসেম্বর ২০২৬) — যে ডিপো সফটওয়্যার চালাতে পারে না, শিটে লেখে; ১৫ মিনিটে একবার টানা হয় --}}
            <div class="mt-3">
                <x-ui.field name="sheet_url" type="url" inputmode="url" spellcheck="false" autocomplete="off" :label="__('sales_intel::connect.sheet.link')"
                            :value="old('sheet_url')" placeholder="https://docs.google.com/spreadsheets/d/…" />
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.sheet.link_help') }}</p>
            </div>
            {{-- ⭐ উল্টো দিকে খবর — ওয়েবহুক (নমুনা v6-এর পর্দা ২৭); সইয়ের চাবি চাবির সাথে একবারই দেখায় --}}
            <div class="mt-3">
                <x-ui.field name="webhook_url" type="url" inputmode="url" spellcheck="false" autocomplete="off" :label="__('sales_intel::connect.webhook.url')"
                            :value="old('webhook_url')" placeholder="https://erp.example.com/hooks/abos…" />
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.webhook.url_help') }}</p>
            </div>
            {{-- ⭐ ইমেইলে ফাইল (পরিকল্পনার গ-৭) — কোন ঠিকানা থেকে; সংযোগের নিজের ঠিকানা বানানোর পরে তালিকায় দেখায় --}}
            <div class="mt-3">
                <label for="mail_senders" class="block text-sm font-medium">{{ __('sales_intel::connect.mail.senders') }}</label>
                <textarea id="mail_senders" name="mail_senders" rows="2" maxlength="2000" spellcheck="false" autocomplete="off" inputmode="email"
                          placeholder="report@madina-store.com…" aria-describedby="mail_senders_help"
                          @class(['mt-1 w-full rounded-(--radius-field) border bg-(--color-surface-card) px-3 py-2 font-mono text-sm',
                                  'border-(--color-badge-danger-ink)' => $errors->has('mail_senders'), 'border-(--color-border)' => ! $errors->has('mail_senders')])
                          @error('mail_senders') aria-invalid="true" @enderror>{{ old('mail_senders') }}</textarea>
                <p id="mail_senders_help" class="mt-1 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.mail.senders_help') }}</p>
                @error('mail_senders') <p class="mt-1 text-sm text-(--color-badge-danger-ink)">{{ $message }}</p> @enderror
            </div>

            <fieldset class="mt-4">
                <legend class="text-sm font-medium">{{ __('sales_intel::connect.field.scopes') }}</legend>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2">
                    @foreach (ApiKey::SCOPES as $scope)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="scopes[]" value="{{ $scope }}" class="size-4" @checked(in_array($scope, $picked, true))>
                            {{ __('sales_intel::connect.scope.'.$scope) }}
                        </label>
                    @endforeach
                </div>
                @error('scopes') <p class="mt-1 text-sm text-(--color-badge-danger-ink)">{{ $message }}</p> @enderror
            </fieldset>

            {{-- ⭐ পরীক্ষার চাবি (নমুনা v6-এর পর্দা ২৭) — অন্য কোম্পানির প্রোগ্রামার নিজে সংযোগ বানিয়ে দেখেন; কিছুই রাখা হয় না --}}
            <label class="mt-4 flex items-start gap-2 text-sm">
                <input type="checkbox" name="is_test" value="1" class="mt-0.5 size-4" @checked(old('is_test'))>
                <span>
                    <span class="font-medium">{{ __('sales_intel::connect.test_key') }}</span>
                    <span class="block text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.test_key_help') }}</span>
                </span>
            </label>
        </section>

        {{-- ⭐ অনুমতির সীমা (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬) — ডিপোর মালিক সম্মতির লিংকে ঠিক এগুলোই দেখেন --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-base font-semibold">{{ __('sales_intel::connect.limits.title') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="data_from" type="date" :label="__('sales_intel::connect.limits.data_from')" :value="old('data_from')" />
                <x-ui.field name="per_day" type="number" inputmode="numeric" min="1" max="100000" :label="__('sales_intel::connect.limits.per_day')"
                            :value="old('per_day')" :placeholder="__('sales_intel::connect.limits.per_day_ph')" />
            </div>
            @if ($brands !== [])
                <fieldset class="mt-4">
                    <legend class="text-sm font-medium">{{ __('sales_intel::connect.limits.brands') }}</legend>
                    <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2">
                        @foreach ($brands as $id => $label)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="brand_ids[]" value="{{ $id }}" class="size-4" @checked(in_array((string) $id, array_map('strval', (array) old('brand_ids', [])), true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('brand_ids') <p class="mt-1 text-sm text-(--color-badge-danger-ink)">{{ $message }}</p> @enderror
                </fieldset>
            @endif
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('sales_intel::connect.make_key') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.connect.keys')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>

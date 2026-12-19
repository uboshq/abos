{{-- ⭐ বিউটি — কোটেশন বানানো (সারি 52; [[QuoteController::create()]]): বুকিংয়ের লাইন, মেয়াদ, কিস্তির সূচি (সমান ভাগের প্রস্তাব, বদলানো যায়), শর্ত --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::quote.new') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::quote.new')" :subtitle="__('beauty::quote.customer').': '.($customer?->nameWithPoint() ?? '—')" />
    <x-ui.errors />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <p class="mb-2">{{ __('beauty::quote.customer') }}: <strong>{{ $customer?->nameWithPoint() ?? '—' }}</strong>
            @if ($lines->isNotEmpty()) · {{ __('beauty::quote.event_on') }}: {{ $lines->first()['at']->format('d/m/Y') }} @endif
        </p>
        {{-- ⓘ কোটেশনের নিজের বুকিং-লাইন (এই একটা কাগজের সারি, তালিকা নয়) — প্ল্যান বিল্ডারের ছাঁচে role=table ছক; ফোনে পাশে স্ক্রল --}}
        <div class="relative -mx-1 overflow-x-auto px-1" data-quote-lines-scroll>
            <div role="table" aria-label="{{ __('beauty::quote.lines') }}" class="grid min-w-[36rem] grid-cols-[minmax(7rem,1fr)_minmax(9rem,1.4fr)_6.5rem_minmax(7rem,1fr)_7rem] text-sm" data-quote-lines>
                <div role="row" class="contents">
                    <div role="columnheader" class="border-b border-(--color-border) px-2 py-1.5 text-start font-medium">{{ __('beauty::quote.guest') }}</div>
                    <div role="columnheader" class="border-b border-(--color-border) px-2 py-1.5 text-start font-medium">{{ __('beauty::quote.service') }}</div>
                    <div role="columnheader" class="border-b border-(--color-border) px-2 py-1.5 text-start font-medium">{{ __('beauty::quote.when') }}</div>
                    <div role="columnheader" class="border-b border-(--color-border) px-2 py-1.5 text-start font-medium">{{ __('beauty::quote.who') }}</div>
                    <div role="columnheader" class="border-b border-(--color-border) px-2 py-1.5 text-end font-medium">{{ __('beauty::quote.price') }}</div>
                </div>
                @foreach ($lines as $l)
                    <div role="row" class="contents">
                        <div role="cell" class="border-b border-(--color-border) px-2 py-1.5">{{ $l['guest'] !== '' ? $l['guest'] : '—' }}</div>
                        <div role="cell" class="border-b border-(--color-border) px-2 py-1.5">{{ $l['service'] }}</div>
                        <div role="cell" class="border-b border-(--color-border) px-2 py-1.5 tabular-nums">{{ $l['at']->format('d/m H:i') }}</div>
                        <div role="cell" class="border-b border-(--color-border) px-2 py-1.5">{{ $l['pro'] ?? __('beauty::quote.any_pro') }}</div>
                        <div role="cell" class="border-b border-(--color-border) px-2 py-1.5 text-end tabular-nums">৳{{ \App\Core\Support\Money::format($l['price']) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
        <p class="mt-2 font-semibold" data-quote-owed="{{ $owed }}">{{ bccomp($owed, '0', 2) > 0 ? __('beauty::quote.owed', ['amount' => \App\Core\Support\Money::format($owed)]) : __('beauty::quote.nothing_owed') }}</p>
    </section>

    @if (bccomp($owed, '0', 2) > 0)
        <form method="GET" class="mb-3 flex flex-wrap items-end gap-2" data-quote-parts>
            <x-ui.select name="parts" :id="'quote-parts'" :label="__('beauty::quote.parts')" :options="collect(range(1, $max))->mapWithKeys(fn ($n) => [$n => (string) $n])->all()" :selected="(string) $parts" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::quote.parts_apply') }}</x-ui.button>
        </form>

        <form method="POST" action="{{ route('beauty.quote.store', $appointment->public_id) }}" data-boxed data-quote-form
            class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            @csrf
            <div class="mb-3 max-w-xs">
                <label class="mb-1 block" for="quote-valid-until">{{ __('beauty::quote.valid_until') }}</label>
                <x-ui.date name="valid_until" id="quote-valid-until" :value="old('valid_until', $validUntil)" required />
            </div>

            <h2 class="mb-1 font-semibold">{{ __('beauty::quote.schedule') }}</h2>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::quote.parts_hint') }}</p>
            <div class="mb-3 grid gap-2">
                @for ($i = 0; $i < $max; $i++)
                    <div class="flex flex-wrap items-end gap-2" data-quote-row="{{ $i + 1 }}">
                        <span class="w-16 tabular-nums">{{ __('beauty::quote.seq') }} {{ $i + 1 }}</span>
                        <div>
                            <label class="mb-1 block" for="quote-due-{{ $i }}">{{ __('beauty::quote.due_on') }}</label>
                            <x-ui.date :name="'installments['.$i.'][due_on]'" :id="'quote-due-'.$i" :value="old('installments.'.$i.'.due_on', $suggested[$i]['due_on'] ?? null)" />
                        </div>
                        <x-ui.field :name="'installments['.$i.'][amount]'" :id="'quote-amount-'.$i" inputmode="decimal" :label="__('beauty::quote.amount')"
                            :value="old('installments.'.$i.'.amount', $suggested[$i]['amount'] ?? null)" />
                    </div>
                @endfor
            </div>

            <label class="mb-3 flex flex-col gap-1" for="quote-terms">
                <span>{{ __('beauty::quote.terms') }}</span>
                <textarea id="quote-terms" name="terms" rows="3" maxlength="2000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('terms') }}</textarea>
                <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::quote.terms_hint') }}</span>
            </label>
            {{-- ⭐ ঘরের সেভ-বার — বাতিল দলের বুকিংয়ে (Tab2-এর ফর্ম-পাহারা, 19 Dec 2026) --}}
            <x-ui.form-actions :cancel="route('beauty.group.index')">
                <x-slot:submit><x-ui.button type="submit" tone="primary" data-quote-save>{{ __('beauty::quote.save') }}</x-ui.button></x-slot:submit>
            </x-ui.form-actions>
        </form>
    @endif
</x-layouts.app>

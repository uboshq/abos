{{--
    ⭐ EMI প্ল্যান — রিটেইল › সেটিং (মালিক, ১৭ ডিসেম্বর ২০২৬)। ব্যাংকের কার্ড × মেয়াদ × দোকানের চার্জ ([[EmiPlanController]])।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::emi.title') }}</x-slot:title>

    <div class="space-y-4" data-emi-plans>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::emi.title') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('pos::emi.lead') }}</p>
        </div>

        <x-ui.errors />

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('pos::emi.add') }}</h2>
            @if ($methods->isEmpty())
                <p class="text-sm text-(--color-ink-muted)" data-emi-no-card>{{ __('pos::emi.no_card') }}</p>
            @else
                <form method="POST" action="{{ route('pos.emi_plans.store') }}" class="grid items-end gap-3 sm:grid-cols-5" data-emi-add>
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.method') }}
                        <select name="payment_method_id" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            @foreach ($methods as $method)
                                <option value="{{ $method->id }}" @selected((int) old('payment_method_id') === $method->id)>{{ $method->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.months') }}
                        <select name="months" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            @foreach ($months as $m)
                                <option value="{{ $m }}" @selected((int) old('months') === $m)>{{ $m }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.rate') }}
                        <input name="merchant_rate" value="{{ old('merchant_rate') }}" required inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.min') }}
                        <input name="min_amount" value="{{ old('min_amount') }}" inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                    </label>
                    <x-ui.button type="submit" tone="primary">{{ __('pos::emi.add') }}</x-ui.button>
                </form>
            @endif
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($plans->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::emi.none') }}</p>
            @else
                {{-- ⓘ সারির ফর্ম টেবিলের বাইরে (tr-এর ভিতরে form বৈধ HTML নয়) — ঘরগুলো `form=` দিয়ে যুক্ত --}}
                @foreach ($plans as $plan)
                    <form method="POST" action="{{ route('pos.emi_plans.update', $plan) }}" id="emi-{{ $plan->id }}">@csrf @method('PUT')</form>
                @endforeach
                <table class="w-full text-sm" data-emi-list>
                    <thead class="text-start text-(--color-ink-muted)">
                        <tr><th class="py-2 text-start">{{ __('pos::emi.method') }}</th><th class="text-end">{{ __('pos::emi.months') }}</th>
                            <th class="text-end">{{ __('pos::emi.rate') }}</th><th class="text-end">{{ __('pos::emi.min') }}</th><th class="text-center">{{ __('pos::emi.active') }}</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-(--color-border)">
                        @foreach ($plans as $plan)
                            <tr data-emi-plan="{{ $plan->id }}">
                                <td class="py-2">{{ $plan->paymentMethod?->name() }}</td>
                                <td class="text-end tabular-nums">{{ $plan->months }}</td>
                                <td class="text-end"><input form="emi-{{ $plan->id }}" name="merchant_rate" value="{{ rtrim(rtrim((string) $plan->merchant_rate, '0'), '.') }}" inputmode="decimal" aria-label="{{ __('pos::emi.rate') }}" class="w-24 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-end tabular-nums"></td>
                                <td class="text-end"><input form="emi-{{ $plan->id }}" name="min_amount" value="{{ $plan->min_amount === null ? '' : rtrim(rtrim((string) $plan->min_amount, '0'), '.') }}" inputmode="decimal" aria-label="{{ __('pos::emi.min') }}" class="w-28 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-end tabular-nums"></td>
                                <td class="text-center"><input form="emi-{{ $plan->id }}" type="checkbox" name="is_active" value="1" @checked($plan->is_active) aria-label="{{ __('pos::emi.active') }}" class="size-5"></td>
                                <td class="text-end"><x-ui.button type="submit" form="emi-{{ $plan->id }}">{{ __('pos::emi.save') }}</x-ui.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <x-ui.list-totals :rows="$plans" />
        <x-ui.pager :rows="$plans" />
    </div>
</x-layouts.app>

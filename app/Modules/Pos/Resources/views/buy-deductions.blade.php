{{--
    ⭐ পুরনো কেনার বাদের ছক — রিটেইল › সেটিং (নমুনা v2 s4, অমিল ৭৭)। যাচাইয়ের কোন উত্তরে কত টাকা বাদ ([[BuyDeductionController]])।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::buyded.title') }}</x-slot:title>

    <div class="space-y-4" data-buy-deductions>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::buyded.title') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('pos::buyded.lead') }}</p>
        </div>

        <x-ui.errors />

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('pos::buyded.add') }}</h2>
            <form method="POST" action="{{ route('pos.buy_deductions.store') }}" class="grid items-end gap-3 sm:grid-cols-5" data-buyded-add>
                @csrf
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::buyded.check') }}
                    <select name="check_key" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                        @foreach ($questions as $key => $q)
                            <option value="{{ $key }}" @selected(old('check_key') === $key)>{{ $q['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::buyded.answer') }}
                    <select name="answer" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                        <option value="">{{ __('pos::buyded.answer_battery') }}</option>
                        @foreach ($questions as $key => $q)
                            @if ($q['answers'] !== [])
                                <optgroup label="{{ $q['label'] }}">
                                    @foreach ($q['answers'] as $value => $text)
                                        <option value="{{ $value }}" @selected(old('answer') === $value)>{{ $text }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::buyded.below') }}
                    <input name="battery_below" value="{{ old('battery_below') }}" inputmode="numeric" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                </label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::buyded.amount') }}
                    <input name="amount" value="{{ old('amount') }}" required inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                </label>
                <x-ui.button type="submit" tone="primary">{{ __('pos::buyded.add') }}</x-ui.button>
            </form>
            <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('pos::buyded.hint') }}</p>
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rules->isEmpty())
                <p class="text-sm text-(--color-ink-muted)" data-buyded-none>{{ __('pos::buyded.none') }}</p>
            @else
                {{-- ⓘ সারির ফর্ম টেবিলের বাইরে (tr-এর ভিতরে form বৈধ HTML নয়) — ঘরগুলো `form=` দিয়ে যুক্ত --}}
                @foreach ($rules as $rule)
                    <form method="POST" action="{{ route('pos.buy_deductions.update', $rule) }}" id="buyded-{{ $rule->id }}">@csrf @method('PUT')</form>
                @endforeach
                <table class="w-full text-sm" data-buyded-list>
                    <thead class="text-start text-(--color-ink-muted)">
                        <tr><th class="py-2 text-start">{{ __('pos::buyded.rule') }}</th><th class="text-end">{{ __('pos::buyded.amount') }}</th>
                            <th class="text-center">{{ __('pos::buyded.active') }}</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-(--color-border)">
                        @foreach ($rules as $rule)
                            <tr data-buyded-rule="{{ $rule->id }}">
                                <td class="py-2">{{ $rule->label() }}</td>
                                <td class="text-end"><input form="buyded-{{ $rule->id }}" name="amount" value="{{ rtrim(rtrim((string) $rule->amount, '0'), '.') }}" inputmode="decimal" aria-label="{{ __('pos::buyded.amount') }}" class="w-28 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-end tabular-nums"></td>
                                <td class="text-center"><input form="buyded-{{ $rule->id }}" type="checkbox" name="is_active" value="1" @checked($rule->is_active) aria-label="{{ __('pos::buyded.active') }}" class="size-5"></td>
                                <td class="text-end"><x-ui.button type="submit" form="buyded-{{ $rule->id }}">{{ __('pos::buyded.save') }}</x-ui.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <x-ui.pager :rows="$rules" />
    </div>
</x-layouts.app>

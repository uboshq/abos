{{--
    ⭐ একটা এন্ট্রি, কেবল দেখা — রিপোর্টের অঙ্কের উৎস ([[EntryViewController]])।

    ⓘ মাথায়: ধরন · তারিখ · ডিস্ট্রিবিউটর · SR · ইনভয়েস/বিল নম্বর · অবস্থা; তারপর টাকার চার ঘর (মোট, ফেরত, ছাড়, নিট);
      পণ্য ধরে লেখা হলে পণ্যের সারি, নিচে মোট — এন্ট্রির নিট-এর সাথে মেলে।
--}}
@php
    use App\Core\Support\Money;
    $kindName = __('sales_intel::message.entry_kind.'.$entry->kind);
    $lines = $entry->lines;
    $facts = [
        [__('sales_intel::field.date'), \App\Core\Support\DateFormat::format($entry->entry_date)],
        [__('sales_intel::field.distributor'), $entry->distributor?->name ?? '—'],
        [__('sales_intel::field.sr'), $entry->sr?->name ?? '—'],
        [__('sales_intel::field.reference'), $entry->reference ?: '—'],
        [__('sales_intel::field.status'), __('sales_intel::message.status.'.$entry->status)],
    ];
    $money = [
        [__('sales_intel::field.total_went'), $entry->gross_amount],
        [__('sales_intel::field.total_returned'), $entry->return_amount],
        [__('sales_intel::field.discount'), $entry->discount_amount],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $kindName }} · {{ \App\Core\Support\DateFormat::format($entry->entry_date) }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$kindName.' · '.($entry->distributor?->name ?? '')">
            @if ($canEdit)
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('sales_intel.entries.edit', $entry)">{{ __('core.action.edit') }}</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.page-header>
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4" data-entry-show>
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($facts as [$label, $value])
                    <div class="min-w-0">
                        <dt class="text-2xs text-(--color-ink-muted)">{{ $label }}</dt>
                        <dd class="truncate text-sm font-medium">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            <dl class="mt-4 grid gap-x-6 gap-y-3 border-t border-(--color-border) pt-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($money as [$label, $value])
                    <div>
                        <dt class="text-2xs text-(--color-ink-muted)">{{ $label }}</dt>
                        <dd class="num text-sm">৳{{ Money::format($value) }}</dd>
                    </div>
                @endforeach
                <div>
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::field.amount') }}</dt>
                    <dd class="num text-lg font-semibold" data-entry-net>৳{{ Money::format($entry->net_amount) }}</dd>
                </div>
            </dl>
            @if ($entry->note)
                <p class="mt-3 text-sm"><span class="text-(--color-ink-muted)">{{ __('sales_intel::field.note') }}:</span> {{ $entry->note }}</p>
            @endif
        </section>

        @if ($lines->isNotEmpty())
            <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <table class="w-full text-sm">
                    <thead class="border-b border-(--color-border) text-2xs text-(--color-ink-muted)">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::field.product') }}</th>
                            <th scope="col" class="px-3 py-2 text-end">{{ __('sales_intel::field.went') }}</th>
                            <th scope="col" class="px-3 py-2 text-end">{{ __('sales_intel::field.returned') }}</th>
                            <th scope="col" class="px-3 py-2 text-end">{{ __('sales_intel::field.free') }}</th>
                            <th scope="col" class="px-3 py-2 text-end">{{ __('sales_intel::field.rate') }}</th>
                            <th scope="col" class="px-3 py-2 text-end">{{ __('sales_intel::field.amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr class="border-b border-(--color-border)">
                                <td class="px-3 py-2">{{ $line->product?->name_bn ?: $line->product?->name_en }}</td>
                                <td class="num px-3 py-2 text-end">{{ rtrim(rtrim((string) $line->qty, '0'), '.') }}</td>
                                <td class="num px-3 py-2 text-end">{{ rtrim(rtrim((string) $line->qty_returned, '0'), '.') }}</td>
                                <td class="num px-3 py-2 text-end">{{ rtrim(rtrim((string) $line->qty_free, '0'), '.') }}</td>
                                <td class="num px-3 py-2 text-end">৳{{ Money::format($line->rate) }}</td>
                                <td class="num px-3 py-2 text-end">৳{{ Money::format($line->amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-semibold">
                            <th scope="row" colspan="5" class="px-3 py-2 text-start">{{ __('core.table.grand_total') }}</th>
                            <td class="num px-3 py-2 text-end" data-lines-total>৳{{ Money::format(Money::sumOf($lines, fn ($l) => (string) $l->amount)) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </section>
        @endif
    </div>
</x-layouts.app>

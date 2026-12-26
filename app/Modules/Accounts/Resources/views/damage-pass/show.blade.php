{{--
    ⭐ একটা ড্যামেজ পাসের তালিকা (DMP) — মালিক, ২৫ ডিসেম্বর ২০২৬ ([[DamagePassController::show()]])।

    ⓘ মাথায় নম্বর, অবস্থা, পোস্ট/বাতিল; নিচে প্রতিটা পার্টি, টাকা আর তার নিজের ক্রেডিট নোট (পোস্টের পরে, নোটের পাতায় যায়)।
    ⛔ পোস্ট হওয়া তালিকা এখানে একসাথে উল্টায় না — প্রতিটা নোট নিজের পাতায় উল্টো কাগজে ফেরে।
--}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;

    $title = $pass->document_no;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$title" :subtitle="__('accounts::damage_pass.doc')" data-damage-pass-head>
            <x-slot:actions>
                @include('accounts::note.partials.status', ['note' => $pass, 'waiting' => $waiting])
                @if (session('saved'))
                    <x-ui.badge tone="success" role="status" data-saved>{{ session('saved') }}</x-ui.badge>
                @endif

                <x-ui.button :href="$listUrl" tone="secondary">{{ __('accounts::trade_form.to_list') }}</x-ui.button>

                @can('accounts.note.manage')
                    @if ($pass->isDraft())
                        <form method="POST" action="{{ route('accounts.damage_pass.cancel', ['pass' => $pass->id]) }}"
                              x-data="reasonPrompt({ question: @js(__('accounts::damage_pass.cancel_prompt')), empty: @js(__('core.form.cancel_needs_reason')) })"
                              @submit="ask($event)">
                            @csrf
                            <input type="hidden" name="cancel_reason" x-ref="reason">
                            <x-ui.button type="submit" tone="secondary" data-cancel>{{ __('accounts::trade_form.cancel_paper') }}</x-ui.button>
                        </form>

                        @unless ($waiting)
                            <form method="POST" action="{{ route('accounts.damage_pass.post', ['pass' => $pass->id]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="primary" data-post>{{ __('accounts::damage_pass.post') }}</x-ui.button>
                            </form>
                        @endunless
                    @endif
                @endcan
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    <x-ui.errors />

    <dl class="mb-4 grid grid-cols-2 gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm md:grid-cols-6" data-damage-pass-facts>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('core.print.date') }}</dt><dd class="num">{{ DateFormat::format($pass->trx_date) }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::damage_pass.col_month') }}</dt><dd class="num" data-claim-month>{{ $pass->claim_month }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::damage_pass.col_pass_ref') }}</dt><dd>{{ $pass->pass_ref ?: '—' }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::damage_pass.col_pass_date') }}</dt><dd class="num">{{ $pass->pass_date ? DateFormat::format($pass->pass_date) : '—' }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::damage_pass.col_parties') }}</dt><dd class="num">{{ number_format((int) $pass->line_count) }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::note_list.col_total') }}</dt><dd class="num font-semibold" data-pass-total>{{ Money::format($pass->total) }}</dd></div>
        @if (filled($pass->narration))
            <div class="col-span-2 md:col-span-6"><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::field.narration') }}</dt><dd>{{ $pass->narration }}</dd></div>
        @endif
        @if ($pass->isCancelled() && filled($pass->cancel_reason))
            <div class="col-span-2 md:col-span-6"><dt class="text-xs text-(--color-ink-muted)">{{ __('accounts::damage_pass.cancel_reason') }}</dt><dd>{{ $pass->cancel_reason }}</dd></div>
        @endif
    </dl>

    <div class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <table class="w-full text-sm" data-damage-pass-lines>
            <thead class="bg-(--color-surface-muted) text-left text-xs text-(--color-ink-muted)">
                <tr>
                    <th scope="col" class="w-10 px-3 py-2 text-right">#</th>
                    <th scope="col" class="px-3 py-2">{{ __('accounts::damage_pass.col_party') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('accounts::note.point') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('accounts::damage_pass.col_product') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('accounts::damage_pass.col_qty') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('accounts::damage_pass.col_remark') }}</th>
                    <th scope="col" class="px-3 py-2 text-right">{{ __('accounts::damage_pass.col_amount') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('accounts::damage_pass.col_note') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pass->lines as $line)
                    @php $key = 'customer:'.$line->customer_id; @endphp
                    <tr class="border-t border-(--color-border)" data-damage-pass-line="{{ $line->line_no }}">
                        <td class="px-3 py-2 text-right num text-(--color-ink-muted)">{{ $line->line_no }}</td>
                        <td class="px-3 py-2">
                            @if (! empty($routes[$key]))
                                <a href="{{ route($routes[$key][0], $routes[$key][1]) }}" class="text-(--color-brand-600) underline-offset-2 hover:underline">{{ $names[$key] ?? $key }}</a>
                            @else
                                {{ $names[$key] ?? $key }}
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $places[$key] ?? '—' }}</td>
                        <td class="px-3 py-2">{{ $line->product_id ? ($productNames[(int) $line->product_id] ?? '—') : '—' }}</td>
                        <td class="px-3 py-2 text-right num">{{ $line->qty !== null ? rtrim(rtrim((string) $line->qty, '0'), '.') : '—' }}</td>
                        <td class="px-3 py-2">{{ $line->remark ?: '—' }}</td>
                        <td class="px-3 py-2 text-right num">{{ Money::format($line->amount) }}</td>
                        <td class="px-3 py-2" data-line-note>
                            @if ($line->note_id)
                                <a href="{{ route('accounts.note.show', ['note' => $line->note_id]) }}" class="text-(--color-brand-600) underline-offset-2 hover:underline">{{ $line->note_no }}</a>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="6" class="px-3 py-2 text-right">{{ __('accounts::note_list.col_total') }}</td>
                    <td class="px-3 py-2 text-right num">{{ Money::format($pass->total) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</x-layouts.app>

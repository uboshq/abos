{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — মাসের রয়্যালটির বিবরণী কাগজে, দুই পক্ষের সইয়ের ঘরসহ ([[FranchiseOpsController::royaltyStatement()]]) --}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $rows = ['net_sales' => $run->net_sales, 'royalty' => $run->royalty, 'marketing' => $run->marketing, 'vat' => $run->vat, 'wht' => $run->wht];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('beauty::franchise.rs.title') }} {{ $agreement->document_no }} {{ $run->period }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-royalty-paper>
    <main class="mx-auto max-w-3xl p-6 text-sm">
        <h1 data-page-title class="text-lg font-semibold">{{ __('beauty::franchise.rs.title') }} — {{ $run->period }}</h1>
        <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.rs.agreement') }}: {{ $agreement->document_no }} · {{ __('beauty::franchise.rs.printed_at', ['at' => now()->format('d/m/Y H:i')]) }}</p>
        @if ($ours || $theirs)
            <p class="mt-1 text-xs" data-royalty-vouchers>{{ __('beauty::franchise.rs.invoiced') }}: {{ $ours ?? '—' }} · {{ $theirs ?? '—' }}</p>
        @endif
        @if ($run->state === 'draft')
            <p class="mt-2" data-royalty-draft><x-ui.badge tone="draft">{{ __('beauty::franchise.rs.draft_note') }}</x-ui.badge></p>
        @endif
        <div class="my-4 grid grid-cols-2 gap-6">
            <p><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.rs.from') }}</span><br><span class="font-medium">{{ $company?->name_bn ?: $company?->name_en }}</span></p>
            <p><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.rs.to') }}</span><br><span class="font-medium">{{ $agreement->franchisee?->name_bn ?: $agreement->franchisee?->name_en }}</span></p>
        </div>

        <table class="ui-list w-full">
            <tbody>
                @foreach ($rows as $k => $v)
                    <tr class="border-t border-(--color-border)"><th class="text-start">{{ __('beauty::franchise.f.'.$k) }}</th><td class="num tabular-nums">{{ $money($v) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><th class="text-start">{{ __('beauty::franchise.f.total_due') }}</th><td class="num tabular-nums" data-royalty-due>{{ $money($run->total_due) }}</td></tr></tfoot>
        </table>

        @if (is_array($run->workings) && $run->workings !== [])
            <h2 class="mt-4 font-semibold">{{ __('beauty::franchise.rs.workings') }}</h2>
            <table class="ui-list mt-1 w-full text-xs" data-royalty-workings>
                <tbody>
                    @foreach ($run->workings as $k => $v)
                        <tr class="border-t border-(--color-border)"><td>{{ str_replace('_', ' ', (string) $k) }}</td><td class="num tabular-nums">{{ is_scalar($v) ? (is_numeric($v) ? $money($v) : $v) : json_encode($v, JSON_UNESCAPED_UNICODE) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="mt-16 grid grid-cols-2 gap-12" data-royalty-signatures>
            <p class="border-t border-(--color-border) pt-2 text-center">{{ __('beauty::franchise.rs.sign_franchisor') }}</p>
            <p class="border-t border-(--color-border) pt-2 text-center">{{ __('beauty::franchise.rs.sign_franchisee') }}</p>
        </div>
    </main>
</body>
</html>

{{--
    ⭐ একজন ডিস্ট্রিবিউটর, কেবল দেখা ([[DistributorViewController]]) — কোড, নাম, মালিক, ফোন, ঠিকানা, টেরিটরি, শুরুর বকেয়া, বাকির সীমা;
    নিচে তাঁর অনুমোদিত এন্ট্রির তালিকায় যাওয়ার লিংক (এ মাসের, রিপোর্টের একই ছাঁকনি)।
--}}
@php
    use App\Core\Support\Money;
    $facts = [
        [__('sales_intel::field.code'), $distributor->code],
        [__('sales_intel::field.owner_name'), $distributor->owner_name ?: '—'],
        [__('sales_intel::field.phone'), $distributor->phone ?: '—'],
        [__('sales_intel::field.territory'), $distributor->territory?->name_bn ?? '—'],
        [__('sales_intel::field.address'), $distributor->address ?: '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $distributor->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$distributor->name">
            @if ($canEdit)
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('sales_intel.distributors.edit', $distributor)">{{ __('core.action.edit') }}</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.page-header>
    </x-slot:header>

    <div class="max-w-screen-2xl space-y-4" data-distributor-show>
        <x-ui.errors />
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
                <div>
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::field.opening_due') }}</dt>
                    <dd class="num text-lg font-semibold" data-opening-due>৳{{ Money::format($distributor->opening_due) }}</dd>
                </div>
                <div>
                    <dt class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::field.credit_limit') }}</dt>
                    <dd class="num text-sm">{{ $distributor->credit_limit === null ? '—' : '৳'.Money::format($distributor->credit_limit) }}</dd>
                </div>
            </dl>
        </section>

        <p class="text-sm">
            <a class="text-(--color-link) underline-offset-2 hover:underline" href="{{ route('sales_intel.report.show', ['slug' => 'entries', 'si_distributor_id' => $distributor->id, 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) }}">{{ __('sales_intel::report.entries') }} — {{ __('sales_intel::report.this_month') }}</a>
        </p>
    </div>
</x-layouts.app>

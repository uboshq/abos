{{-- ⭐ একটা প্রতিষ্ঠানের খাতা — কর্মী, সীমা, আর মাসের হিসাবের কাগজ (পরিকল্পনার সারি ৫৭; [[\App\Modules\Beauty\Customers\CorporateAccounts::statement()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $company?->name() ?? __('beauty::corporate.title') }}</x-slot:title>

    <x-ui.page-header :title="$company?->name() ?? __('beauty::corporate.title')" :subtitle="__('beauty::corporate.statement_hint')" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-corporate-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <div class="print-hide grid gap-3 md:grid-cols-2">
        <section data-boxed data-corporate-settings class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <form method="POST" action="{{ route('beauty.corporate.update', $account->public_id) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="member_monthly_limit" id="corporate-limit" inputmode="decimal" :label="__('beauty::corporate.limit')" :value="$account->member_monthly_limit !== null ? bcadd((string) $account->member_monthly_limit, '0', 2) : ''" />
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($account->is_active)> <span>{{ __('beauty::corporate.active') }}</span></label>
                <x-ui.button type="submit">{{ __('beauty::corporate.save') }}</x-ui.button>
            </form>
        </section>

        <section data-boxed data-corporate-add class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <form method="POST" action="{{ route('beauty.corporate.member.add', $account->public_id) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="phone" id="member-phone" type="tel" :label="__('beauty::corporate.member_phone')" />
                <x-ui.field name="name" id="member-name" :label="__('beauty::corporate.member_name')" />
                <x-ui.button type="submit">{{ __('beauty::corporate.add_member') }}</x-ui.button>
            </form>
        </section>
    </div>

    <section data-boxed data-corporate-members class="print-hide my-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::corporate.members') }}</h2>
        @if ($members === [])
            <x-ui.empty-state :message="__('beauty::corporate.no_members')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.member_name') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.member_phone') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::corporate.used') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.state') }}</th>
                    <th scope="col" class="text-left"><span class="sr-only">{{ __('beauty::corporate.remove') }}</span></th>
                </tr></thead>
                <tbody>
                    @foreach ($members as $m)
                        <tr data-corporate-member="{{ $m['public_id'] }}">
                            <td>
                                @if ($m['key'] !== null)
                                    <a href="{{ route('beauty.customer.show', $m['key']) }}" class="text-(--color-link) hover:underline">{{ $m['name'] }}</a>
                                @else
                                    {{ $m['name'] }}
                                @endif
                            </td>
                            <td class="font-mono">{{ $m['phone'] }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($m['used']) }}</td>
                            <td>{{ $m['active'] ? __('beauty::corporate.active') : __('beauty::corporate.closed') }}</td>
                            <td>
                                @if ($m['active'])
                                    <form method="POST" action="{{ route('beauty.corporate.member.remove', [$account->public_id, $m['public_id']]) }}">
                                        @csrf
                                        <x-ui.button type="submit" tone="ghost">{{ __('beauty::corporate.remove') }}</x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" action="{{ route('beauty.corporate.show', $account->public_id) }}" class="flex items-end gap-2">
            <x-ui.field name="month" id="statement-month" type="month" :label="__('beauty::corporate.month')" :value="$month->format('Y-m')" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::corporate.show') }}</x-ui.button>
        </form>
        <x-ui.print-view-button />
    </div>

    <section data-boxed data-corporate-statement="{{ $month->format('Y-m') }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-1 font-semibold">{{ __('beauty::corporate.statement', ['month' => $month->format('m/Y'), 'company' => $company?->name() ?? '']) }}</h2>
        @if ($statement['waiting'] > 0)
            <p class="mb-2 text-xs text-(--color-ink-muted)" data-corporate-waiting>{{ __('beauty::corporate.waiting', ['n' => $statement['waiting']]) }}
                @foreach ($statement['waiting_bills'] ?? [] as $w)
                    @if (\Illuminate\Support\Facades\Route::has('sales.direct.drafts') && auth()->user()?->can('sales.challan.create'))
                        <a class="text-(--color-link) underline-offset-2 hover:underline" href="{{ route('sales.direct.drafts', ['q' => $w['no']]) }}" title="{{ __('beauty::corporate.waiting_open') }}" data-corporate-waiting-open>{{ $w['no'] }}</a>
                    @else
                        <span>{{ $w['no'] }}</span>
                    @endif
                @endforeach
            </p>
        @endif
        @if ($statement['rows'] === [])
            <x-ui.empty-state :message="__('beauty::corporate.no_bills')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.day') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.bill') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::corporate.member_name') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::corporate.amount') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($statement['rows'] as $r)
                        <tr data-corporate-bill="{{ $r['no'] }}">
                            <td>{{ \Carbon\CarbonImmutable::parse($r['day'])->format('d/m/Y') }}</td>
                            <td>{{ $r['no'] }}</td>
                            <td>{{ $r['member'] }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($r['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @foreach ($statement['members'] as $name => $sum)
                        <tr><td></td><td></td><td>{{ $name }}</td><td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($sum) }}</td></tr>
                    @endforeach
                    <tr class="font-semibold">
                        <td>{{ __('beauty::corporate.total') }}</td><td></td><td></td>
                        <td class="text-right tabular-nums" data-corporate-total>{{ \App\Core\Support\Money::format($statement['total']) }}</td>
                    </tr>
                </tfoot>
            </table>
            <x-ui.list-totals :rows="count($statement['rows'])" :totals="[['label' => __('beauty::corporate.total'), 'value' => \App\Core\Support\Money::format($statement['total'])]]" />
        @endif
    </section>
</x-layouts.app>

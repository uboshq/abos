{{-- ⭐ বিউটি — সদস্যপদের নবায়ন, ডেস্কের তালিকা ([[\App\Modules\Beauty\Http\Controllers\RenewalController]]): বাকি, grace-এ, থেমে গেছে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::renewal.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::renewal.title')" :subtitle="__('beauty::renewal.hint', ['days' => $daysBefore, 'grace' => $grace])" />
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-renewal-status>{{ session('status') }}</p> @endif
    <x-ui.errors />
    @if (! $auto) <p class="mb-3 text-sm text-(--color-ink-muted)" data-renewal-auto-off>{{ __('beauty::renewal.auto_off') }}</p> @endif

    <div class="print-hide mb-3 flex flex-wrap items-center gap-2">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('beauty::renewal.title') }}">
            @foreach (\App\Modules\Beauty\Http\Controllers\RenewalController::TABS as $t)
                <x-ui.button :href="route('beauty.renewal.index', ['tab' => $t])" :tone="$t === $tab ? 'primary' : 'secondary'">{{ __('beauty::renewal.tab.'.$t) }}</x-ui.button>
            @endforeach
        </nav>
        <x-ui.print-view-button />
    </div>

    <section data-boxed data-renewal-list="{{ $tab }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @if ($rows === [])
            <x-ui.empty-state :message="__('beauty::renewal.none')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::renewal.customer') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::renewal.phone') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::renewal.plan') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::renewal.ends_on') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::renewal.price') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::renewal.asked_col') }}</th>
                    <th scope="col" class="print-hide text-left"><span class="sr-only">{{ __('beauty::renewal.action') }}</span></th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr data-renewal-row="{{ $r['public_id'] }}">
                            <td>
                                @if ($r['customer_key'] !== null)
                                    <a href="{{ route('beauty.customer.show', $r['customer_key']) }}" class="text-(--color-link) hover:underline">{{ $r['customer'] }}</a>
                                @else
                                    {{ $r['customer'] }}
                                @endif
                            </td>
                            <td class="font-mono">{{ $r['phone'] }}</td>
                            <td>{{ $r['plan'] }}</td>
                            <td class="tabular-nums">{{ $r['ends_on']->format('d/m/Y') }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($r['price']) }}</td>
                            <td>
                                @if ($r['problem'] !== null)
                                    <span class="text-(--color-danger)" data-renewal-problem>{{ $r['problem'] }}</span>
                                @elseif ($r['asked_at'] !== null)
                                    {{ $r['asked_at']->format('d/m/Y') }} · {{ __($r['link_open'] ? 'beauty::renewal.link_open' : 'beauty::renewal.link_closed') }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="print-hide">
                                @if (in_array($tab, [\App\Modules\Beauty\Services\MembershipRenewals::DUE, \App\Modules\Beauty\Services\MembershipRenewals::GRACE], true) && $r['asked_at'] === null)
                                    <form method="POST" action="{{ route('beauty.renewal.ask', $r['public_id']) }}" data-renewal-ask>
                                        @csrf
                                        <x-ui.button type="submit" tone="secondary" icon="send">{{ __('beauty::renewal.send_link') }}</x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="font-semibold">
                    <td colspan="4">{{ __('beauty::renewal.total') }}</td>
                    <td class="text-right tabular-nums" data-renewal-total>{{ \App\Core\Support\Money::format($total) }}</td>
                    <td colspan="2"></td>
                </tr></tfoot>
            </table>
            <x-ui.list-totals :rows="count($rows)" :totals="[['label' => __('beauty::renewal.price'), 'value' => \App\Core\Support\Money::format($total)]]" />
        @endif
    </section>
</x-layouts.app>

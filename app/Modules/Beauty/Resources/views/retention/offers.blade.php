{{-- ⭐ বিউটি — অফার আর তার ফল ([[\App\Modules\Beauty\Http\Controllers\Retention\OfferController::index()]]); "ফিরেছেন" = মেয়াদের ভেতরে বুকিং --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::retention.offer.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::retention.offer.title')" :subtitle="__('beauty::retention.offer.hint')" />
    <x-ui.errors />

    @if (! $greetReady) <p class="mb-2 text-sm text-(--color-ink-muted)" data-offer-greet-off>{{ __('beauty::retention.offer.greet_off') }}</p> @endif
    @if (! $winbackReady) <p class="mb-2 text-sm text-(--color-ink-muted)" data-offer-winback-off>{{ __('beauty::retention.offer.not_set') }}</p> @endif

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" action="{{ route('beauty.offer.index') }}" class="flex flex-wrap items-end gap-2" data-offer-filter>
            <x-ui.field id="offer-from" name="from" type="date" :label="__('beauty::report.from')" :value="$from->toDateString()" />
            <x-ui.field id="offer-to" name="to" type="date" :label="__('beauty::report.to')" :value="$to->toDateString()" />
            <x-ui.select id="offer-occasion" name="occasion" :label="__('beauty::retention.offer.occasion')"
                :options="__('beauty::retention.offer.occasions')" :selected="$occasion" :placeholder="__('beauty::retention.offer.all')" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::report.show') }}</x-ui.button>
        </form>
        <x-ui.print-view-button />
    </div>

    @if ($by !== [])
        <section data-boxed data-offer-results class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3">
            @foreach ($by as $kind => $v)
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-offer-result="{{ $kind }}">
                    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::retention.offer.occasions.'.$kind) }}</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $v['rate'] }}% <span class="text-xs font-normal text-(--color-ink-muted)">{{ __('beauty::retention.offer.rate') }}</span></p>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::retention.offer.sent_n') }} {{ $v['sent'] }} · {{ __('beauty::retention.offer.returned_n') }} {{ $v['returned'] }} · {{ __('beauty::retention.offer.coupons_used') }} {{ $v['used'] }}</p>
                </div>
            @endforeach
        </section>
    @endif

    <section data-boxed data-offer-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @if ($rows === [])
            <x-ui.empty-state :message="__('beauty::retention.offer.none')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::retention.offer.sent_at') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.offer.occasion') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.offer.customer') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::retention.offer.percent_col') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.offer.coupon_col') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.offer.valid_to') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::retention.offer.returned') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr data-offer-row="{{ $r['public_id'] }}">
                            <td class="tabular-nums">{{ $r['sent_at']->format('d/m/Y') }}</td>
                            <td>{{ __('beauty::retention.offer.occasions.'.$r['occasion']) }}</td>
                            <td>
                                @if ($r['customer_key'] !== null)
                                    <a href="{{ route('beauty.customer.show', $r['customer_key']) }}" class="text-(--color-link) hover:underline">{{ $r['customer'] }}</a>
                                @else
                                    {{ $r['customer'] }}
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ $r['percent'] > 0 ? $r['percent'].'%' : '—' }}</td>
                            <td>{{ ! $r['coupon'] ? '—' : __($r['coupon_used'] ? 'beauty::retention.offer.used' : 'beauty::retention.offer.not_used') }}</td>
                            <td class="tabular-nums">{{ $r['valid_to']->format('d/m/Y') }}</td>
                            <td class="tabular-nums" data-offer-returned="{{ $r['returned_at'] !== null ? 'yes' : 'no' }}">{{ $r['returned_at']?->format('d/m/Y') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.list-totals :rows="count($rows)" :totals="[
                ['label' => __('beauty::retention.offer.sent_n'), 'value' => (string) count($rows)],
                ['label' => __('beauty::retention.offer.returned_n'), 'value' => (string) collect($rows)->whereNotNull('returned_at')->count()],
            ]" />
        @endif
    </section>
</x-layouts.app>

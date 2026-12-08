{{--
    ⭐ ডিস্ট্রিবিউটরের ABOS সংযোগ — নমুনা v4-এর পর্দা ২০ (মালিক, ৫ ডিসেম্বর ২০২৬)।
    ⓘ মাথার সারি: শিরোনাম + ⓘ + ট্যাব (সংখ্যাসহ) + একটাই প্রধান বোতাম — এক সারিতে।
    ⓘ "দুই রকম তথ্য": দুটো পাশাপাশি, পণ্য ধরে যেটুকু মেলে না; কোনোটা চুপচাপ মোছে না — একটা বাছলে অন্যটা কারণসহ বাতিল।
--}}
@php
    use App\Core\Support\Money;
    use App\Modules\SalesIntel\Http\Controllers\Connect\AbosLinkController;

    $qty = fn (string $q) => \App\Core\Support\Money::quantity($q, 3);
    $pieces = fn ($e) => $qty($e->lines->reduce(fn (string $c, $l) => bcadd($c, bcsub((string) $l->qty, (string) $l->qty_returned, 3), 3), '0'));
    $who = fn ($e) => $e->source === 'sr' && $e->sr ? __('sales_intel::connect.sr_wrote', ['name' => $e->sr->name]) : __('sales_intel::connect.source.'.$e->source);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.abos_link') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="flex items-center gap-2 text-xl font-bold text-(--color-page-title,var(--color-ink))">
                {{ __('sales_intel::menu.abos_link') }}
                <x-ui.page-info :text="__('sales_intel::connect.link_info')" />
            </h1>
            <nav class="flex flex-wrap gap-1" aria-label="{{ __('sales_intel::menu.abos_link') }}">
                @foreach (AbosLinkController::TABS as $t)
                    <a href="{{ route('sales_intel.connect.link', ['tab' => $t]) }}" @if ($tab === $t) aria-current="page" @endif
                       class="rounded-(--radius-field) px-3 py-1.5 text-sm {{ $tab === $t ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-ink)' }}">
                        {{ __('sales_intel::connect.link_tab.'.$t) }} · <span class="num">{{ $counts[$t] }}</span>
                    </a>
                @endforeach
            </nav>
            @if ($mayLink)
                <x-ui.button class="ms-auto" tone="primary" icon="plus" :href="route('sales_intel.connect.keys.create', ['kind' => 'abos'])">{{ __('sales_intel::connect.link_new') }}</x-ui.button>
            @endif
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        @if ($tab !== 'twice')
            <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-muted) text-start text-xs text-(--color-ink-muted)">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::field.distributor') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::connect.field.their_abos') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::connect.field.products_matched') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::connect.field.last_arrived') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::connect.field.arrived_today') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('sales_intel::field.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($keys as $k)
                            @php
                                $today = collect($arrived->get($k->distributor_id, []))->map(fn ($r) => __('sales_intel::message.entry_kind.'.$r->kind).' '.$r->n)->implode(' · ');
                                $refusedToday = (int) ($refused[$k->id] ?? 0);
                            @endphp
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2">
                                    @if ($k->distributor)
                                        <a class="text-(--color-link) underline-offset-2 hover:underline" href="{{ route('sales_intel.distributors.show', $k->distributor_id) }}">{{ $k->distributor->code }} · {{ $k->distributor->name }}</a>
                                    @else — @endif
                                </td>
                                <td class="px-3 py-2" translate="no">{{ $k->remote_url ? parse_url($k->remote_url, PHP_URL_HOST) : __('sales_intel::connect.code_sent') }}</td>
                                <td class="px-3 py-2">
                                    {{ isset($products[$k->distributor_id]) ? __('sales_intel::connect.products_count', ['n' => $products[$k->distributor_id]]) : '—' }}
                                    @if ($refusedToday > 0)
                                        <span class="text-(--color-badge-danger-ink)">· {{ __('sales_intel::connect.refused_count', ['n' => $refusedToday]) }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 tabular-nums">{{ $k->last_used_at?->format('d-m-Y H:i') ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $today ?: '—' }}</td>
                                <td class="px-3 py-2">
                                    <x-ui.badge :tone="$k->last_used_at ? 'success' : 'pending'">{{ $k->last_used_at ? __('sales_intel::connect.linked') : __('sales_intel::connect.waiting_yes') }}</x-ui.badge>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-(--color-ink-muted)">{{ __('sales_intel::connect.no_links_'.$tab) }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <x-ui.pager :rows="$keys" />
                <x-ui.list-totals :rows="$keys" />
            </div>
        @else
            @forelse ($pairs as $p)
                @php [$a, $o] = [$p['abos'], $p['other']]; @endphp
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="text-base font-semibold">
                        {{ $a->entry_date->format('d-m-Y') }} · {{ $a->distributor?->name }} · {{ __('sales_intel::message.entry_kind.'.$a->kind) }}
                    </h2>
                    <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.twice_note') }}</p>

                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                        @foreach ([$o, $a] as $e)
                            <a href="{{ route('sales_intel.entries.show', $e->id) }}" class="block rounded-(--radius-field) border p-3 text-sm hover:bg-(--color-surface-hover) {{ $e->source === 'abos' ? 'border-(--color-brand-500) bg-(--color-surface-selected)' : 'border-(--color-border)' }}">
                                <b>{{ $who($e) }}</b><br>
                                {{ __('sales_intel::connect.pair_line', ['n' => $e->lines->count(), 'pcs' => $pieces($e)]) }} ·
                                <b class="tabular-nums">৳{{ Money::format($e->net_amount) }}</b>
                            </a>
                        @endforeach
                    </div>

                    @if ($p['rows'] !== [])
                        <table class="mt-3 w-full text-sm">
                            <caption class="sr-only">{{ __('sales_intel::connect.diff_caption') }}</caption>
                            <thead class="text-xs text-(--color-ink-muted)">
                                <tr>
                                    <th scope="col" class="py-1 text-start">{{ __('sales_intel::field.product') }}</th>
                                    <th scope="col" class="py-1 text-end">{{ $who($o) }}</th>
                                    <th scope="col" class="py-1 text-end">{{ $who($a) }}</th>
                                    <th scope="col" class="py-1 text-end">{{ __('sales_intel::connect.difference') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($p['rows'] as $r)
                                    <tr class="border-t border-(--color-border)">
                                        <td class="py-1" translate="no">{{ $r['product'] }}</td>
                                        <td class="py-1 text-end tabular-nums">{{ $qty($r['a']) }}</td>
                                        <td class="py-1 text-end tabular-nums">{{ $qty($r['b']) }}</td>
                                        <td class="py-1 text-end font-semibold tabular-nums">{{ $qty(bcsub($r['b'], $r['a'], 3)) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif

                    @if ($mayPick)
                        {{-- ⓘ প্রতিটা বোতামের নিজের formaction (কোনটা বাতিল হবে); ফর্মের নিজেরটা প্রথম বোতামের মতোই --}}
                        <form method="POST" action="{{ route('sales_intel.connect.link.pick', ['drop' => $a->id]) }}" class="mt-3 flex flex-wrap items-end justify-end gap-2"
                              data-confirm="{{ __('sales_intel::connect.pick_confirm') }}">
                            @csrf
                            <div class="min-w-64 flex-1">
                                <x-ui.field :id="'pick-note-'.$a->id" name="note" maxlength="500" autocomplete="off" :label="__('sales_intel::connect.pick_note')" />
                            </div>
                            <x-ui.button type="submit" tone="secondary" name="keep" :value="$o->id"
                                :formaction="route('sales_intel.connect.link.pick', ['drop' => $a->id])">{{ __('sales_intel::connect.keep_this', ['who' => $who($o)]) }}</x-ui.button>
                            <x-ui.button type="submit" tone="primary" name="keep" :value="$a->id"
                                :formaction="route('sales_intel.connect.link.pick', ['drop' => $o->id])">{{ __('sales_intel::connect.keep_this', ['who' => $who($a)]) }}</x-ui.button>
                        </form>
                    @endif
                </section>
            @empty
                <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-3 py-8 text-center text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.no_twice') }}</div>
            @endforelse
        @endif
    </div>
</x-layouts.app>

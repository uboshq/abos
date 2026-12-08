{{--
    ⭐ কোম্পানির সাথে সংযোগ — নমুনা v5 পর্দা ২৩ (পরিকল্পনা §১০; ৫ ডিসেম্বর ২০২৬)।
    ⓘ মাথার সারি: শিরোনাম + ⓘ + কোম্পানির ট্যাব + একটাই কাজের বোতাম — এক সারিতে। নিচে ধাপের সারি, তারপর দুই কার্ড পাশাপাশি
      (কোম্পানি · কী যায়, কখন), শেষে শেষ ৩ দিন।
    ⛔ চাবির লেখা কখনো ফেরে না — কেবল শেষ ৪ অক্ষর।
--}}
@php
    $kinds = ['primary', 'secondary', 'collection'];
    $supplierName = fn ($s) => $s ? ($s->name_bn ?: $s->name_en) : '';
    $on = $link === null || $link->is_active;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('purchase::company_link.title') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="flex items-center gap-2 text-xl font-bold text-(--color-page-title,var(--color-ink))">
                {{ __('purchase::company_link.title') }}
                <x-ui.page-info :text="__('purchase::company_link.info')" />
            </h1>
            <nav class="flex flex-wrap gap-1" aria-label="{{ __('purchase::company_link.company') }}">
                @foreach ($links as $l)
                    <a href="{{ route('purchase.company_link.index', ['link' => $l->id]) }}" @if ($link?->id === $l->id) aria-current="page" @endif
                       class="rounded-(--radius-field) px-3 py-1.5 text-sm {{ $link?->id === $l->id ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-ink)' }}">
                        {{ $supplierName($l->supplier) }}
                    </a>
                @endforeach
                <a href="{{ route('purchase.company_link.index', ['new' => 1]) }}" @if ($link === null) aria-current="page" @endif
                   class="rounded-(--radius-field) px-3 py-1.5 text-sm {{ $link === null ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-ink)' }}">
                    <span aria-hidden="true">＋</span> {{ $links->isEmpty() ? __('purchase::company_link.first') : __('purchase::company_link.another') }}
                </a>
            </nav>
            @if ($link !== null)
                <form method="POST" action="{{ route('purchase.company_link.stop', $link) }}" class="ms-auto"
                      @if ($link->is_active) data-confirm="{{ __('purchase::company_link.stop_confirm') }}" @endif>
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ $link->is_active ? __('purchase::company_link.stop') : __('purchase::company_link.start') }}</x-ui.button>
                </form>
            @endif
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        @if ($link !== null)
            {{-- ধাপ — কোথায় দাঁড়িয়ে --}}
            <ol class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('purchase::company_link.status') }}">
                @php
                    $steps = [
                        [true, __('purchase::company_link.step.door')],
                        [$link->tested_at !== null, $link->tested_at !== null ? __('purchase::company_link.step.test') : __('purchase::company_link.step.test_waiting')],
                        [$matched !== null && $matched['total'] > 0 && $matched['matched'] === $matched['total'],
                            __('purchase::company_link.step.products', ['m' => $matched['matched'] ?? 0, 't' => $matched['total'] ?? 0]), route('purchase.company_link.products', $link)],
                        [$link->is_active && $link->tested_at !== null, $link->is_active ? __('purchase::company_link.step.on') : __('purchase::company_link.step.off')],
                    ];
                @endphp
                @foreach ($steps as $i => $s)
                    <li class="flex items-center gap-2 rounded-full border px-3 py-1.5 {{ $s[0] ? 'border-(--color-border) bg-(--color-surface-card)' : 'border-(--color-badge-pending-ink) bg-(--color-badge-pending-bg)' }}">
                        <span aria-hidden="true" class="grid size-5 place-items-center rounded-full text-xs font-bold {{ $s[0] ? 'bg-(--color-badge-success-ink) text-white' : 'bg-(--color-badge-pending-ink) text-white' }}">{{ $s[0] ? '✓' : $i + 1 }}</span>
                        @if (isset($s[2]))
                            <a href="{{ $s[2] }}" class="text-(--color-link) hover:underline">{{ $s[1] }}</a>
                        @else
                            {{ $s[1] }}
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif

        <form method="POST" action="{{ $link ? route('purchase.company_link.update', $link) : route('purchase.company_link.store') }}" class="grid gap-4 lg:grid-cols-2">
            @csrf
            @if ($link) @method('PUT') @endif

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-bold">{{ __('purchase::company_link.company') }}</h2>
                <div class="mt-3 grid gap-3">
                    <x-ui.select name="supplier_id" :label="__('purchase::company_link.field.supplier')" :options="$suppliers"
                                 :selected="old('supplier_id', $link?->supplier_id)" required />
                    <x-ui.field name="remote_url" type="url" inputmode="url" spellcheck="false" autocomplete="off"
                                :label="__('purchase::company_link.field.remote_url')" :value="old('remote_url', $link?->remote_url)"
                                placeholder="https://erp.example.com…" required />
                    <x-ui.field name="token" type="password" spellcheck="false" autocomplete="new-password"
                                :label="__('purchase::company_link.field.token')"
                                :hint="$link ? __('purchase::company_link.field.token_keep', ['last' => $link->token_last_four]) : null"
                                placeholder="abos_si_…" :required="$link === null" />
                </div>

                @if ($link !== null)
                    <div role="status" class="mt-3 flex items-center gap-3 rounded-(--radius-field) border px-3 py-2.5
                         {{ $link->tested_at ? 'border-(--color-badge-success-ink)/30 bg-(--color-badge-success-bg)' : 'border-(--color-badge-pending-ink)/30 bg-(--color-badge-pending-bg)' }}">
                        <x-ui.badge :tone="$link->tested_at ? 'success' : 'pending'">{{ $link->tested_at ? __('purchase::company_link.answer.sent') : __('purchase::company_link.step.test_waiting') }}</x-ui.badge>
                        <div class="min-w-0">
                            @if ($link->tested_at)
                                <p class="font-bold">{{ $link->remote_distributor_code }} · {{ $link->remote_distributor_name }}</p>
                                <p class="text-xs text-(--color-ink-muted)">{{ __('purchase::company_link.known_as', ['at' => $link->tested_at->format('d-m-Y H:i')]) }}</p>
                            @else
                                <p class="text-sm">{{ __('purchase::company_link.not_tested') }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    @if ($link !== null)
                        {{-- ⓘ নিজের ফর্মে (নিচে) — এই ফর্মের PUT পরীক্ষার পথে যেত না --}}
                        <x-ui.button type="submit" tone="secondary" form="company-link-test">{{ __('purchase::company_link.test_again') }}</x-ui.button>
                    @endif
                    <x-ui.button type="submit" tone="primary">{{ __('purchase::company_link.save') }}</x-ui.button>
                </div>
            </section>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-bold">{{ __('purchase::company_link.what_when') }}</h2>
                <div class="mt-1 divide-y divide-(--color-border)">
                    @foreach ($kinds as $k)
                        <label class="flex cursor-pointer items-center justify-between gap-4 py-3">
                            <span>
                                <span class="block font-bold">{{ __('purchase::company_link.kind.'.$k) }}</span>
                                <span class="block text-xs text-(--color-ink-muted)">{{ __('purchase::company_link.kind_note.'.$k) }}</span>
                            </span>
                            <input type="hidden" name="sends_{{ $k }}" value="0">
                            <input type="checkbox" role="switch" name="sends_{{ $k }}" value="1" class="peer sr-only"
                                   @checked(old('sends_'.$k, $link ? $link->carries($k) : true))>
                            <span aria-hidden="true" class="relative h-7 w-12 flex-none rounded-full bg-(--color-border) transition-colors motion-reduce:transition-none motion-reduce:after:transition-none
                                  peer-checked:bg-(--color-badge-success-ink) peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-(--color-brand-500)
                                  after:absolute after:start-1 after:top-1 after:size-5 after:rounded-full after:bg-white after:shadow after:transition-transform
                                  peer-checked:after:translate-x-5 rtl:peer-checked:after:-translate-x-5"></span>
                        </label>
                    @endforeach
                    <div class="flex items-center justify-between gap-4 py-3">
                        <label for="send_at">
                            <span class="block font-bold">{{ __('purchase::company_link.field.send_at') }}</span>
                            <span class="block text-xs text-(--color-ink-muted)">{{ __('purchase::company_link.kind_note.send_at') }}</span>
                        </label>
                        <input id="send_at" name="send_at" type="time" value="{{ old('send_at', $link?->send_at ?? '22:00') }}" required
                               class="h-10 w-32 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-end tabular-nums">
                    </div>
                </div>
            </section>
        </form>

        @if ($link !== null)
            <form id="company-link-test" method="POST" action="{{ route('purchase.company_link.test', $link) }}" class="hidden">@csrf</form>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <div class="flex items-center justify-between px-4 pt-3">
                    <h2 class="font-bold">{{ __('purchase::company_link.last_days') }}</h2>
                    <a href="{{ route('purchase.company_link.log', $link) }}" class="text-sm text-(--color-link) hover:underline">{{ __('purchase::company_link.full_log') }} →</a>
                </div>
                <div class="overflow-x-auto p-4 pt-2">
                    <table class="w-full text-sm">
                        <thead class="bg-(--color-surface-muted) text-xs text-(--color-ink-muted)">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.day') }}</th>
                                @foreach ($kinds as $k)
                                    <th scope="col" class="px-3 py-2 text-end">{{ __('purchase::company_link.kind.'.$k) }}</th>
                                @endforeach
                                <th scope="col" class="px-3 py-2 text-start">{{ __('purchase::company_link.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($days as $date => $rows)
                                @php
                                    $of = fn (string $k) => $rows->where('kind', $k)->where('status', 'sent');
                                    $isToday = $date === today()->toDateString();
                                    $bad = $rows->where('status', '!=', 'sent')->count();
                                @endphp
                                <tr class="border-t border-(--color-border)">
                                    <td class="px-3 py-2 tabular-nums">{{ \Illuminate\Support\Carbon::parse($date)->format('d-m-Y') }}</td>
                                    <td class="px-3 py-2 text-end tabular-nums">
                                        @php $p = $of('primary'); @endphp
                                        {{ $p->isEmpty() ? '—' : __('purchase::company_link.bills_n', ['n' => $p->count(), 'p' => $p->sum('lines')]) }}
                                    </td>
                                    <td class="px-3 py-2 text-end tabular-nums">
                                        @php $s = $of('secondary')->first(); @endphp
                                        {{ $s ? __('purchase::company_link.products_pieces', ['p' => $s->lines, 'q' => \App\Core\Support\Money::quantity($s->qty, 3)]) : '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-end tabular-nums">
                                        @php $c = $of('collection'); @endphp
                                        {{ $c->isEmpty() ? '—' : '৳'.\App\Core\Support\Money::format((string) $c->sum('amount')) }}
                                    </td>
                                    <td class="px-3 py-2">
                                        @if ($bad > 0)
                                            <a href="{{ route('purchase.company_link.log', ['link' => $link->id, 'tab' => 'refused']) }}"><x-ui.badge tone="danger">{{ __('purchase::company_link.some_refused') }}</x-ui.badge></a>
                                        @elseif ($rows->isNotEmpty())
                                            <x-ui.badge tone="success">{{ __('purchase::company_link.went', ['at' => $rows->max('sent_at')->format('H:i')]) }}</x-ui.badge>
                                        @elseif ($isToday && $on)
                                            <x-ui.badge tone="pending">{{ __('purchase::company_link.will_go', ['at' => $link->send_at]) }}</x-ui.badge>
                                        @else
                                            <span class="text-(--color-ink-muted)">{{ __('purchase::company_link.nothing') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>

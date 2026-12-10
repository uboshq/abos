{{--
    ⭐ API দলিল, বাংলা/English — নমুনা v6-এর পর্দা ২৭ (১০ ডিসেম্বর ২০২৬; [[ApiDocController]])।
    ⓘ মাথায়: শিরোনাম, ভাষার ট্যাব (বাংলা · English), OpenAPI ফাইল, পরীক্ষার চাবি। বাঁয়ে সূচি, ডানে আটটা অংশ।
    ⓘ এন্ট্রির অংশে ঘরের ছক আর একটা উদাহরণ (202: কোড অপেক্ষায়) — নমুনার মতো।
    ⓘ লেখা `$lang`-এ, পর্দার ভাষা যা-ই হোক; ঘর আর ঠিকানার নাম সবসময় ইংরেজি (translate="no")।
--}}
@php
    $d = fn (string $k, array $r = []) => __('sales_intel::docs.'.$k, $r, $lang);
    $sections = ['start', 'keys', 'idem', 'errors', 'entries', 'stock', 'read', 'hook'];
    $tabs = [
        ['key' => 'bn', 'label' => 'বাংলা', 'url' => route('sales_intel.connect.docs', ['lang' => 'bn']), 'active' => $lang === 'bn'],
        ['key' => 'en', 'label' => 'English', 'url' => route('sales_intel.connect.docs', ['lang' => 'en']), 'active' => $lang === 'en'],
    ];
    $fields = [
        ['kind', 't_text', true], ['entry_date', 't_date', true], ['distributor', 't_text', true], ['sr', 't_text', true],
        ['outlet', 't_text', false], ['product', 't_text', true, 'lines[].product'], ['qty', 't_number', true, 'lines[].qty'], ['rate', 't_money', false, 'lines[].rate'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $d('title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$d('title')" :info="$d('info')" />
    </x-slot:header>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <x-ui.list-tabs :tabs="$tabs" :label="$d('title')" />
        <div class="flex flex-wrap gap-2">
            <x-ui.button tone="secondary" :href="asset('docs/sales-intel-openapi.yaml')" download>{{ $d('openapi') }}</x-ui.button>
            <x-ui.button tone="primary" :href="route('sales_intel.connect.keys.create')">{{ $d('test_key') }}</x-ui.button>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-[14rem_1fr]" lang="{{ $lang }}">
        <nav aria-label="{{ $d('toc') }}" data-boxed class="h-fit rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 lg:sticky lg:top-4">
            <h2 class="mb-2 text-xs font-semibold text-(--color-ink-muted)">{{ $d('toc') }}</h2>
            <ol class="space-y-1 text-sm">
                @foreach ($sections as $s)
                    <li><a href="#doc-{{ $s }}" class="inline-flex min-h-6 items-center text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2">{{ $d('s.'.$s.'.h') }}</a></li>
                @endforeach
            </ol>
        </nav>

        <div class="min-w-0 space-y-4">
            @foreach ($sections as $s)
                <section id="doc-{{ $s }}" data-boxed class="scroll-mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="text-base font-semibold">{{ $d('s.'.$s.'.h') }}</h2>
                    <p class="mt-2 text-sm leading-relaxed">{{ $d('s.'.$s.'.p', ['base' => $base]) }}</p>

                    @if ($s === 'entries')
                        <div class="mt-3 overflow-x-auto" tabindex="0" role="region" aria-label="{{ $d('s.'.$s.'.h') }}">
                            <table class="ui-grid w-full text-sm">
                                <thead class="border-b border-(--color-border) text-2xs text-(--color-ink-muted)">
                                    <tr>
                                        <th scope="col" class="text-start">{{ $d('field') }}</th>
                                        <th scope="col" class="text-start">{{ $d('type') }}</th>
                                        <th scope="col" class="text-start">{{ $d('required') }}</th>
                                        <th scope="col" class="text-start">{{ $d('meaning') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($fields as $f)
                                        <tr class="border-b border-(--color-border)">
                                            <td><code class="font-mono text-xs" translate="no">{{ $f[3] ?? $f[0] }}</code></td>
                                            <td>{{ $d($f[1]) }}</td>
                                            <td>{{ $f[2] ? $d('yes') : $d('no') }}</td>
                                            <td>{{ $d('f.'.$f[0]) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <h3 class="mt-3 text-sm font-semibold">{{ $d('example') }}</h3>
                        <pre tabindex="0" aria-label="{{ $d('example') }}" class="mt-1 overflow-x-auto rounded-(--radius-field) bg-(--color-surface-sunken) p-3 font-mono text-xs leading-relaxed" translate="no">POST {{ $base }}/entries
Authorization: Bearer abos_si_test_••••a91c
Idempotency-Key: CITY-{{ now()->format('Y-m-d') }}-0001

{ "kind": "secondary", "entry_date": "{{ now()->format('Y-m-d') }}",
  "distributor": "D-0301", "sr": "C-SR-12", "outlet": "C-OUT-5531",
  "lines": [ { "product": "8941100500017", "qty": 48 },
             { "product": "P-1003", "qty": 24 } ] }

HTTP/1.1 202 Accepted
{ "data": { "id": "9f1c…", "status": "waiting",
  "waiting": [ { "kind": "product", "code": "P-1003" } ] } }</pre>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</x-layouts.app>

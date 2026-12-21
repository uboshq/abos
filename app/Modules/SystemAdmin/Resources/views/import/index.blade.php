{{--
    পুরনো খাতা থেকে আনা।

    দুই ধাপ: আগে দেখা, তারপর বসানো। একধাপে করলে তিনশো সারির মধ্যে দুইটা
    ভুল থাকলে ব্যবহারকারী জানতেন না কোন দুইটা — "ইমপোর্ট ব্যর্থ" বলে
    থামলে ফাইলটা চোখে খুঁজতে হত।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('core.import.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('core.import.title')" :subtitle="__('core.import.note')" />
    </x-slot:header>

    @if ($errors->any())
        <div role="alert"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                    text-(--color-badge-danger-ink)">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ⭐ CRM ষষ্ঠ তালিকা ৫০ — ভুল সারির ফাইল: ঠিক করে আবার পাঠানোর জন্য (একবার নামানো যায়) --}}
    @if (session('import_error_file'))
        <p data-import-error-file class="mb-4 text-sm">
            <a class="text-(--color-link) hover:underline" href="{{ route('system_admin.import.errors', session('import_error_file')) }}">{{ __('core.import.error_file') }}</a>
        </p>
    @endif

    {{-- বসানোর ফল --}}
    @if ($result)
        {{-- আংশিক ইমপোর্টের জোরালো সতর্কবার্তা — সংখ্যার আগে, লাল।
             "৮ সফল, ২ ব্যর্থ" একটা পরিসংখ্যান; কিছু ইমপোর্ট (খোলার জের)
             একটা দলিল, আর অর্ধেক দলিল নীরব ভুল। ImportController বার্তাটা
             ঠিক করে দেয় — সাধারণ, নয়তো ইমপোর্টারের নিজের কড়া বার্তা। --}}
        @if (! empty($result['warning']))
            <div role="alert"
                 class="mb-4 rounded-(--radius-card) border-2 border-(--color-danger)
                        bg-(--color-surface-card) p-4">
                <p class="font-semibold text-(--color-danger)">
                    {{ $result['warning'] }}
                </p>
            </div>
        @endif

        <div role="status"
             class="mb-4 rounded-(--radius-card) border border-(--color-border)
                    bg-(--color-surface-card) p-4">
            <p class="font-semibold text-(--color-badge-success-ink)">
                {{ trans_choice('core.import.imported', $result['imported'], ['count' => $result['imported']]) }}
            </p>

            @if ($result['failed'] !== [])
                {{-- ব্যর্থ সারিগুলো লুকানো হয় না: ব্যবহারকারী ওগুলো ঠিক
                     করে আবার পাঠাবেন, আর কোনটা কেন ব্যর্থ তা না জানলে
                     পুরো ফাইলটা আবার দেখতে হত। --}}
                <p class="mt-2 text-sm text-(--color-danger)">
                    {{ trans_choice('core.import.bad_rows', count($result['failed']), ['count' => count($result['failed'])]) }}
                </p>

                <ul class="mt-2 space-y-1 text-2xs text-(--color-ink-muted)">
                    @foreach ($result['failed'] as $failure)
                        <li>
                            <span class="num font-medium">{{ __('core.import.line') }} {{ $failure['line'] }}</span>
                            — {{ $failure['error'] }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">

        {{-- ⓘ x-data সেকশনে — ধরন বাছাই নিচের আগে-ভরা নমুনার ছাঁকনিও দেখায়/লুকায় (দুই ফর্ম, একটার ভেতরে আরেকটা চলে না) --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4"
                 x-data="{ kind: '{{ $checked['kind'] ?? $preselect ?? array_key_first($kinds) }}' }">
            <form method="POST" enctype="multipart/form-data"
                  action="{{ route('system_admin.import.check') }}"
                  class="space-y-3">
                @csrf

                <x-ui.select name="kind" :label="__('core.import.what')"
                             :options="$kinds"
                             x-model="kind"
                             :selected="$checked['kind'] ?? $preselect ?? null" required />

                {{-- নমুনা ফাইলের লিংক বাছাইয়ের সাথে বদলায়, নাহলে
                     ব্যবহারকারী গ্রাহক বেছে সরবরাহকারীর নমুনা নামাতেন --}}
                <p>
                    <a :href="'{{ route('system_admin.import.template', ['kind' => 'KIND']) }}'.replace('KIND', kind)"
                       class="text-sm text-(--color-brand-500) underline-offset-2 hover:underline">
                        ↓ {{ __('core.import.template') }}
                    </a>
                </p>

                {{-- ⓘ বাংলা ফাইল-বোতাম নিজের <label> আনে — তাই বাইরেরটা div (লেবেলের ভেতরে লেবেল চলে না) --}}
                <div class="block">
                    <span class="mb-1 block text-sm font-medium">{{ __('core.import.file') }}</span>
                    <x-ui.file-input id="import-file" name="file" accept=".csv,.xlsx,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required />
                </div>

                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" tone="secondary">
                        {{ __('core.import.check') }}
                    </x-ui.button>

                    {{-- বসানোর বোতামটা একই ফর্মে, শুধু action আলাদা।

                         আলাদা ফর্ম করলে ফাইলটা দুইবার বাছতে হত: ব্রাউজার
                         নিরাপত্তার কারণে একটা file input-এর মান আরেকটায়
                         কপি করতে দেয় না। --}}
                    <x-ui.button type="submit" tone="primary"
                                 formaction="{{ route('system_admin.import.store') }}">
                        {{ __('core.import.commit') }}
                    </x-ui.button>
                </div>
            </form>

            {{-- ⭐ এখনকার সারিসহ নমুনা, ছাঁকনিতে (MRG, ২১ ডিসেম্বর ২০২৬ — দামের ফাইল; [[PrefillsItsTemplate]]) --}}
            @foreach ($prefills as $prefillKind => $filters)
                <form method="GET" action="{{ route('system_admin.import.template', ['kind' => $prefillKind]) }}"
                      x-show="kind === '{{ $prefillKind }}'" @if (($checked['kind'] ?? $preselect ?? array_key_first($kinds)) !== $prefillKind) x-cloak @endif
                      class="mt-4 space-y-3 border-t border-(--color-border) pt-4" data-prefill-form="{{ $prefillKind }}">
                    <p class="text-sm font-medium">{{ __('core.import.prefill_filters') }}</p>
                    @foreach ($filters as $name => $filter)
                        <x-ui.select :name="$name" :label="$filter['label']"
                                     :options="['' => __('core.import.prefill_all')] + $filter['options']"
                                     :selected="$prefillChosen[$name] ?? ''" />
                    @endforeach
                    <x-ui.button type="submit" tone="secondary">↓ {{ __('core.import.prefill_download') }}</x-ui.button>
                </form>
            @endforeach
        </section>

        {{-- যাচাইয়ের ফল --}}
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) lg:col-span-2">
            @if (! $checked)
                <x-ui.empty-state :message="__('core.import.note')" />
            @else
                <div class="flex flex-wrap items-center gap-3 border-b border-(--color-border) px-4 py-3">
                    <span class="font-semibold text-(--color-badge-success-ink)">
                        {{ trans_choice('core.import.ok_rows', $checked['ok'], ['count' => $checked['ok']]) }}
                    </span>

                    @if ($checked['bad'] > 0)
                        <span class="text-(--color-danger)">
                            {{ trans_choice('core.import.bad_rows', $checked['bad'], ['count' => $checked['bad']]) }}
                        </span>
                    @endif

                    {{-- ⭐ বদলহীন সারি পাতায় আসে না, কেবল গোনা ([[PreviewsARow]]) --}}
                    @if (($checked['unchanged'] ?? 0) > 0)
                        <span data-unchanged class="text-(--color-ink-muted)">
                            {{ trans_choice('core.import.unchanged_rows', $checked['unchanged'], ['count' => $checked['unchanged']]) }}
                        </span>
                    @endif
                </div>

                @if (($checked['hidden'] ?? 0) > 0)
                    <p data-hidden-rows class="border-b border-(--color-border) px-4 py-2 text-sm text-(--color-ink-muted)">
                        {{ __('core.import.hidden_rows', ['count' => number_format($checked['hidden'])]) }}
                    </p>
                @endif

                @if ($checked['truncated'])
                    {{-- সীমা ছাড়ালে চুপচাপ কাটা হয় না — কাটলে ব্যবহারকারী
                         ভাবতেন পুরো ফাইলটাই ঢুকেছে --}}
                    <p class="border-b border-(--color-border) bg-(--color-badge-pending-bg) px-4 py-2
                              text-sm text-(--color-badge-pending-ink)">
                        {{ __('core.import.truncated', ['max' => number_format($checked['max'] ?? $maxRows)]) }}
                    </p>
                @endif

                {{-- ⭐ আগে → পরে — যে ইমপোর্ট দেখায় ([[PreviewsARow]]), কেবল তার বেলায়; ⓘ মন্তব্য আর হিসাব ট্যাগের বাইরে (একটা কোটে অ্যাট্রিবিউট শেষ হয়ে যেত) --}}
                @php
                    $importEmpty = ($checked['unchanged'] ?? 0) > 0 ? __('core.import.nothing_changed') : __('core.import.empty_file');
                    $importColumns = [
                        ['key' => 'line', 'label' => __('core.import.line'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $r['line']],
                        ['key' => 'name', 'label' => __('supplier::field.name'), 'render' => fn ($r) => $r['data']['name_en'] ?? ''],
                    ];
                    if (collect($checked['rows'])->contains(fn ($r) => isset($r['preview']))) {
                        $importColumns[] = ['key' => 'preview', 'label' => __('core.import.preview'), 'render' => fn ($r) => $r['preview'] ?? ''];
                    }
                    $importColumns[] = ['key' => 'errors', 'label' => __('core.import.problem'), 'render' => fn ($r) => view('system_admin::import.partials.row-state', ['row' => $r])];
                @endphp
                <x-ui.table :empty="$importEmpty" :rows="$checked['rows']" :columns="$importColumns" />
            @endif
        </section>
    </div>
</x-layouts.app>

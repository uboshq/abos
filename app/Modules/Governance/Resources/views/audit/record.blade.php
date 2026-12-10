{{--
    একটা রেকর্ডের পুরো ইতিহাস — তৈরি থেকে আজ পর্যন্ত।

    ── কেন এই পর্দাটা আলাদা ────────────────────────────────────────────
    মূল তালিকা প্রশ্নের উত্তর দেয় "আজ কে কী করেছে"। এই পর্দাটা উল্টো
    প্রশ্নের: "এই বিলটার সাথে কী কী হয়েছে"। দুইটা আলাদা প্রশ্ন, আর
    একটার উত্তর দিয়ে অন্যটা খুঁজতে গেলে ছাঁকনি নিয়ে ধস্তাধস্তি করতে হত।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $trail->title() }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header
            :title="$trail->title()"
            :subtitle="$trail->moduleLabel() . ' · ' . trans_choice('core.count.records', $history->total(), ['count' => $history->total()])">
            <x-slot:actions>
                {{--
                    সময়যন্ত্রের দরজা।

                    এই পাতাটাই ওটার স্বাভাবিক জায়গা: এখানে এসে মানুষ
                    ইতিমধ্যে একটা নির্দিষ্ট কাগজের কথা ভাবছেন, আর পরের
                    প্রশ্নটা প্রায়ই "তাহলে ওইদিন এটা কেমন ছিল"।
                --}}
                <x-ui.button :href="route('governance.audit.at', $trail->id)">
                    {{ __('governance::label.time_machine') }}
                </x-ui.button>

                <x-ui.button :href="route('governance.audit.index')">
                    {{ __('governance::label.back_to_trail') }}
                </x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    @if ($record === null)
        <p class="mb-4 rounded-(--radius-field) bg-(--color-surface-hover) px-3 py-2 text-2xs
                  text-(--color-ink-muted)">
            {{ __('governance::message.record_gone') }}
        </p>
    @endif

    {{-- ⭐ আগের-পরের মানে খোঁজা — কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ১৩ ([[AuditController::record()]]) --}}
    <form method="GET" action="{{ route('governance.audit.record', $trail->id) }}" data-history-search role="search"
          class="mb-3 flex flex-wrap items-center gap-2">
        <label class="flex min-w-0 flex-1 items-center gap-2 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 sm:max-w-md">
            <x-ui.icon name="search" class="size-4 text-(--color-ink-muted)" />
            <input type="search" name="q" value="{{ $term }}" placeholder="{{ __('governance::label.search_values') }}"
                   aria-label="{{ __('governance::label.search_values') }}"
                   class="min-h-(--spacing-touch) w-full border-0 bg-transparent p-0 text-sm focus:ring-0">
        </label>
        <x-ui.button type="submit" tone="secondary">{{ __('core.action.search') }}</x-ui.button>
    </form>

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table
            :empty="__('governance::message.nothing_yet')"
            :rows="$history"
            :columns="[
                ['key' => 'created_at', 'label' => __('governance::field.when'), 'width' => '12rem',
                 'render' => fn ($t) => \App\Core\Support\DateFormat::spoken($t->created_at)],
                ['key' => 'user', 'label' => __('governance::field.who'), 'width' => '11rem',
                 'render' => fn ($t) => view('governance::partials.user-link', [
                     'id' => $t->user_id,
                     'label' => $t->user?->name ?? __('governance::message.system'),
                 ])],
                ['key' => 'action', 'label' => __('governance::field.action'), 'width' => '8rem',
                 'render' => fn ($t) => \App\Models\AuditTrail::actionInWords($t->action)],
                ['key' => 'changes', 'label' => __('governance::field.changes'),
                 'render' => fn ($t) => view('governance::audit.partials.summary', ['trail' => $t])],
                ['key' => 'open', 'label' => '—', 'width' => '6rem',
                 'render' => fn ($t) => view('governance::audit.partials.open', ['trail' => $t])],
            ]" />
    </div>

    <div class="mt-4"><x-ui.pager :rows="$history" /></div>
    <x-ui.list-totals :rows="$history" />
</x-layouts.app>

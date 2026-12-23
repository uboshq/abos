{{--
    এলাকার গাছ — দেশ › বিভাগ › জোন › রিজিয়ন › এরিয়া › পয়েন্ট › রুট।

    হিসাবের ছকের মতোই গাছ, আর একই কারণে: "রুট-৩" একা কিছু বলে না,
    "ময়মনসিংহ › ত্রিশাল › রুট-৩" বলে।

    চালু স্তরগুলো শিরোনামের নিচে দেখানো হয়, কারণ জোন ও এরিয়া বন্ধ
    থাকলে ব্যবহারকারী বুঝবে না কেন তার রিজিয়নের বাবা সরাসরি বিভাগ।
--}}
@php
    $columns = [
                ['key' => 'code', 'label' => __('master_data::field.code'), 'width' => '9rem',
                 'render' => fn ($l) => view('master_data::location.partials.code', ['location' => $l])],
                // ⭐ স্তরের তালিকায় "পথ" নয় — নিজের নাম, আর উপরের প্রতিটা স্তর নিজের কলামে (মালিকের নমুনা, ২৫ নভেম্বর ২০২৬)
                ...($level === null ? [
                    ['key' => 'name_en', 'label' => __('master_data::field.path'),
                     'render' => fn ($l) => $l->path()],
                    ['key' => 'level', 'label' => __('master_data::field.level'), 'width' => '9rem',
                     'render' => fn ($l) => __('master_data::level.' . $l->level)],
                ] : [
                    ['key' => 'name_en', 'label' => __('master_data::level.'.$level),
                     'render' => fn ($l) => new \Illuminate\Support\HtmlString('<span class="font-medium">'.e($l->name()).'</span>')],
                    ...array_map(fn (string $up) => ['key' => 'up_'.$up, 'label' => __('master_data::level.'.$up),
                        'render' => fn ($l) => $map->name($map->above((int) $l->id, $up)) ?: '—'], $upper),
                    // ⭐ শাখা — কেবল "সব শাখা" দেখলে; একটা শাখা বাছা থাকলে নাম উপরেই লেখা (মালিক, ২৫ নভেম্বর ২০২৬)
                    ...($oneBranch ? [] : [['key' => 'branch', 'label' => __('master_data::field.branch'), 'render' => fn ($l) => $l->branch?->name() ?? __('master_data::message.every_branch')]]),
                    ...(in_array($level, [\App\Modules\MasterData\Models\Location::POINT, \App\Modules\MasterData\Models\Location::ROUTE, \App\Modules\MasterData\Models\Location::COUNTRY], true) ? [] : [
                        // ⓘ কয়টা পয়েন্ট — চাপলে পয়েন্টের তালিকা, এই জায়গায় ছাঁকা
                        ['key' => 'points', 'label' => __('master_data::level.point'), 'numeric' => true, 'width' => '7rem',
                         'render' => fn ($l) => ($n = $map->points((int) $l->id)) === 0 ? '0' : new \Illuminate\Support\HtmlString(
                             '<a class="text-(--color-link)" href="'.e(route('master_data.location.level', ['level' => 'point', $l->level => [$l->id]])).'">'.$n.'</a>')],
                    ]),
                ]),
                ['key' => 'assigned_to', 'label' => __('master_data::field.assigned_to'), 'width' => '11rem',
                 'render' => fn ($l) => $l->assignee?->name ?? '—'],
                // ⭐ বিক্রয়ের দায়িত্ব — আজ চালু এলাকা-বাঁধন, এক কোয়েরিতে আনা (মালিক, ২৩ নভেম্বর ২০২৬)
                ['key' => 'responsibility', 'label' => __('master_data::field.responsibility'), 'width' => '14rem',
                 'render' => fn ($l) => implode(', ', $responsible[$l->id] ?? []) ?: '—'],
                // অবস্থা — নিষ্ক্রিয় সারি তালিকায় থাকে, মালিকের নির্দেশ, ২০ সেপ্টেম্বর ২০২৬
                ['key' => 'state', 'label' => __('core.table.status'), 'width' => '8rem',
                 'render' => fn ($l) => view('master_data::location.partials.state', ['location' => $l])],
                // সম্পাদনা · সক্রিয়/নিষ্ক্রিয় · মুছুন — মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬
                ['key' => 'actions', 'label' => __('core.table.action_menu'), 'width' => '8rem',
                 'render' => fn ($l) => view('master_data::location.partials.actions', ['location' => $l])],
            ];

    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের ঘরগুলো, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $facetPanel = $level !== null ? $filters : \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::flag('inactive', __('master_data::action.show_inactive')),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('master_data::menu.locations') }}</x-slot:title>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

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

    @if ($total === 0)
        {{-- খালি তালিকা — দেশ ও বিভাগ সবার জন্য এক, তাই ওগুলো হাতে
             লিখতে বলার মানে নেই। ভুল বানানে ঢুকলে পরে রিপোর্টে দুইটা
             "ময়মনসিংহ" দেখা যেত। --}}
        <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-8 text-center">
            <h2 class="text-lg font-semibold">{{ __('master_data::message.empty_locations') }}</h2>

            <p class="mx-auto mt-2 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ __('master_data::message.empty_locations_note') }}
            </p>

            @can('master_data.manage')
                <div class="mt-4 flex flex-wrap justify-center gap-2">
                    <form method="POST" action="{{ route('master_data.location.install') }}">
                        @csrf
                        <x-ui.button type="submit" tone="primary">
                            {{ __('master_data::action.install_bangladesh') }}
                        </x-ui.button>
                    </form>

                    <x-ui.button tone="secondary" :href="route('master_data.location.create')">
                        {{ __('master_data::action.new') }}
                    </x-ui.button>
                </div>
            @endcan
        </div>
    @else
        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                    bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                {{-- ⓘ মই-টা ("দেশ › বিভাগ › …") আর শিরোনামের পাশে লেখা নেই —
                     ১৯ সেপ্টেম্বর ২০২৬। নিচের ট্যাবগুলো ঠিক ঐ কথাটাই বলে,
                     আর বেশি বলে: প্রতিটায় ক্লিক করা যায়, পাশে সংখ্যা থাকে।
                     ⚠️ দুইটা একসাথে থাকলে একই মই পর্দায় দুইবার — মালিক ধূসর
                     লেখাটাকেই দাগিয়ে বলেছিলেন "এগুলো আলাদা ট্যাব হবে"। --}}
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['code', 'name_az', 'name_za', 'newest'])" :title="__('master_data::menu.locations')"
                :columns="$columns" :facets="$facetPanel" :export="$level !== null || $q" :print="$level !== null || $q">
        <x-slot:actions>
            @can('master_data.manage')
                    {{-- ⓘ স্তরের পাতায় বোতামটা **ঐ স্তরেরই** — "নতুন পয়েন্ট",
                         কেবল "নতুন" নয়। ⚠️ আর উপরের স্তর খালি থাকলে বোতামটা
                         বসে না: নিচে একটা বার্তা আগে কোনটা বানাতে হবে বলে দেয়,
                         আর একটা মৃত বোতামের চেয়ে সেটাই কাজের। --}}
                    @if ($level !== null && ! $parentsMissing)
                        <x-ui.button tone="primary" icon="plus"
                                     :href="route('master_data.location.create', ['level' => $level])">
                            {{ __('master_data::action.new_level', ['level' => __('master_data::level.' . $level)]) }}
                        </x-ui.button>
                    @elseif ($level === null && $total > 0)
                        {{-- ⓘ গাছের ট্যাবেও বোতামটা নিজের স্তরের নাম বলে: ফর্মে
                             স্তর আর বদলানো যায় না, তাই সাদা "নতুন" চাপলে কী
                             তৈরি হবে তা আগেই জানা থাকা চাই। নিচের স্তরগুলো গাছের
                             সারির "+" বা নিজের ট্যাব থেকে। --}}
                        <x-ui.button tone="primary" icon="plus"
                                     :href="route('master_data.location.create', ['level' => $ladder[0]])">
                            {{ __('master_data::action.new_level', ['level' => __('master_data::level.' . $ladder[0])]) }}
                        </x-ui.button>
                    @endif
                @endcan
        </x-slot:actions>
                </x-ui.toolbar>
            </form>

            {{-- ⭐ স্তরের ট্যাব — মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬।

                 *"ei sob alada alada create hobe alada list hobe, Tree hobe"*।
                 ⓘ প্রথমটা "গাছ" — গোটা পিরামিড এক সাথে; বাকিগুলো মই-এর
                 ক্রমে, প্রতিটায় নিজের তালিকা আর নিজের "নতুন" বোতাম।

                 ⭐ পাশের সংখ্যাটাই পথ দেখায়: "এরিয়া ০" চোখে পড়লেই বোঝা যায়
                 পয়েন্ট বানানোর আগে কী লাগবে — আলাদা কোনো নির্দেশনা লিখতে হয় না।

                 ⓘ মই-টা সেটিংস থেকে আসে, তাই জোন বা এরিয়া বন্ধ থাকলে
                 তাদের ট্যাবও থাকে না। --}}
            <nav class="flex flex-wrap gap-1 border-b border-(--color-border) px-3 py-2"
                 aria-label="{{ __('master_data::message.levels_nav') }}">
                @php
                    $tab = 'inline-flex items-center gap-1.5 rounded-(--radius-field) px-3 py-1.5 text-sm transition-colors';
                    $tabOn = 'bg-(--color-brand-500) text-white';
                    $tabOff = 'text-(--color-ink-muted) hover:bg-(--color-surface-hover)';
                @endphp

                <a href="{{ route('master_data.location.index') }}"
                   @class([$tab, $level === null ? $tabOn : $tabOff])
                   @if ($level === null) aria-current="page" @endif>
                    {{ __('master_data::message.tree_tab') }}
                </a>

                @foreach ($ladder as $step)
                    <a href="{{ route('master_data.location.level', ['level' => $step]) }}"
                       @class([$tab, $level === $step ? $tabOn : $tabOff])
                       @if ($level === $step) aria-current="page" @endif>
                        {{ __('master_data::level.' . $step) }}
                        <span class="num text-xs opacity-80">{{ $counts[$step] ?? 0 }}</span>
                    </a>
                @endforeach
            </nav>

            @if ($level !== null)
                {{-- ⭐ উপরের স্তর খালি — পরের ধাপটা সোজা বলা। ⛔ নাহলে এই
                     পাতায় কেবল একটা খালি তালিকা থাকত আর কোনো বোতাম নয়,
                     আর মানুষ বুঝতেন না কেন কিছু বানানো যাচ্ছে না। --}}
                @if ($parentsMissing)
                    <div class="flex flex-wrap items-center gap-3 border-b border-(--color-border)
                                bg-(--color-badge-pending-bg) px-4 py-3 text-sm text-(--color-badge-pending-ink)"
                         role="status">
                        <span class="flex-1">
                            {{ __('master_data::message.need_parent_first', [
                                'parent' => __('master_data::level.' . $parentLevel),
                                'level' => __('master_data::level.' . $level),
                            ]) }}
                        </span>

                        @can('master_data.manage')
                            <x-ui.button tone="primary" icon="plus"
                                         :href="route('master_data.location.create', ['level' => $parentLevel])">
                                {{ __('master_data::action.new_level', ['level' => __('master_data::level.' . $parentLevel)]) }}
                            </x-ui.button>
                        @endcan
                    </div>
                @endif

                <x-ui.table
                    :compact="\App\Core\Support\Ui::compact()"
                    :empty="__('master_data::message.level_empty', ['level' => __('master_data::level.' . $level)])"
                    :rows="$rows"
                    :columns="$columns" />

                @if ($rows->hasPages())
                    <div class="border-t border-(--color-border) px-4 py-3">
                        <x-ui.pager :rows="$rows" />
                    </div>
                @endif

                {{-- ⓘ এক পাতার তালিকাতেও সারির সংখ্যা — পাতা ভাগের শর্তের বাইরে --}}
                <x-ui.list-totals :rows="$rows" />
            @elseif ($tooManyToShow)
                <div class="border-b border-(--color-border) bg-(--color-surface-app) px-4 py-3 text-sm">
                    {{ __('master_data::message.too_many', ['count' => $total]) }}
                </div>
            @endif

            @if ($level === null && $q)
                <x-ui.table
            :compact="\App\Core\Support\Ui::compact()"
                    :empty="request()->except(['page', 'per_page']) !== [] ? __('core.empty.no_results') : __('core.empty.nothing_here')"
                    :rows="$results"
                    :columns="$columns" />
            @elseif ($level === null && ! $tooManyToShow)
                <div class="overflow-x-auto">
                    <table class="ui-grid">
                        <thead>
                            <tr>
                                <th scope="col">
                                    {{ __('master_data::field.name') }}
                                </th>
                                <th scope="col" style="width: 9rem"
                                    class="hidden sm:table-cell">
                                    {{ __('master_data::field.level') }}
                                </th>
                                <th scope="col" style="width: 11rem"
                                    class="hidden lg:table-cell">
                                    {{ __('master_data::field.assigned_to') }}
                                </th>
                                <th scope="col" style="width: 14rem"
                                    class="hidden lg:table-cell">
                                    {{ __('master_data::field.responsibility') }}
                                </th>
                                <th scope="col" style="width: 8rem" class="text-end" data-row-menu>{{ __('core.table.action_menu') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tree as $node)
                                @include('master_data::location.partials.row', ['location' => $node, 'depth' => 0])
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        </x-ui.filter-layout>
    @endif
</x-layouts.app>

{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — মান-পরিদর্শন: চেকলিস্ট আর পরিদর্শনের তালিকা ([[FranchiseOpsController::inspectionsIndex()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $tone = fn ($s) => bccomp((string) $s, '80', 2) >= 0 ? 'success' : (bccomp((string) $s, '60', 2) >= 0 ? 'pending' : 'danger');
    $listColumns = [
        ['key' => 'name', 'label' => __('beauty::franchise.insp.f.name'), 'width' => '16rem',
         'render' => fn ($c) => $c->active ? $c->name : new HtmlString(e($c->name).' '.view('beauty::shop-floor._badge', ['tone' => 'draft', 'text' => __('beauty::franchise.insp.off')])->render())],
        ['key' => 'items', 'label' => __('beauty::franchise.insp.items'), 'width' => '10rem', 'render' => fn ($c) => __('beauty::franchise.insp.questions', ['n' => count((array) $c->items)])],
    ];
    $columns = [
        ['key' => 'inspected_at', 'label' => __('beauty::franchise.insp.f.inspected_at'), 'width' => '8rem',
         'render' => fn ($i) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.franchise.inspection', ['inspection' => $i->id])).'">'.e($i->inspected_at?->format('d/m/Y')).'</a>')],
        ['key' => 'branch', 'label' => __('beauty::franchise.insp.f.branch'), 'width' => '13rem', 'render' => fn ($i) => $branches[(int) $i->branch_id] ?? '#'.$i->branch_id],
        ['key' => 'checklist', 'label' => __('beauty::franchise.insp.f.checklist'), 'width' => '13rem', 'render' => fn ($i) => $i->checklist?->name],
        ['key' => 'score', 'label' => __('beauty::franchise.insp.f.score'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($i) => (string) $i->score],
        ['key' => 'note', 'label' => __('beauty::franchise.insp.f.note'), 'width' => '16rem', 'render' => fn ($i) => $i->note ?: '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::franchise.insp.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::franchise.insp.title')" />

    {{-- চেকলিস্ট --}}
    <section data-boxed data-checklists class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="font-semibold">{{ __('beauty::franchise.insp.checklists') }}</h2>
        <div class="mt-2">
            <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::franchise.empty')" :rows="$checklists" :compact="\App\Core\Support\Ui::compact()" :columns="$listColumns"
                        :row-attributes="fn ($c) => ['data-checklist' => $c->id]"
                        :row-menu="fn ($c) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::inspectionChecklist($c)])" />
        </div>
        <x-ui.list-totals :rows="$checklists" />
        @can('beauty.inspection.manage')
            <details class="print-hide mt-2" @if ($errors->has('items') || $errors->has('name')) open @endif>
                <summary class="cursor-pointer">{{ __('beauty::franchise.insp.new_checklist') }}</summary>
                <form method="POST" action="{{ route('beauty.franchise.checklists.store') }}" data-checklist-form class="mt-2 grid max-w-xl gap-2">
                    @csrf
                    <x-ui.field name="name" :label="__('beauty::franchise.insp.f.name')" :value="old('name')" maxlength="120" required />
                    <label for="items" class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.insp.items') }}</span>
                        <textarea id="items" name="items" rows="6" maxlength="5000" required class="{{ $field }}">{{ old('items') }}</textarea>
                        <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.insp.items_hint') }}</span></label>
                    <div><x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.insp.new_checklist') }}</x-ui.button></div>
                </form>
            </details>
        @endcan
    </section>


    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-inspection-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::franchise.insp.title')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('beauty::franchise.insp.search')"
                :sort="['recent' => __('beauty::lists.sort.recent'), 'oldest' => __('beauty::lists.sort.oldest'), 'score_low' => __('beauty::lists.sort.score_low')]" :facets="$filters" view>
                <x-slot:actions>
                    @if ($rows->total() > 0)
                        <x-ui.badge :tone="$tone($average)" data-inspection-average>{{ __('beauty::franchise.insp.average', ['score' => $average]) }}</x-ui.badge>
                    @endif
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="$q ? __('core.empty.no_results') : __('beauty::franchise.insp.empty')"
                    :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::inspection($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>

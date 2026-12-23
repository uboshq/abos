{{-- ⭐ প্ল্যাটফর্ম › রেডিমেড ক্যাটালগ › দল, শ্রেণি, ব্র্যান্ড (মালিক, ১৬ ডিসেম্বর ২০২৬) — এক লাইনের বার: নাম · ট্যাব · খোঁজা · "+ নতুন";
     সারির ⋮ → সম্পাদনা, একই পাতার ছোট প্যানেলে --}}
@php
    $field = 'mt-1 h-(--spacing-field-compact) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm';
    $canEdit = auth()->user()->can('platform.catalog');
    $tabs = ['categories' => __('platform.cs.categories'), 'brands' => __('platform.cs.brands'), 'groups' => __('platform.cs.groups')];
    $newLabel = ['categories' => __('platform.cs.new_category'), 'brands' => __('platform.cs.new_brand'), 'groups' => __('platform.cs.new_group')][$tab];
    $groupSelect = fn ($selected) => collect($groups)->map(fn ($g) => '<option value="'.$g->id.'"'.((int) $selected === $g->id ? ' selected' : '').'>'.e($g->name()).'</option>')->implode('');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.cs.title') }}</x-slot:title>
    @include('platform._nav')
    @if (session('saved'))<div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>@endif
    @if ($errors->any())<div role="alert" class="mb-3 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif

    {{-- ── নতুন/সম্পাদনার প্যানেল ── --}}
    @if ($canEdit)
        @php
            $catForm = fn ($c) => '<form method="POST" action="'.e(route('platform.catalog.category.save', $c?->id)).'" class="flex flex-wrap items-end gap-3">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                .'<label class="w-48 text-xs">'.e(__('platform.cs.name_en')).'<input name="name_en" required maxlength="80" value="'.e($c?->name_en).'" class="'.$field.'"></label>'
                .'<label class="w-48 text-xs">'.e(__('platform.cs.name_bn')).'<input name="name_bn" maxlength="80" value="'.e($c?->name_bn).'" class="'.$field.'"></label>'
                .'<label class="w-44 text-xs">'.e(__('platform.cs.group')).'<select name="group_id" required class="'.$field.'">'.$groupSelect($c?->group_id).'</select></label>'
                .'<label class="w-48 text-xs">'.e(__('platform.cs.parent')).'<select name="parent_id" class="'.$field.'"><option value="">'.e(__('platform.cs.no_parent')).'</option>'
                .collect($parents)->reject(fn ($p) => $p->id === $c?->id)->map(fn ($p) => '<option value="'.$p->id.'"'.($c?->parent_id === $p->id ? ' selected' : '').'>'.e($p->name()).'</option>')->implode('').'</select></label>'
                .'<label class="w-20 text-xs">'.e(__('platform.cs.sort')).'<input name="sort" type="number" min="0" max="999" value="'.e($c?->sort ?? 0).'" class="'.$field.' text-right"></label>'
                .'<button type="submit" class="h-(--spacing-field-compact) rounded-(--radius-field) bg-(--color-brand-600) px-4 text-sm font-semibold text-white">'.e(__('platform.save')).'</button></form>';
            $brandForm = fn ($b) => '<form method="POST" action="'.e(route('platform.catalog.brand.save', $b?->id)).'" class="flex flex-wrap items-end gap-3">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                .'<label class="w-56 text-xs">'.e(__('platform.cs.brand_name')).'<input name="name" required maxlength="80" value="'.e($b?->name).'" class="'.$field.'"></label>'
                .'<label class="w-20 text-xs">'.e(__('platform.cs.sort')).'<input name="sort" type="number" min="0" max="999" value="'.e($b?->sort ?? 0).'" class="'.$field.' text-right"></label>'
                .'<button type="submit" class="h-(--spacing-field-compact) rounded-(--radius-field) bg-(--color-brand-600) px-4 text-sm font-semibold text-white">'.e(__('platform.save')).'</button></form>';
            $groupForm = fn ($g) => '<form method="POST" action="'.e(route('platform.catalog.group.save', $g?->id)).'" class="flex flex-wrap items-end gap-3">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                .'<label class="w-32 text-xs">'.e(__('platform.cs.key')).'<input name="key" required maxlength="32" pattern="[A-Za-z0-9_\-]+" value="'.e($g?->key).'" class="'.$field.' font-mono"></label>'
                .'<label class="w-48 text-xs">'.e(__('platform.cs.name_en')).'<input name="name_en" required maxlength="80" value="'.e($g?->name_en).'" class="'.$field.'"></label>'
                .'<label class="w-48 text-xs">'.e(__('platform.cs.name_bn')).'<input name="name_bn" maxlength="80" value="'.e($g?->name_bn).'" class="'.$field.'"></label>'
                .'<label class="w-20 text-xs">'.e(__('platform.cs.sort')).'<input name="sort" type="number" min="0" max="999" value="'.e($g?->sort ?? 0).'" class="'.$field.' text-right"></label>'
                .'<button type="submit" class="h-(--spacing-field-compact) rounded-(--radius-field) bg-(--color-brand-600) px-4 text-sm font-semibold text-white">'.e(__('platform.save')).'</button></form>';
            $rows = ['categories' => $categories, 'brands' => $brands, 'groups' => $groups][$tab];
            $formOf = ['categories' => $catForm, 'brands' => $brandForm, 'groups' => $groupForm][$tab];
        @endphp
        @component('platform._new-panel', ['id' => 'new-item', 'title' => $newLabel, 'open' => $errors->any()]) {!! $formOf(null) !!} @endcomponent
        @foreach ($rows as $r)
            @component('platform._new-panel', ['id' => 'edit-'.$tab.'-'.$r->id, 'title' => __('platform.plan_edit', ['name' => $tab === 'brands' ? $r->name : $r->name()])]) {!! $formOf($r) !!} @endcomponent
        @endforeach
    @endif

    @php
        $columns = match ($tab) {
            'brands' => [
                ['key' => 'name', 'label' => __('platform.cs.brand_name'), 'render' => fn ($b) => $b->name],
                ['key' => 'models', 'label' => __('platform.catalog_models'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($b) => $b->models_count],
                ['key' => 'sort', 'label' => __('platform.cs.sort'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($b) => $b->sort],
            ],
            'groups' => [
                ['key' => 'key', 'label' => __('platform.cs.key'), 'width' => '9rem', 'render' => fn ($g) => new \Illuminate\Support\HtmlString('<span class="font-mono text-xs">'.e($g->key).'</span>')],
                ['key' => 'name', 'label' => __('platform.cs.group'), 'render' => fn ($g) => $g->name()],
                ['key' => 'cats', 'label' => __('platform.cs.categories'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($g) => $g->categories_count],
            ],
            default => [
                ['key' => 'name', 'label' => __('platform.cs.category'), 'render' => fn ($c) => new \Illuminate\Support\HtmlString(($c->parent ? '<span class="text-(--color-ink-muted)">'.e($c->parent->name()).' › </span>' : '').'<span class="font-medium">'.e($c->name()).'</span><span class="block text-xs text-(--color-ink-muted)">'.e($c->name_en).'</span>')],
                ['key' => 'group', 'label' => __('platform.cs.group'), 'width' => '12rem', 'render' => fn ($c) => $c->group?->name() ?? '—'],
                ['key' => 'models', 'label' => __('platform.catalog_models'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($c) => $c->models_count],
                ['key' => 'sort', 'label' => __('platform.cs.sort'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($c) => $c->sort],
            ],
        };
    @endphp
    <section data-platform-catalog-setup class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" data-boxed>
        <form method="GET" class="flex flex-wrap items-center gap-3 border-b border-(--color-border) px-3 py-2">
            <h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.cs.title') }}</h1>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <nav class="flex gap-1" aria-label="{{ __('platform.cs.title') }}">
                @foreach ($tabs as $k => $label)
                    <a href="{{ route('platform.catalog.setup', ['tab' => $k]) }}" @class(['rounded-full px-3 py-1 text-sm', 'bg-(--color-brand-600) text-white font-semibold' => $tab === $k, 'border border-(--color-border) hover:bg-(--color-surface-sunken)' => $tab !== $k]) @if ($tab === $k) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            @if ($tab === 'categories')
                <select name="group" aria-label="{{ __('platform.cs.group') }}" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                    <option value="">{{ __('platform.cs.all_groups') }}</option>
                    @foreach ($groups as $g)<option value="{{ $g->id }}" @selected(\App\Core\Support\PhoneInput::posted(request(), 'group') === (string) $g->id)>{{ $g->name() }}</option>@endforeach
                </select>
            @endif
            @if ($tab !== 'groups')
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('core.action.search') }}" aria-label="{{ __('core.action.search') }}" class="h-(--spacing-field) w-56 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 text-sm">
            @endif
            <x-ui.button type="submit" tone="secondary" icon="refresh">{{ __('platform.cs.apply') }}</x-ui.button>
            <span class="ms-auto"></span>
            <a href="{{ route('platform.catalog.index') }}" class="text-sm text-(--color-link) hover:underline">← {{ __('platform.catalog') }}</a>
            @if ($canEdit)<x-ui.button tone="primary" icon="plus" href="#new-item">{{ $newLabel }}</x-ui.button>@endif
        </form>
        <x-ui.table :rows="$rows ?? ['categories' => $categories, 'brands' => $brands, 'groups' => $groups][$tab]" :columns="$columns" :empty="__('platform.dash.none')"
                    :row-menu="$canEdit ? fn ($r) => view('platform._row-post', ['items' => [[__('platform.row.edit'), '#edit-'.$tab.'-'.$r->id, 'edit']]]) : null" />
    </section>
</x-layouts.app>

{{--
    ⭐ বিউটি — সম্মতি ফর্ম (নমুনা B0 ট্যাব 8; [[ConsentController]], নিয়ম [[ConsentEngine]]-এ)।
    ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে দুই <ul>; এখন সম্মতির তালিকা ছাঁকনিসহ ([[ConsentListFilters]]) আর ফর্মের তালিকা, দুটোতেই সারির ⋮।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\ConsentListFilters;
    use Illuminate\Support\HtmlString;

    $badge = fn ($c) => new HtmlString(view('beauty::shop-floor._badge', ['tone' => $c->isSigned() ? 'success' : 'pending',
        'text' => $c->isSigned() ? __('beauty::foh.consent.signed') : __('beauty::foh.consent.waiting')])->render());
    $columns = [
        ['key' => 'signer', 'label' => __('beauty::foh.consent.signer'), 'width' => '12rem', 'render' => fn ($c) => $c->signer_name ?: '—'],
        ['key' => 'phone', 'label' => __('beauty::foh.consent.phone'), 'width' => '9rem', 'render' => fn ($c) => (string) $c->phone],
        ['key' => 'form', 'label' => __('beauty::foh.consent.forms'), 'width' => '12rem', 'render' => fn ($c) => (string) $c->form?->name],
        ['key' => 'sent', 'label' => __('beauty::list.filter.sent'), 'width' => '8rem', 'render' => fn ($c) => $c->created_at?->format('d/m/Y')],
        ['key' => 'state', 'label' => __('beauty::list.filter.state'), 'width' => '7rem', 'render' => $badge],
    ];
    $rowMenu = fn ($c) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        ($c->signer_name ?: '—').' · '.$c->form?->name, $c->isSigned() ? __('beauty::foh.consent.signed') : __('beauty::foh.consent.waiting'),
        $canSee && $c->isSigned() ? route('beauty.consent.show', $c->id) : null, null, [
            ['label' => __('beauty::foh.consent.see'), 'icon' => 'eye', 'url' => route('beauty.consent.show', $c->id),
             'off' => ! $canSee ? __('core.row_menu.why_no_key') : ($c->isSigned() ? null : __('beauty::foh.consent.waiting'))],
        ])]);
    $formColumns = [
        ['key' => 'name', 'label' => __('beauty::foh.consent.name'), 'width' => '14rem', 'render' => fn ($f) => $f->name],
        ['key' => 'version', 'label' => __('beauty::list.f.version'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($f) => (string) $f->version],
        ['key' => 'questions', 'label' => __('beauty::foh.consent.questions'), 'width' => '7rem', 'numeric' => true, 'render' => fn ($f) => (string) count((array) $f->questions)],
        ['key' => 'active', 'label' => __('beauty::list.filter.state'), 'width' => '6rem', 'render' => fn ($f) => BeautyRowMenus::state((bool) $f->is_active)],
    ];
    $formMenu = fn ($f) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        (string) $f->name, BeautyRowMenus::state((bool) $f->is_active), null, (string) $f->name, [
            BeautyRowMenus::edit(route('beauty.consent.index', ['edit' => $f->id]).'#consent-form', $canManage),
            ['label' => __('beauty::foh.consent.send'), 'icon' => 'send', 'url' => '#consent-send', 'off' => $f->is_active ? null : __('beauty::list.state.off')],
            BeautyRowMenus::deleteKept(),
        ])]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.consent.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.consent.title')" :subtitle="__('beauty::foh.consent.hint')" />

    @if (session('consent_link'))
        <p class="mb-4 text-sm" data-consent-link><x-ui.button tone="secondary" :href="session('consent_link')">{{ __('beauty::foh.consent.open_here') }}</x-ui.button></p>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <section id="consent-send" data-boxed data-consent-send class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.consent.send') }}</h2>
            <form method="POST" action="{{ route('beauty.consent.send') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <x-ui.select name="form_id" :label="__('beauty::foh.consent.forms')" required placeholder="-"
                    :options="$forms->where('is_active', true)->mapWithKeys(fn ($f) => [$f->id => $f->name])->all()" />
                <x-ui.field name="signer_name" :label="__('beauty::foh.consent.signer')" />
                <x-ui.field name="phone" :label="__('beauty::foh.consent.phone')" inputmode="tel" />
                <x-ui.field name="queue_ticket_id" :label="__('beauty::foh.consent.ticket')" inputmode="numeric" :value="request('ticket')" />
                <div class="flex items-end"><x-ui.button type="submit">{{ __('beauty::foh.consent.send') }}</x-ui.button></div>
            </form>
        </section>

        @if ($canManage)
            <section id="consent-form" data-boxed data-consent-form class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 text-sm font-semibold">{{ $editing ? $editing->name : __('beauty::foh.consent.new_form') }}</h2>
                <form method="POST" action="{{ route('beauty.consent.form.save') }}" class="space-y-3">
                    @csrf
                    @if ($editing) <input type="hidden" name="form_id" value="{{ $editing->id }}"> @endif
                    <x-ui.field name="name" :label="__('beauty::foh.consent.name')" :value="old('name', $editing?->name)" required />
                    <label for="consent-questions" class="block text-sm font-medium">{{ __('beauty::foh.consent.questions') }}</label>
                    <textarea id="consent-questions" name="questions" rows="5" required maxlength="4000" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('questions', $editing ? collect($editing->questions)->map(fn ($q) => $q['text'].($q['required'] ? ' *' : ''))->implode(PHP_EOL) : '') }}</textarea>
                    <p class="text-2xs text-(--color-ink-muted)">{{ __('beauty::foh.consent.questions_hint') }}</p>
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="photo_question" value="0"><input type="checkbox" name="photo_question" value="1" @checked(old('photo_question', $editing?->photo_question ?? true))> {{ __('beauty::foh.consent.photo_question') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))> {{ __('beauty::foh.consent.active') }}</label>
                    <x-ui.button type="submit">{{ __('beauty::foh.consent.save') }}</x-ui.button>
                    @error('questions') <p role="alert" class="text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                </form>
            </section>
        @endif
    </div>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::foh.consent.recent')">
    <div data-boxed data-consent-recent class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::foh.consent.recent')" :count="(string) $consents->total()" :columns="$columns"
                :search-placeholder="__('beauty::guest.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(ConsentListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="send" href="#consent-send">{{ __('beauty::foh.consent.send') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::list.consent_none')" :rows="$consents" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$consents" :columns="$columns" />
        <x-ui.pager :rows="$consents" />
    </div>
    </x-ui.filter-layout>

    <div data-boxed data-consent-forms class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::foh.consent.forms')" :count="(string) $forms->count()" :columns="$formColumns" :search="false" :filter="false">
            @if ($canManage)
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('beauty.consent.index').'#consent-form'">{{ __('beauty::foh.consent.new_form') }}</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.toolbar>
        <x-ui.table :empty="__('beauty::master.nothing_yet')" :rows="$forms" :compact="\App\Core\Support\Ui::compact()" :columns="$formColumns" :row-menu="$formMenu" />
        <x-ui.list-totals :rows="$forms->count()" :columns="$formColumns" />
    </div>
</x-layouts.app>

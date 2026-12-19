{{-- একটা ধরনের রেকর্ড — সারি (x-ui.table, তাই CSV), নতুন সারি, ঘর যোগ/অবসর ([[CustomObjectController::show()]]) --}}
@php
    $columns = [
        ['key' => 'title', 'label' => __('crm::object.record_title'),
         'render' => fn ($r) => $canWrite
             ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="' . e(route('crm.object.edit', [$kind->id, $r->id])) . '">' . e($r->title) . '</a>')
             : $r->title],
    ];
    if ($kind->links_to === 'customer') {
        $columns[] = ['key' => 'customer', 'label' => __('crm::object.links.customer'), 'render' => fn ($r) => $customers[$r->customer_id] ?? '-'];
    }
    if ($kind->links_to === 'lead') {
        $columns[] = ['key' => 'lead', 'label' => __('crm::object.links.lead'), 'render' => fn ($r) => $leads[$r->lead_id] ?? '-'];
    }
    foreach ($fields as $f) {
        $columns[] = ['key' => 'f_' . $f->key, 'label' => $f->label(),
            'render' => fn ($r) => match ($f->type) {
                'boolean' => (($values[$r->id][$f->id] ?? '0') === '1') ? __('crm::object.yes') : __('crm::object.no'),
                default => (string) ($values[$r->id][$f->id] ?? '-'),
            }];
    }
    $columns[] = ['key' => 'owner', 'label' => __('crm::object.owner'), 'width' => '10rem', 'render' => fn ($r) => $owners[$r->owner_user_id] ?? '-'];
    $columns[] = ['key' => 'updated', 'label' => __('crm::object.updated'), 'width' => '9rem', 'render' => fn ($r) => $r->updated_at?->format('d M Y')];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $kind->name() }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.object.index'), 'icon' => 'list'],
        ]" :title="$kind->name()" :subtitle="__('crm::object.links.' . $kind->links_to)" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed data-custom-records class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if (\App\Core\Services\ListExport::mayExport(auth()->user()))
            <div class="mb-2 flex justify-end">
                <x-ui.button tone="secondary" :href="request()->fullUrlWithQuery(['export' => 'csv'])">{{ __('crm::object.export') }}</x-ui.button>
            </div>
        @endif
        @if ($cut)
            <p role="status" data-records-cut class="mb-2 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-xs text-(--color-badge-pending-ink)">{{ __('crm::object.cut', ['n' => $cut]) }}</p>
        @endif
        <x-ui.table :rows="$rows" :columns="$columns" :view-url="fn ($r) => $canWrite ? route('crm.object.edit', [$kind->id, $r->id]) : null" :empty="__('crm::object.no_records')" />
    </section>

    @if ($canWrite && $kind->is_active)
        <form method="POST" action="{{ route('crm.object.store', $kind->id) }}" data-boxed data-new-record
              class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::object.new_record') }}</h2>
            <x-ui.field name="title" :label="__('crm::object.record_title')" :value="old('title')" required />
            @if ($branches !== [])
                <x-ui.select name="branch_id" :label="__('crm::object.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            @if ($kind->links_to === 'customer')
                <x-ui.select name="customer_id" :label="__('crm::object.links.customer')" :options="$customers" :placeholder="__('crm::object.none_picked')" :selected="old('customer_id')" />
            @elseif ($kind->links_to === 'lead')
                <x-ui.select name="lead_id" :label="__('crm::object.links.lead')" :options="$leads" :placeholder="__('crm::object.none_picked')" :selected="old('lead_id')" />
            @endif
            @include('crm::object.fields', ['fields' => $fields, 'current' => []])
            <div class="sm:col-span-2 xl:col-span-3">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif

    @if ($canDesign)
        <section data-boxed data-object-fields class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold">{{ __('crm::object.fields') }}</h2>
                @if ($kind->is_active)
                    <form method="POST" action="{{ route('crm.object.retire', $kind->id) }}">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::object.retire_kind') }}</x-ui.button>
                    </form>
                @else
                    <x-ui.badge tone="draft">{{ __('crm::object.kind_retired') }}</x-ui.badge>
                @endif
            </div>
            <ul class="mb-3 space-y-1 text-sm">
                @forelse ($fields as $f)
                    <li class="flex flex-wrap items-center gap-2">
                        <span>{{ $f->label() }}</span>
                        <x-ui.badge tone="info">{{ $f->key }} · {{ __('crm::object.types.' . $f->type) }}{{ $f->is_required ? ' · ' . __('crm::object.required') : '' }}</x-ui.badge>
                        <form method="POST" action="{{ route('crm.object.field.retire', [$kind->id, $f->id]) }}" class="inline">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __('crm::object.retire') }}</x-ui.button>
                        </form>
                    </li>
                @empty
                    <li class="text-(--color-ink-muted)">{{ __('crm::object.no_fields') }}</li>
                @endforelse
                @foreach ($retired as $f)
                    <li class="text-(--color-ink-muted)">{{ $f->label() }} · {{ __('crm::object.retired') }}</li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('crm.object.field.add', $kind->id) }}" class="grid gap-3 sm:grid-cols-3">
                @csrf
                <x-ui.field name="label_en" :label="__('crm::object.field_name')" :value="old('label_en')" required />
                <x-ui.field name="label_bn" :label="__('crm::object.field_name_bn')" :value="old('label_bn')" />
                <x-ui.field name="key" :label="__('crm::object.key')" :hint="__('crm::object.key_hint')" :value="old('key')" required />
                <x-ui.select name="type" :label="__('crm::object.type')" :options="$types" :selected="old('type', 'text')" />
                <x-ui.field name="options" :label="__('crm::object.options')" :hint="__('crm::object.options_hint')" :value="old('options')" />
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_required" value="0">
                    <input type="checkbox" name="is_required" value="1" @checked(old('is_required'))>
                    {{ __('crm::object.required') }}
                </label>
                <div class="sm:col-span-3">
                    <x-ui.button type="submit" tone="primary">{{ __('crm::object.add_field') }}</x-ui.button>
                </div>
            </form>
        </section>
    @endif
</x-layouts.app>

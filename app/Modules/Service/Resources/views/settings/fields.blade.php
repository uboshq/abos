{{-- ⭐ সার্ভিসের ফাঁক ৬৭ — যন্ত্রের ধরন ধরে জমার ফর্মের নিজস্ব ঘর ([[JobFieldController]]); ঘর থাকে ABOS-এর এক ঘরের ইঞ্জিনে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.cf_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.cf_title')" :subtitle="__('service::field.cf_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <form method="POST" action="{{ route('service.fields.store') }}" data-boxed data-job-field-add
          class="mb-4 max-w-screen-lg space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @csrf
        <h2 class="font-semibold">{{ __('service::field.cf_add') }}</h2>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.select name="device_type" :label="__('service::field.device_type')" required
                         :options="collect(\App\Modules\Service\Models\JobCard::DEVICE_TYPES)->mapWithKeys(fn ($t) => [$t => __('service::field.device_type_is.'.$t)])->all()"
                         :selected="old('device_type', 'phone')" />
            <x-ui.field name="key" :label="__('service::field.cf_key')" :value="old('key')" maxlength="64" required />
            <x-ui.field name="label_en" :label="__('service::field.cf_label_en')" :value="old('label_en')" maxlength="120" required />
            <x-ui.field name="label_bn" :label="__('service::field.cf_label_bn')" :value="old('label_bn')" maxlength="120" />
            <x-ui.select name="type" :label="__('service::field.cf_kind')" :options="$types" :selected="old('type', 'text')" required />
            <x-ui.field name="options" :label="__('service::field.cf_options')" :value="old('options')" maxlength="1000" />
            <label class="flex items-end gap-2 text-sm"><input type="checkbox" name="is_required" value="1" class="size-4" @checked(old('is_required'))> {{ __('service::field.cf_required') }}</label>
        </div>
        <x-ui.button type="submit" tone="primary">{{ __('service::field.cf_add') }}</x-ui.button>
    </form>

    <div class="grid max-w-screen-lg gap-3">
        @foreach ($groups as $type => $fields)
            <section data-boxed data-job-fields="{{ $type }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('service::field.device_type_is.'.$type) }}</h2>
                @forelse ($fields as $f)
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-(--color-border) pt-2 text-sm">
                        <p class="min-w-0 flex-1">
                            <span class="font-medium">{{ $f->label() }}</span>
                            <span class="text-(--color-ink-muted)">· {{ $f->key }} · {{ $types[$f->type] ?? $f->type }}@if ($f->type === 'select') ({{ implode(', ', $f->optionList()) }})@endif @if ($f->is_required) · {{ __('service::field.cf_required') }}@endif</span>
                            @unless ($f->is_active)<x-ui.badge tone="neutral">{{ __('service::field.cf_retired') }}</x-ui.badge>@endunless
                        </p>
                        <form method="POST" action="{{ route('service.fields.toggle', ['type' => $type, 'field' => $f->id]) }}">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ $f->is_active ? __('service::field.cf_retire') : __('service::field.cf_back') }}</x-ui.button>
                        </form>
                    </div>
                @empty
                    <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('service::field.cf_none') }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
</x-layouts.app>

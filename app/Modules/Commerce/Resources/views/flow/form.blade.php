{{-- ⭐ D6 Flow (29 Dec 2026) — নিয়ম বানানো/বদলানো: ঘটনা → শর্ত (সব মিলতে হবে) → কাজ ([[FlowController::save()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $flow?->name ?? __('commerce::flow.add') }}</x-slot:title>

    @php($fieldOptions = collect(\App\Modules\Commerce\Models\Flow::FIELDS)->keys()->mapWithKeys(fn ($k) => [$k => __('commerce::flow.field.'.$k)])->all())
    @php($opOptions = collect(['gte', 'lte', 'in', 'eq'])->mapWithKeys(fn ($k) => [$k => __('commerce::flow.op.'.$k)])->all())
    @php($actionOptions = collect(\App\Modules\Commerce\Models\Flow::ACTIONS)->mapWithKeys(fn ($k) => [$k => __('commerce::flow.action.'.$k)])->all())
    @php($conditions = old('conditions', $flow?->conditions ?? []))
    @php($actions = old('actions', $flow?->actions ?? []))

    <form method="POST" action="{{ route('commerce.flow.save', $flow) }}" class="max-w-screen-lg space-y-4">
        @csrf
        <x-ui.errors />

        <section data-boxed class="grid grid-cols-1 gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 md:grid-cols-3">
            <x-ui.field name="name" :label="__('commerce::flow.name')" :value="old('name', $flow?->name)" required />
            <x-ui.select name="trigger" :label="__('commerce::flow.when')" :selected="old('trigger', $flow?->trigger)" required
                         :options="collect(\App\Modules\Commerce\Models\Flow::TRIGGERS)->mapWithKeys(fn ($t) => [$t => __('commerce::flow.trigger.'.str_replace('.', '_', $t))])->all()" />
            <x-ui.select name="storefront_id" :label="__('commerce::flow.shop')" :placeholder="__('commerce::flow.all_shops')" :options="$shops" :selected="old('storefront_id', $flow?->storefront_id)" />
        </section>

        <section data-boxed aria-labelledby="if-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="if-h" class="text-base font-semibold">{{ __('commerce::flow.if') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::flow.if_note') }}</p>
            @for ($i = 0; $i < \App\Modules\Commerce\Models\Flow::MAX_CONDITIONS; $i++)
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <x-ui.select :name="'conditions['.$i.'][field]'" :id="'c-field-'.$i" :error-key="'conditions.'.$i.'.field'" :label="__('commerce::flow.field_label')" placeholder="—"
                                 :options="$fieldOptions" :selected="$conditions[$i]['field'] ?? null" />
                    <x-ui.select :name="'conditions['.$i.'][op]'" :id="'c-op-'.$i" :label="__('commerce::flow.op_label')" placeholder="—"
                                 :options="$opOptions" :selected="$conditions[$i]['op'] ?? null" />
                    <x-ui.field :name="'conditions['.$i.'][value]'" :id="'c-value-'.$i" :error-key="'conditions.'.$i.'.value'" :label="__('commerce::flow.value')" :value="$conditions[$i]['value'] ?? null" />
                </div>
            @endfor
        </section>

        <section data-boxed aria-labelledby="then-h" class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="then-h" class="text-base font-semibold">{{ __('commerce::flow.then') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::flow.then_note') }}</p>
            @for ($i = 0; $i < \App\Modules\Commerce\Models\Flow::MAX_ACTIONS; $i++)
                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    <x-ui.select :name="'actions['.$i.'][type]'" :id="'a-type-'.$i" :label="__('commerce::flow.action_label')" placeholder="—"
                                 :options="$actionOptions" :selected="$actions[$i]['type'] ?? null" />
                    <x-ui.field :name="'actions['.$i.'][to]'" :id="'a-to-'.$i" :error-key="'actions.'.$i.'.to'" :label="__('commerce::flow.to')" :value="$actions[$i]['to'] ?? null" />
                    <x-ui.field :name="'actions['.$i.'][text]'" :id="'a-text-'.$i" :error-key="'actions.'.$i.'.text'" :label="__('commerce::flow.text')" :value="$actions[$i]['text'] ?? null" />
                </div>
            @endfor
        </section>

        <div class="flex flex-wrap items-center gap-4">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $flow?->is_active ?? true))> {{ __('commerce::flow.active') }}</label>
            <x-ui.button type="submit" tone="primary">{{ __('commerce::flow.save') }}</x-ui.button>
            <a href="{{ route('commerce.flow.index') }}" class="text-sm underline">{{ __('commerce::flow.back') }}</a>
        </div>
    </form>
</x-layouts.app>

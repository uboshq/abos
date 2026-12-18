{{-- ⭐ CRM তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিয়ম ([[RecordRuleController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::rules.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::rules.title')" :subtitle="__('crm::rules.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::rules.new') }}</h2>
        <form method="POST" action="{{ route('crm.rules.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-ui.select name="object" id="rule-object" :label="__('crm::rules.object')" :options="collect(\App\Modules\Crm\Services\RecordRuleBook::FIELDS)->keys()->mapWithKeys(fn ($o) => [$o => __('crm::rules.objects.' . $o)])->all()" :selected="old('object', 'lead')" />
            <x-ui.select name="field" id="rule-field" :label="__('crm::rules.field')" :options="collect(\App\Modules\Crm\Services\RecordRuleBook::FIELDS)->flatMap(fn ($f, $o) => collect($f)->keys()->mapWithKeys(fn ($k) => [$k => __('crm::rules.fields.' . $k)]))->all()" :selected="old('field')" />
            <x-ui.select name="rule" id="rule-rule" :label="__('crm::rules.rule')" :options="collect(\App\Modules\Crm\Services\RecordRuleBook::RULES)->keys()->mapWithKeys(fn ($r) => [$r => __('crm::rules.rules.' . $r)])->all()" :selected="old('rule', 'required')" />
            <x-ui.field name="value" id="rule-value" :label="__('crm::rules.value')" :value="old('value')" :hint="__('crm::rules.value_hint')" />
            <x-ui.select name="when_field" id="rule-when-field" :label="__('crm::rules.when_field')" :options="['' => __('crm::rules.always')] + collect(\App\Modules\Crm\Services\RecordRuleBook::FIELDS)->flatMap(fn ($f, $o) => collect($f)->keys()->mapWithKeys(fn ($k) => [$k => __('crm::rules.fields.' . $k)]))->all()" :selected="old('when_field')" />
            <x-ui.field name="when_value" id="rule-when-value" :label="__('crm::rules.when_value')" :value="old('when_value')" />
            <x-ui.field name="message" id="rule-message" :label="__('crm::rules.message')" :value="old('message')" required />
            <x-ui.select name="branch_id" id="rule-branch" :label="__('crm::rules.branch')" :options="['' => __('crm::rules.every_branch')] + $branches" :selected="old('branch_id')" />
            <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('crm::rules.add') }}</x-ui.button></div>
        </form>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p data-rules-totals class="mb-2 text-sm">{{ __('crm::rules.totals', $totals) }}</p>
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::rules.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::rules.object') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::rules.rule') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::rules.message') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::rules.branch') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::rules.state') }}</th>
                        <th scope="col" class="text-left"><span class="sr-only">{{ __('crm::rules.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr data-rule="{{ $r->public_id }}">
                            <td>{{ __('crm::rules.objects.' . $r->object) }} · {{ __('crm::rules.fields.' . $r->field) }}</td>
                            <td>
                                {{ __('crm::rules.rules.' . $r->rule) }}{{ $r->value !== null ? ' ' . $r->value : '' }}
                                @if ($r->when_field)
                                    <span class="text-xs text-(--color-ink-muted)">{{ __('crm::rules.when', ['field' => __('crm::rules.fields.' . $r->when_field), 'value' => $r->when_value]) }}</span>
                                @endif
                            </td>
                            <td>{{ $r->message }}</td>
                            <td>{{ $r->branch?->name() ?? __('crm::rules.every_branch') }}</td>
                            <td><x-ui.badge :tone="$r->is_active ? 'success' : 'draft'">{{ $r->is_active ? __('crm::rules.on') : __('crm::rules.off') }}</x-ui.badge></td>
                            <td class="flex gap-2">
                                <form method="POST" action="{{ route('crm.rules.toggle', $r->id) }}">@csrf<x-ui.button type="submit">{{ $r->is_active ? __('crm::rules.turn_off') : __('crm::rules.turn_on') }}</x-ui.button></form>
                                <form method="POST" action="{{ route('crm.rules.destroy', $r->id) }}">@csrf<x-ui.button type="submit">{{ __('crm::rules.remove') }}</x-ui.button></form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>

{{-- নিয়ম বানানো/বদল — যখন → যদি → তাহলে; JavaScript ছাড়া ([[WorkflowController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $rule->exists ? $rule->name : __('crm::workflow.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$rule->exists ? $rule->name : __('crm::workflow.new')" :subtitle="__('crm::workflow.form_note')" />
    </x-slot:header>

    <x-ui.errors />

    @if ($rule->trigger === null)
        <form method="GET" action="{{ route('crm.workflow.create') }}" data-boxed
              class="flex flex-wrap items-end gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <x-ui.select name="trigger" id="pick-trigger" :label="__('crm::workflow.when')" :options="$triggers" required />
            <x-ui.button type="submit" tone="primary">{{ __('crm::workflow.next') }}</x-ui.button>
        </form>
    @else
        <form method="POST" action="{{ $rule->exists ? route('crm.workflow.update', $rule->id) : route('crm.workflow.store') }}" data-workflow-form
              class="grid gap-4">
            @csrf
            <input type="hidden" name="trigger" value="{{ $rule->trigger }}">

            <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
                <x-ui.field name="name" :label="__('crm::workflow.name')" :value="old('name', $rule->name)" required />
                <p class="text-sm">
                    <span class="mb-1 block font-medium">{{ __('crm::workflow.when') }}</span>
                    <x-ui.badge tone="info">{{ $triggers[$rule->trigger] }}</x-ui.badge>
                </p>
                <x-ui.field name="sort_order" type="number" min="0" max="999" :label="__('crm::workflow.order')" :hint="__('crm::workflow.order_hint')"
                            :value="old('sort_order', $rule->sort_order ?? 0)" />
                {{-- ⭐ চতুর্থ ফাঁক ২৭ — অপেক্ষার ধাপ --}}
                <x-ui.field name="wait_days" type="number" min="0" :max="\App\Modules\Crm\Services\Workflows::MOST_WAIT_DAYS" :label="__('crm::workflow.wait_days')"
                            :hint="__('crm::workflow.wait_hint')" :value="old('wait_days', $rule->wait_days ?? 0)" />
            </section>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-1 text-sm font-semibold">{{ __('crm::workflow.if') }}</h2>
                <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::workflow.if_hint') }}</p>
                @foreach ($conditions as $i => $c)
                    <div class="mb-2 grid gap-2 sm:grid-cols-3" data-condition-row>
                        <x-ui.select name="conditions[{{ $i }}][field]" id="cond-{{ $i }}-field" :label="__('crm::workflow.field')"
                                     :options="$fields" :placeholder="__('crm::workflow.none_picked')" :selected="old('conditions.' . $i . '.field', $c['field'] ?? null)" />
                        <x-ui.select name="conditions[{{ $i }}][op]" id="cond-{{ $i }}-op" :label="__('crm::workflow.op')"
                                     :options="$ops" :placeholder="__('crm::workflow.none_picked')" :selected="old('conditions.' . $i . '.op', $c['op'] ?? null)" />
                        <x-ui.field name="conditions[{{ $i }}][value]" id="cond-{{ $i }}-value" :label="__('crm::workflow.value')"
                                    :value="old('conditions.' . $i . '.value', is_array($c['value'] ?? null) ? implode(', ', $c['value']) : ($c['value'] ?? ''))" />
                    </div>
                @endforeach
            </section>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-1 text-sm font-semibold">{{ __('crm::workflow.then') }}</h2>
                <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::workflow.then_hint') }}</p>
                @foreach ($actions as $i => $a)
                    <fieldset class="mb-3 grid gap-2 rounded-(--radius-field) border border-(--color-border) p-3 sm:grid-cols-4" data-action-row>
                        <legend class="px-1 text-xs text-(--color-ink-muted)">{{ __('crm::workflow.step', ['n' => $i + 1]) }}</legend>
                        <x-ui.select name="actions[{{ $i }}][type]" id="act-{{ $i }}-type" :label="__('crm::workflow.do')"
                                     :options="$actionTypes" :placeholder="__('crm::workflow.none_picked')" :selected="old('actions.' . $i . '.type', $a['type'] ?? null)" />
                        <x-ui.select name="actions[{{ $i }}][user_id]" id="act-{{ $i }}-user" :label="__('crm::workflow.who')"
                                     :options="$users" :placeholder="__('crm::workflow.none_picked')" :selected="old('actions.' . $i . '.user_id', $a['user_id'] ?? null)" />
                        <x-ui.field name="actions[{{ $i }}][subject]" id="act-{{ $i }}-subject" :label="__('crm::workflow.todo_words')"
                                    :value="old('actions.' . $i . '.subject', $a['subject'] ?? '')" />
                        <x-ui.field name="actions[{{ $i }}][days]" id="act-{{ $i }}-days" type="number" min="0" max="60" :label="__('crm::workflow.days')"
                                    :value="old('actions.' . $i . '.days', $a['days'] ?? '')" />
                        <x-ui.select name="actions[{{ $i }}][mark_id]" id="act-{{ $i }}-mark" :label="__('crm::workflow.mark')"
                                     :options="$marks" :placeholder="__('crm::workflow.none_picked')" :selected="old('actions.' . $i . '.mark_id', $a['mark_id'] ?? null)" />
                        @if ($rule->trigger === 'ticket.created')
                            <x-ui.select name="actions[{{ $i }}][priority]" id="act-{{ $i }}-priority" :label="__('crm::workflow.priority')"
                                         :options="$priorities" :placeholder="__('crm::workflow.none_picked')" :selected="old('actions.' . $i . '.priority', $a['priority'] ?? null)" />
                        @endif
                        <x-ui.field name="actions[{{ $i }}][text]" id="act-{{ $i }}-text" :label="__('crm::workflow.sms_words')"
                                    :value="old('actions.' . $i . '.text', $a['text'] ?? '')" />
                        <p class="text-xs text-(--color-ink-muted)">{{ __('crm::workflow.purpose') }}: {{ __('crm::workflow.purposes.' . $smsPurpose) }}</p>
                    </fieldset>
                @endforeach
            </section>

            <div class="flex gap-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
                <x-ui.button :href="route('crm.workflow.index')" tone="secondary">{{ __('crm::workflow.back') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>

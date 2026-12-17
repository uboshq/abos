{{-- নতুন প্লেবুক — নাম, পরামর্শ, ধাপ, আর প্রশ্নের সারি (ফাঁকা সারি বাদ যায়) ([[Playbooks::create()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::playbook.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::playbook.new')" :subtitle="__('crm::playbook.new_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.playbook.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            <x-ui.field name="name" :label="__('crm::playbook.name')" required maxlength="120" :value="old('name')" />
            <x-ui.select name="stage_id" id="playbook-stage" :label="__('crm::playbook.stage')"
                         :options="$stages->all()" :placeholder="__('crm::playbook.every_stage')" :selected="old('stage_id')" />
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::playbook.guidance') }}</span>
                <textarea name="guidance" rows="3" maxlength="2000"
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('guidance') }}</textarea>
            </label>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('crm::playbook.questions') }}</h2>
            <p class="mb-3 text-2xs text-(--color-ink-muted)">{{ __('crm::playbook.questions_hint') }}</p>
            <div class="space-y-3">
                @for ($i = 0; $i < $rows; $i++)
                    <div class="grid gap-2 sm:grid-cols-4">
                        <x-ui.field :name="'questions[' . $i . '][question]'" :label="__('crm::playbook.question') . ' ' . ($i + 1)" maxlength="300"
                                    :value="old('questions.' . $i . '.question')" />
                        <x-ui.select :name="'questions[' . $i . '][kind]'" :id="'q_kind_' . $i" :label="__('crm::playbook.kind')"
                                     :options="['text' => __('crm::playbook.kind_text'), 'yes_no' => __('crm::playbook.kind_yes_no'), 'choice' => __('crm::playbook.kind_choice')]"
                                     :selected="old('questions.' . $i . '.kind', 'text')" />
                        <x-ui.field :name="'questions[' . $i . '][choices]'" :label="__('crm::playbook.choices')" maxlength="1000"
                                    :value="old('questions.' . $i . '.choices')" />
                        <label class="flex items-center gap-2 self-end text-sm">
                            <input type="hidden" name="questions[{{ $i }}][required]" value="0">
                            <input type="checkbox" name="questions[{{ $i }}][required]" value="1" @checked(old('questions.' . $i . '.required'))>
                            {{ __('crm::playbook.is_required') }}
                        </label>
                    </div>
                @endfor
            </div>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.playbook.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>

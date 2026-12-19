{{-- ⭐ বিউটি — সম্মতি ফর্ম (নমুনা B0 ট্যাব ৮; [[ConsentController]], নিয়ম [[ConsentEngine]]-এ) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.consent.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.consent.title')" :subtitle="__('beauty::foh.consent.hint')" />

    @if (session('consent_link'))
        <p class="mb-4 text-sm" data-consent-link><x-ui.button tone="secondary" :href="session('consent_link')">{{ __('beauty::foh.consent.open_here') }}</x-ui.button></p>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <section data-boxed data-consent-send class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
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
            <section data-boxed data-consent-form class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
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

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section data-boxed data-consent-forms class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.consent.forms') }} <x-ui.badge>{{ $forms->count() }}</x-ui.badge></h2>
            <ul class="divide-y divide-(--color-border) text-sm">
                @foreach ($forms as $f)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span>{{ $f->name }} <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::foh.consent.version', ['n' => $f->version]) }} · {{ count((array) $f->questions) }}</span></span>
                        @if ($canManage) <a class="text-xs text-(--color-link) hover:underline" href="{{ route('beauty.consent.index', ['form' => $f->id]) }}">{{ __('beauty::foh.consent.edit') }}</a> @endif
                    </li>
                @endforeach
            </ul>
        </section>
        <section data-boxed data-consent-recent class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.consent.recent') }} <x-ui.badge>{{ $consents->count() }}</x-ui.badge></h2>
            <ul class="divide-y divide-(--color-border) text-sm">
                @foreach ($consents as $c)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span>{{ $c->signer_name ?: '—' }} · {{ $c->form?->name }}</span>
                        <span class="flex items-center gap-2">
                            <x-ui.badge :tone="$c->isSigned() ? 'success' : 'pending'">{{ $c->isSigned() ? __('beauty::foh.consent.signed') : __('beauty::foh.consent.waiting') }}</x-ui.badge>
                            @if ($canSee && $c->isSigned()) <a class="text-xs text-(--color-link) hover:underline" href="{{ route('beauty.consent.show', $c->id) }}">{{ __('beauty::foh.consent.see') }}</a> @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts.app>

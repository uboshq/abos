{{--
    ⭐ CRM দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড থেকে লিড ([[CardScanController]], [[card-scan.js]])।
    ⛔ লেখা পড়ে ব্রাউজার, tesseract.js-এর সব ফাইল নিজের সার্ভারের `/vendor/tesseract/`; ঘরের প্রস্তাব [[CardReader]]-এর নিয়মে, কারণসহ।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::card.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::card.title')" :subtitle="__('crm::card.note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.card.store') }}" enctype="multipart/form-data"
          x-data="cardScan"
          data-ocr-base="{{ asset('vendor/tesseract') }}"
          data-ocr-languages="ben+eng"
          data-read-url="{{ route('crm.card.read') }}"
          data-csrf="{{ csrf_token() }}"
          data-word-reading="{{ __('crm::card.reading') }}"
          data-word-done="{{ __('crm::card.done') }}"
          data-word-failed="{{ __('crm::card.failed') }}"
          class="grid gap-4 xl:grid-cols-2 xl:items-start">
        @csrf

        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <label class="block text-sm">
                <span class="mb-1 block font-medium">{{ __('crm::card.photo') }}</span>
                {{-- ⓘ `capture` — ফোনে সরাসরি ক্যামেরা; ছবিটাই লিডের সঙ্গে থাকে --}}
                <x-ui.file-input id="card-photo" name="card" accept="image/jpeg,image/png,image/webp" capture="environment"
                                 :max-bytes="\App\Modules\Crm\Services\CardReader::MAX_BYTES" x-on:change="read" />
            </label>
            <p role="status" class="text-sm text-(--color-ink-muted)" x-text="status"></p>

            <div class="block text-sm">
                <label for="crm-card-create-text" class="mb-1 block font-medium">{{ __('crm::card.text') }}</label>
                <textarea id="crm-card-create-text" x-ref="text" rows="8" maxlength="4000" aria-label="{{ __('crm::card.text') }}"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm"></textarea>
            </div>
            <x-ui.button type="button" tone="secondary" x-on:click="suggest" x-bind:disabled="busy">{{ __('crm::card.again') }}</x-ui.button>
        </section>

        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($branches !== [])
                <x-ui.select name="branch_id" id="card-branch" :label="__('crm::card.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            @foreach (['name' => true, 'contact_person' => false, 'phone' => false, 'email' => false, 'address' => false] as $field => $must)
                <div>
                    <x-ui.field :name="$field" :id="'card-' . $field" :label="__('crm::card.' . $field)" :value="old($field)" :required="$must"
                                data-card-field="{{ $field }}" maxlength="{{ $field === 'address' ? 500 : 191 }}" />
                    <span class="text-2xs text-(--color-ink-muted)" data-card-why="{{ $field }}"></span>
                </div>
            @endforeach
            @if ($locations !== [])
                <x-ui.select name="location_id" id="card-location" :label="__('crm::card.location')" :options="['' => '—'] + $locations" :selected="old('location_id')" />
            @endif
            <div class="block text-sm">
                <label for="crm-card-create-notes" class="mb-1 block font-medium">{{ __('crm::card.notes') }}</label>
                <textarea id="crm-card-create-notes" name="notes" rows="3" maxlength="5000" data-card-field="notes"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('notes') }}</textarea>
                <span class="text-2xs text-(--color-ink-muted)" data-card-why="notes"></span>
            </div>

            <div x-show="hasTwins" class="rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm" data-card-twins>
                <p>{{ __('crm::card.twins_here') }}</p>
                <ul class="list-disc ps-5">
                    <template x-for="twin in twins">
                        <li><a class="text-(--color-link) underline" x-bind:href="twin.url" x-text="twin.label"></a></li>
                    </template>
                </ul>
            </div>
            @if ($errors->has('still_new') || old('still_new'))
                <label class="flex items-center gap-2 text-sm" data-card-still-new>
                    <input type="checkbox" name="still_new" value="1" class="size-4" @checked(old('still_new'))>
                    {{ __('crm::card.still_new') }}
                </label>
            @endif

            <x-ui.form-actions :cancel="route('sales.lead.index')" :save="__('crm::card.save')" />
        </section>
    </form>

    <script src="{{ asset('vendor/tesseract/tesseract.min.js') }}" @nonce defer></script>
</x-layouts.app>

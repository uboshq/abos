{{-- ⭐ বিউটি — গ্রাহকের ফোনে সম্মতি পূরণ ও সই, লগইন ছাড়া ([[ConsentFillController]]; নমুনা ট্যাব ৮) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $consent->form?->name }}</title>
    {{-- ⓘ app.css-এর পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল নয় ([[ASkippedPageFadeNeverReachesTheConsoleTest]], ba3) --}}
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)" data-beauty-consent-fill>
    <main class="mx-auto max-w-md p-6">
        <h1 data-page-title class="mb-1 text-xl font-semibold">{{ $consent->form?->name }}</h1>
        @if ($consent->isSigned())
            <p class="mt-4 text-lg" data-consent-done>{{ __('beauty::foh.consent.done') }}</p>
        @else
            <form method="POST" action="{{ route('beauty.consent.fill.store', ['company' => $company, 'token' => $token]) }}" x-data="signaturePad"
                  class="mt-4 space-y-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                @foreach ((array) $consent->questions as $q)
                    <fieldset class="text-sm">
                        <legend class="mb-1 font-medium">{{ $q['text'] }}{{ $q['required'] ? ' *' : '' }}</legend>
                        @foreach (['no', 'yes'] as $a)
                            <label class="mr-4 inline-flex items-center gap-1"><input type="radio" name="answers[{{ $q['key'] }}]" value="{{ $a }}" @checked(old('answers.'.$q['key']) === $a)> {{ __('beauty::foh.consent.'.$a) }}</label>
                        @endforeach
                        @error('answers.'.$q['key']) <p role="alert" class="text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                    </fieldset>
                @endforeach
                @if ($consent->form?->photo_question)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="photo_consent" value="1"> {{ __('beauty::foh.consent.photo_consent') }}</label>
                @endif
                <x-ui.field name="signer_name" :label="__('beauty::foh.consent.signer')" :value="old('signer_name', $consent->signer_name)" required />
                <div>
                    <p class="text-sm font-medium">✍ {{ __('beauty::foh.consent.sign_here') }}</p>
                    <canvas x-ref="pad" class="mt-1 h-(--spacing-sign-pad) w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
                        aria-label="{{ __('beauty::foh.consent.sign_here') }}"
                        x-on:pointerdown="down" x-on:pointermove="move" x-on:pointerup="up" x-on:pointerleave="up"></canvas>
                    <input type="hidden" name="signature" x-ref="out">
                    <button type="button" class="mt-1 text-xs font-medium text-(--color-link) hover:underline" x-on:click="clear()">{{ __('beauty::foh.consent.sign_clear') }}</button>
                    @error('signature') <p role="alert" class="text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                </div>
                <x-ui.button type="submit">{{ __('beauty::foh.consent.submit') }}</x-ui.button>
            </form>
        @endif
    </main>
</body>
</html>

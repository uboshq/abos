{{--
    ওয়েবসাইটের চ্যাটের ছোট পাতা — উইজেটের iframe-এ ([[ChatPublicController::frame()]])। লগইন নেই; বার্তা আসে-যায় API দিয়ে
    ([[LiveChat]]), লেখা বসে textContent দিয়ে (HTML নয়)। কাজ public/crm-chat-frame.js-এ।
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light"
      style="{{ \App\Core\Support\Accent::styleFor(\App\Core\Support\Accent::DEFAULT) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $widget->name }}</title>
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card)">
    <main data-abos-chat-frame
          data-list-url="{{ route('api.crm.chat.messages', $widget->token) }}"
          data-send-url="{{ route('api.crm.chat.send', $widget->token) }}"
          data-key="{{ $key }}"
          data-failed="{{ __('crm::chat.failed') }}"
          class="flex h-dvh flex-col">
        <header class="border-b border-(--color-border) p-3">
            <h1 data-page-title class="text-sm font-semibold">{{ $widget->name }}</h1>
            <p class="text-xs text-(--color-ink-muted)">{{ $widget->greeting ?: __('crm::chat.greeting_default') }}</p>
        </header>

        <ol data-chat-list class="flex-1 space-y-2 overflow-y-auto p-3 text-sm" aria-live="polite"></ol>

        {{-- ⓘ বার্তার দুই ছাঁচ — JS এগুলো নকল করে লেখা বসায় (Tailwind-এর ক্লাস এখানেই থাকে) --}}
        <template data-chat-me>
            <li class="ms-8 rounded-(--radius-field) bg-(--color-surface-app) p-2">
                <p data-text class="whitespace-pre-wrap"></p>
                <p data-at class="text-2xs text-(--color-ink-muted)"></p>
            </li>
        </template>
        <template data-chat-us>
            <li class="me-8 rounded-(--radius-field) border border-(--color-border) p-2">
                <p data-text class="whitespace-pre-wrap"></p>
                <p data-at class="text-2xs text-(--color-ink-muted)"></p>
            </li>
        </template>

        <form data-chat-form class="space-y-2 border-t border-(--color-border) p-3">
            <label class="block">
                <span class="sr-only">{{ __('crm::chat.your_name') }}</span>
                <input data-chat-name name="name" maxlength="120" autocomplete="name"
                       placeholder="{{ __('crm::chat.your_name') }}"
                       class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
            </label>
            <div class="block">
                <label for="crm-chat-frame-body" class="sr-only">{{ __('crm::chat.message') }}</label>
                <textarea id="crm-chat-frame-body" data-chat-body name="body" rows="2" maxlength="{{ \App\Modules\Crm\Services\LiveChat::MAX_BODY }}" required
                          placeholder="{{ __('crm::chat.message') }}"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm"></textarea>
            </div>
            <p data-chat-error role="alert" class="hidden text-xs text-(--color-danger)"></p>
            <x-ui.button type="submit" tone="primary">{{ __('crm::chat.send') }}</x-ui.button>
        </form>
    </main>
    <script src="{{ asset('crm-chat-frame.js') }}" nonce="{{ \App\Core\Support\Csp::nonce() }}" defer></script>
</body>
</html>

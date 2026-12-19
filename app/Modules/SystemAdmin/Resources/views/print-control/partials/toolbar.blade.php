{{--
    ছাপার নিয়ন্ত্রণের দ্বিতীয় লাইন — এক সারিতে (মালিক, ২০ ডিসেম্বর ২০২৬, demo-র ছবি: মাথা অনেক জায়গা নিচ্ছিল):
      "কার জন্য:" কোম্পানি ▾ · শাখা ▾  |  A4 · A5 · থার্মাল  |  ছাপার ভাষা ▾ [রাখুন] ⓘ
    ⓘ আগের সব ঘর আর কাজ একই — কেবল সাজানো: শাখার ট্যাবের সারি এখন তালিকা, ভাষার ব্যাখ্যা ⓘ-তে।
    ⓘ তালিকা বদলালেই যায় ([[go-select.js]] — `select[data-go]` নিজের ফর্ম জমা দেয়); স্ক্রিপ্ট না চললে পাশের "যান" বোতাম।
    ⓘ কোম্পানি বদল কোম্পানি বদলের একই দরজায় ([[WorkspaceController::switchCompany()]]), তারপর এই পাতাতেই ফেরে (`then`)।
--}}
@php
    $toolbarCompanies = app(\App\Core\Services\ShellFacts::class)->companies();
    $currentCompanyId = (int) \App\Core\Support\CompanyContext::id();
    $field = 'h-9 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm';
@endphp
<div data-print-toolbar class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2">
    {{-- ── কার জন্য: কোম্পানি · শাখা ─────────────────────────────────── --}}
    <div data-print-for data-branch-picker class="flex flex-wrap items-center gap-2">
        <span class="text-xs text-(--color-ink-muted)">{{ __('system_admin::settings.invoice_info_for') }}</span>
        <form method="POST" action="{{ route('company.switch') }}" class="flex items-center gap-1">
            @csrf
            <input type="hidden" name="then" value="print_control">
            <select name="company_id" data-go aria-label="{{ __('system_admin::settings.print_for_company') }}" class="{{ $field }} max-w-56"
                    @disabled($toolbarCompanies->count() < 2)>
                @foreach ($toolbarCompanies as $one)
                    <option value="{{ $one->id }}" @selected((int) $one->id === $currentCompanyId)>{{ $one->name() }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="{{ $field }}">{{ __('system_admin::settings.print_go') }}</button></noscript>
        </form>
        <form method="GET" action="{{ route('system_admin.print_control') }}" class="flex items-center gap-1">
            <input type="hidden" name="paper" value="{{ $paper }}">
            <input type="hidden" name="size" value="{{ $size }}">
            <select name="branch" data-go aria-label="{{ __('core.company.branch') }}" class="{{ $field }} max-w-56">
                <option value="" @selected($branch === null)>{{ __('system_admin::settings.invoice_info_company') }}</option>
                @foreach ($branches as $one)
                    <option value="{{ $one->id }}" @selected($branch === $one->id)>{{ $one->name() }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="{{ $field }}">{{ __('system_admin::settings.print_go') }}</button></noscript>
        </form>
    </div>

    {{-- ── মাপ — প্রতিটার নিজের ঠিকানা ─────────────────────────────── --}}
    <nav aria-label="{{ __('system_admin::settings.print_sizes') }}" data-print-sizes
         class="flex items-center gap-1 rounded-(--radius-field) bg-(--color-surface-sunken) p-1">
        @foreach ($sizes as $one)
            <a href="{{ route('system_admin.print_control', array_filter(['paper' => $paper, 'size' => $one, 'branch' => $branch])) }}"
               @class([
                   'flex min-h-9 items-center rounded-(--radius-field) px-3 text-sm whitespace-nowrap transition-colors',
                   'bg-(--color-surface-card) font-semibold shadow-sm' => $size === $one,
                   'text-(--color-ink-muted) hover:bg-(--color-surface-hover)' => $size !== $one,
               ])
               @if ($size === $one) aria-current="page" @endif>
                {{ __('system_admin::settings.print_size.'.$one) }}
            </a>
        @endforeach
    </nav>

    {{-- ── ছাপার ভাষা — কোম্পানির এক সেটিং ([[PaperLanguage]]); ব্যাখ্যা ⓘ-তে ──────────── --}}
    <form method="POST" action="{{ route('system_admin.print_control.update') }}" data-print-language class="flex items-center gap-2">
        @csrf
        @method('PUT')
        <input type="hidden" name="paper" value="{{ $paper }}">
        <input type="hidden" name="size" value="{{ $size }}">
        <label class="flex items-center gap-2 text-sm">
            <span class="font-semibold whitespace-nowrap">{{ __('system_admin::settings.print_language') }}</span>
            <select name="print_language" class="{{ $field }}">
                @foreach (['', \App\Core\Support\PaperLanguage::BN, \App\Core\Support\PaperLanguage::EN] as $one)
                    <option value="{{ $one }}" @selected($printLanguage === $one)>{{ __('system_admin::settings.print_language_options.'.($one === '' ? 'design' : $one)) }}</option>
                @endforeach
            </select>
        </label>
        <span role="img" class="inline-flex text-(--color-ink-muted)" title="{{ __('system_admin::settings.print_language_note') }}"
              aria-label="{{ __('system_admin::settings.print_language_note') }}" data-print-language-info><x-ui.icon name="info" :size="16" /></span>
        <x-ui.button type="submit" tone="secondary">{{ __('system_admin::settings.print_language_save') }}</x-ui.button>
    </form>
</div>

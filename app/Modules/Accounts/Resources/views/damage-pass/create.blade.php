{{--
    ⭐ নতুন ড্যামেজ পাসের তালিকা — মালিক, ২৫ ডিসেম্বর ২০২৬ ([[DamagePassController::create()]])।

    ⓘ মাথা: কোন মাসের ড্যামেজ · কোম্পানির পাস নম্বর ও তারিখ · বর্ণনা। নিচে সারি: পার্টি · টাকা · (ইচ্ছা হলে) পণ্য ও পরিমাণ · মন্তব্য।
    ⓘ খালি সারি বাদ পড়ে; লম্বা তালিকায় "আরও সারি" বা কোম্পানির Excel থেকে আনা। পোস্টে প্রতিটা সারির নিজের ক্রেডিট নোট।
--}}
@php
    $title = __('accounts::damage_pass.new');
    $oldLines = old('lines', []);
    $cell = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$title" :subtitle="__('accounts::damage_pass.hint')" data-damage-pass-head>
            <x-slot:actions>
                @if (filled($numberPreview))
                    <x-ui.badge tone="info" data-number-preview>{{ $numberPreview }}</x-ui.badge>
                @endif
                <x-ui.badge tone="pending" data-approver>
                    @if ($approver)
                        {{ __('accounts::trade_form.approver', ['who' => $approver['who']]) }}
                    @else
                        {{ __('accounts::trade_form.approver_none') }}
                    @endif
                </x-ui.badge>
                @if ($importUrl)
                    <x-ui.button :href="$importUrl" tone="secondary" data-damage-pass-import>{{ __('accounts::damage_pass.from_excel') }}</x-ui.button>
                @endif
                <x-ui.button :href="$listUrl" tone="secondary">{{ __('accounts::trade_form.cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="dmp-form" name="submit" value="draft" tone="secondary" data-save-draft>
                    {{ __('accounts::trade_form.save_draft') }}
                </x-ui.button>
                <x-ui.button type="submit" form="dmp-form" name="submit" value="send" tone="primary" data-send>
                    {{ __('accounts::damage_pass.post') }}
                </x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    <x-ui.errors />

    <form id="dmp-form" method="POST" action="{{ route('accounts.damage_pass.store') }}" novalidate data-damage-pass-form>
        @csrf

        <div class="mb-4 grid grid-cols-1 gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 md:grid-cols-4">
            <label class="flex flex-col gap-1">
                <span class="text-sm font-medium">{{ __('accounts::damage_pass.col_month') }}</span>
                <x-ui.month name="claim_month" required :value="old('claim_month', $month)" :ahead="0"
                            class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2" />
                @error('claim_month')<span class="text-xs text-(--color-danger)">{{ $message }}</span>@enderror
            </label>
            <x-ui.field name="pass_ref" :label="__('accounts::damage_pass.col_pass_ref')" :value="old('pass_ref')" maxlength="64" />
            <x-ui.field name="pass_date" type="date" :label="__('accounts::damage_pass.col_pass_date')" :value="old('pass_date')" />
            <x-ui.field name="narration" :label="__('accounts::field.narration')" :value="old('narration')" maxlength="500" />
        </div>

        <div class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <table class="w-full text-sm" data-damage-pass-lines>
                <thead class="bg-(--color-surface-muted) text-left text-xs text-(--color-ink-muted)">
                    <tr>
                        <th scope="col" class="w-10 px-2 py-2 text-right">#</th>
                        <th scope="col" class="min-w-64 px-2 py-2">{{ __('accounts::damage_pass.col_party') }}</th>
                        <th scope="col" class="w-36 px-2 py-2 text-right">{{ __('accounts::damage_pass.col_amount') }}</th>
                        <th scope="col" class="min-w-48 px-2 py-2">{{ __('accounts::damage_pass.col_product') }}</th>
                        <th scope="col" class="w-28 px-2 py-2 text-right">{{ __('accounts::damage_pass.col_qty') }}</th>
                        <th scope="col" class="min-w-48 px-2 py-2">{{ __('accounts::damage_pass.col_remark') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @for ($i = 0; $i < $rows; $i++)
                        @php $line = is_array($oldLines[$i] ?? null) ? $oldLines[$i] : []; @endphp
                        <tr class="border-t border-(--color-border)" data-damage-pass-row="{{ $i }}">
                            <td class="px-2 py-1 text-right num text-(--color-ink-muted)">{{ $i + 1 }}</td>
                            <td class="px-2 py-1">
                                <x-ui.party-search name="lines[{{ $i }}][customer_id]" :options="$parties" :selected="$line['customer_id'] ?? null"
                                                   :aria-label="__('accounts::damage_pass.col_party').' '.($i + 1)" clearable />
                                @error('lines.'.$i.'.customer_id')<span class="text-xs text-(--color-danger)">{{ $message }}</span>@enderror
                            </td>
                            <td class="px-2 py-1">
                                <input type="text" inputmode="decimal" name="lines[{{ $i }}][amount]" value="{{ $line['amount'] ?? '' }}"
                                       class="{{ $cell }} num text-right" aria-label="{{ __('accounts::damage_pass.col_amount').' '.($i + 1) }}">
                                @error('lines.'.$i.'.amount')<span class="text-xs text-(--color-danger)">{{ $message }}</span>@enderror
                            </td>
                            <td class="px-2 py-1">
                                <select name="lines[{{ $i }}][product_id]" class="{{ $cell }}" aria-label="{{ __('accounts::damage_pass.col_product').' '.($i + 1) }}">
                                    <option value="">—</option>
                                    @foreach ($products as $id => $name)
                                        <option value="{{ $id }}" @selected((string) ($line['product_id'] ?? '') === (string) $id)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-2 py-1">
                                <input type="text" inputmode="decimal" name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? '' }}"
                                       class="{{ $cell }} num text-right" aria-label="{{ __('accounts::damage_pass.col_qty').' '.($i + 1) }}">
                            </td>
                            <td class="px-2 py-1">
                                <input type="text" name="lines[{{ $i }}][remark]" value="{{ $line['remark'] ?? '' }}" maxlength="255"
                                       class="{{ $cell }}" aria-label="{{ __('accounts::damage_pass.col_remark').' '.($i + 1) }}">
                            </td>
                        </tr>
                    @endfor
                </tbody>
            </table>
        </div>

        <div class="mt-3 flex items-center gap-3 text-sm text-(--color-ink-muted)">
            <span>{{ __('accounts::damage_pass.blank_rows_skipped') }}</span>
            @if ($canAddRows)
                {{-- ⛔ লিংক নয় — লিংকে গেলে টাইপ করা সারি মুছে যেত; ফর্মটাই যায়, লেখা নিয়ে ফেরে --}}
                <x-ui.button type="submit" name="submit" value="more" tone="secondary" data-more-rows>{{ __('accounts::damage_pass.more_rows') }}</x-ui.button>
            @endif
        </div>
    </form>
</x-layouts.app>

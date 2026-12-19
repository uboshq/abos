{{-- ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনারের নিজের পাতা: ডিল রেজিস্টার আর নিজের রেজিস্ট্রেশনের অবস্থা ([[PartnerPortalController::home()]]) --}}
{{-- ⓘ কোন মিল পাওয়া গেছে (অন্য পার্টনার, লিড, গ্রাহক) পার্টনার দেখেন না — অন্যের তথ্য; দেখেন কেবল অবস্থা আর কর্মীর নোট --}}
<x-auth.plain :title="__('crm::partners.welcome', ['name' => $partner->name])" :lead="$company?->name() ?? ''">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section class="mb-6">
        <h2 class="mb-1 font-semibold">{{ __('crm::partners.register') }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('crm::partners.register_note') }}</p>
        <form method="POST" action="{{ route('crm.partner.register', $door) }}" class="grid gap-3">
            @csrf
            <x-ui.field name="prospect" id="reg-prospect" :label="__('crm::partners.prospect')" :value="old('prospect')" required />
            <x-ui.field name="contact_person" id="reg-contact" :label="__('crm::partners.contact_person')" :value="old('contact_person')" />
            <x-ui.field name="phone" id="reg-phone" type="tel" :label="__('crm::partners.phone')" :value="old('phone')" required />
            <x-ui.field name="email" id="reg-email" type="email" :label="__('crm::partners.email')" :value="old('email')" />
            <x-ui.field name="expected_value" id="reg-value" inputmode="decimal" :label="__('crm::partners.expected_value')" :value="old('expected_value')" />
            <x-ui.field name="expected_close" id="reg-close" type="date" :label="__('crm::partners.expected_close')" :value="old('expected_close')" />
            <x-ui.field name="notes" id="reg-notes" :label="__('crm::partners.notes')" :value="old('notes')" />
            <x-ui.button type="submit" tone="primary">{{ __('crm::partners.send') }}</x-ui.button>
        </form>
    </section>

    <section>
        <h2 class="mb-1 font-semibold">{{ __('crm::partners.mine') }}</h2>
        <p data-mine-totals class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::partners.mine_totals', $totals) }}</p>
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::partners.mine_none')" />
        @else
            <ul class="grid gap-2 text-sm">
                @foreach ($rows as $r)
                    <li data-registration="{{ $r->public_id }}" class="rounded-(--radius-field) border border-(--color-border) p-3">
                        <div class="flex items-start justify-between gap-2">
                            <span class="font-medium">{{ $r->prospect }}</span>
                            <x-ui.badge :tone="$r->tone()">{{ __('crm::partners.status.' . $r->status) }}</x-ui.badge>
                        </div>
                        <span class="block text-xs text-(--color-ink-muted)">{{ $r->created_at?->format('d M Y') }}@if ($r->expected_value !== null) · {{ \App\Core\Support\Money::format($r->expected_value) }}@endif</span>
                        @if ($r->protected_until)<span class="block text-xs">{{ __('crm::partners.protected_until', ['date' => $r->protected_until->format('d M Y')]) }}</span>@endif
                        @if ($r->decision_note)<span class="block text-xs">{{ __('crm::partners.answer') }}: {{ $r->decision_note }}</span>@endif
                    </li>
                @endforeach
            </ul>
            <x-ui.pager :rows="$rows" />
            <x-ui.list-totals :rows="$rows" />
        @endif
    </section>

    <form method="POST" action="{{ route('crm.partner.logout', $door) }}" class="mt-6">
        @csrf
        <x-ui.button type="submit">{{ __('crm::partners.sign_out') }}</x-ui.button>
    </form>
</x-auth.plain>

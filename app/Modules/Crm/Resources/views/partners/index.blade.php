{{-- ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনার: আমন্ত্রণ, নতুন লিংক, চালু-বন্ধ ([[PartnerController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::partners.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::partners.title')" :subtitle="__('crm::partners.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif
    @if (session('door_link'))
        <section data-boxed data-door-link class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('crm::partners.door_link') }}</h2>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::partners.door_link_note') }}</p>
            <p class="break-all font-mono text-sm select-all">{{ session('door_link') }}</p>
        </section>
    @endif

    <p class="mb-3 text-sm"><a class="underline" href="{{ route('crm.partners.registrations', ['status' => 'pending']) }}">{{ __('crm::partners.registrations') }}</a></p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::partners.new') }}</h2>
        <form method="POST" action="{{ route('crm.partners.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-ui.field name="name" id="partner-name" :label="__('crm::partners.name')" :value="old('name')" required />
            <x-ui.field name="contact_name" id="partner-contact" :label="__('crm::partners.contact_name')" :value="old('contact_name')" />
            <x-ui.field name="email" id="partner-email" type="email" :label="__('crm::partners.email')" :value="old('email')" required />
            <x-ui.field name="phone" id="partner-phone" :label="__('crm::partners.phone')" :value="old('phone')" />
            <x-ui.select name="branch_id" id="partner-branch" :label="__('crm::partners.branch')" :options="$branches" :selected="old('branch_id')" />
            <x-ui.select name="owner_user_id" id="partner-owner" :label="__('crm::partners.owner')" :options="$people" :selected="old('owner_user_id', auth()->id())" />
            <p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('crm::partners.owner_hint') }}</p>
            <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('crm::partners.invite') }}</x-ui.button></div>
        </form>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p data-partners-totals class="mb-2 text-sm">{{ __('crm::partners.totals', $totals) }}</p>
        @if ($rows->isEmpty())
            <x-ui.empty-state :message="__('crm::partners.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::partners.name') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.email') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.branch') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.owner') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.last_login') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::partners.pending') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::partners.state') }}</th>
                        <th scope="col" class="text-left"><span class="sr-only">{{ __('crm::partners.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $p)
                        <tr data-partner="{{ $p->public_id }}">
                            <td>{{ $p->name }}@if ($p->contact_name)<span class="block text-xs text-(--color-ink-muted)">{{ $p->contact_name }}</span>@endif</td>
                            <td>{{ $fieldGuard->email($p->email) }}</td>
                            <td>{{ $p->branch?->name() }}</td>
                            <td>{{ $p->owner?->name }}</td>
                            <td class="tabular-nums">{{ $p->last_login_at?->format('d M Y, H:i') ?? __('crm::partners.never') }}</td>
                            <td class="text-right tabular-nums">{{ $p->pending_count }}</td>
                            <td>
                                @if (! $p->is_active)
                                    <x-ui.badge tone="draft">{{ __('crm::partners.off') }}</x-ui.badge>
                                @elseif ($p->awaitsPassword())
                                    <x-ui.badge tone="pending">{{ __('crm::partners.awaits_password') }}</x-ui.badge>
                                @else
                                    <x-ui.badge tone="success">{{ __('crm::partners.on') }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="flex gap-2">
                                <form method="POST" action="{{ route('crm.partners.door', $p->id) }}">@csrf<x-ui.button type="submit">{{ __('crm::partners.new_door') }}</x-ui.button></form>
                                <form method="POST" action="{{ route('crm.partners.toggle', $p->id) }}">@csrf<x-ui.button type="submit">{{ $p->is_active ? __('crm::partners.turn_off') : __('crm::partners.turn_on') }}</x-ui.button></form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
</x-layouts.app>

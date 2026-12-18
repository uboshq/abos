{{-- রেকর্ড থেকে পাঠানো মেইল — নিজের (manage চাবিতে সবার), খোলা আর ক্লিকের হার, পাতা ভাগ ([[SalesEmailController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::email.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::email.title')" :subtitle="__('crm::email.title_note')" />
    </x-slot:header>

    <section data-boxed data-email-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::email.total_sent') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['sent'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::email.total_opened') }}</p>
            <p class="font-semibold tabular-nums" data-open-pct>{{ $totals['opened'] }} · {{ $totals['open_pct'] === null ? '—' : $totals['open_pct'] . '%' }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::email.total_clicked') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['clicked'] }} · {{ $totals['click_pct'] === null ? '—' : $totals['click_pct'] . '%' }}</p>
        </div>
    </section>

    <div class="mb-3 flex flex-wrap gap-2">
        <x-ui.button tone="secondary" :href="route('crm.email.templates')">{{ __('crm::email.templates') }}</x-ui.button>
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($emails->isEmpty())
            <x-ui.empty-state :message="__('crm::email.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::email.when') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::email.to') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::email.subject') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::email.from') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::email.state') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($emails as $email)
                        <tr data-email="{{ $email->public_id }}">
                            <td class="tabular-nums">{{ $email->sent_at->format('d M Y, H:i') }}</td>
                            <td>{{ $fieldGuard->email($email->to_email) }}</td>
                            <td>{{ $email->subject }}</td>
                            <td>{{ $email->sender?->name }}</td>
                            <td>@include('crm::email.state', ['email' => $email])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$emails" />
        @endif
    </section>
</x-layouts.app>

{{-- রেকর্ডের পাতায় ১:১ মেইল — লিখুন, আর পাঠানোগুলোর খোলা/ক্লিক ([[CrmPanels]], [[SalesEmails]]) --}}
<section data-record-emails class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold">{{ __('crm::email.panel_title') }}</h2>
        <x-ui.button tone="secondary" icon="mail" :href="route('crm.email.compose', ['type' => $type, 'id' => $id])">{{ __('crm::email.write') }}</x-ui.button>
    </div>
    @if ($emails->isEmpty())
        <x-ui.empty-state :message="__('crm::email.panel_none')" />
    @else
        <table class="ui-list w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::email.when') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::email.subject') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::email.from') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::email.state') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($emails as $email)
                    <tr>
                        <td class="tabular-nums">{{ $email->sent_at->format('d M Y, H:i') }}</td>
                        <td>{{ $email->subject }}</td>
                        <td>{{ $email->sender?->name }}</td>
                        <td>@include('crm::email.state', ['email' => $email])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>

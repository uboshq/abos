{{--
    নতুন প্রচারণা — খসড়া; জমা দেওয়া আর অনুমোদন খোলা পাতায় ([[CampaignController::store()]])।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::campaign.new') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::campaign.new')" :subtitle="__('crm::campaign.campaigns_note')" />
    </x-slot:header>

    <x-ui.errors />

    @unless ($mailReady)
        <div role="note" class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm
                    text-(--color-badge-warning-ink)">
            {{ __('crm::campaign.mail_not_ready') }}
        </div>
    @endunless

    <form method="POST" action="{{ route('crm.campaign.store') }}" class="space-y-4">
        @csrf
        <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            <x-ui.field name="name" :label="__('crm::campaign.name')" required :value="old('name')" />
            @if ($branches->isNotEmpty())
                <x-ui.select name="branch_id" id="campaign-branch" :label="__('crm::campaign.branch')" required
                             :options="$branches->all()" :selected="old('branch_id')" />
            @endif
            <x-ui.select name="segment_id" id="campaign-segment" :label="__('crm::campaign.segment')" required
                         :options="$segments->all()" :selected="old('segment_id')" />
            <x-ui.select name="road" id="campaign-road" :label="__('crm::campaign.road')" required
                         :options="$mailReady ? __('crm::campaign.roads') : ['sms' => __('crm::campaign.roads.sms')]"
                         :selected="old('road', 'sms')" />
            <x-ui.field name="send_at" type="datetime-local" :label="__('crm::campaign.send_at')"
                        :hint="__('crm::campaign.asap')" :value="old('send_at')" />
            @if ($mailReady)
                <x-ui.field name="subject" :label="__('crm::campaign.subject')" :value="old('subject')" />
            @endif

            <label class="block sm:col-span-2 xl:col-span-3">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::campaign.body') }}</span>
                <textarea name="body" rows="4" maxlength="5000" required
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body') }}</textarea>
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium">{{ __('crm::campaign.body_b') }}</span>
                <textarea name="body_b" rows="3" maxlength="5000"
                          class="w-full rounded-(--radius-field) border border-(--color-border)
                                 bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('body_b') }}</textarea>
            </label>
            <x-ui.field name="ab_share" type="number" min="5" max="50" :label="__('crm::campaign.ab_share')"
                        :hint="__('crm::campaign.ab_hint')" :value="old('ab_share')" />
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
                <input type="hidden" name="track" value="0">
                <input type="checkbox" name="track" value="1" @checked(old('track', true))>
                {{ __('crm::campaign.track') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('crm.campaign.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>

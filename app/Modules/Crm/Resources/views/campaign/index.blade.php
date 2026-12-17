{{--
    প্রচারণার তালিকা — দেখার শাখার; নম্বর, নাম, অবস্থা ([[CampaignController::index()]])।
--}}
@php
    $columns = [
        ['key' => 'document_no', 'label' => __('crm::campaign.document_no'), 'width' => '9rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="'
             . e(route('crm.campaign.show', $r->id)) . '">' . e($r->document_no) . '</a>')],
        ['key' => 'name', 'label' => __('crm::campaign.name'), 'render' => fn ($r) => $r->name],
        ['key' => 'road', 'label' => __('crm::campaign.road'), 'width' => '6rem',
         'render' => fn ($r) => __('crm::campaign.roads.' . $r->road)],
        ['key' => 'planned', 'label' => __('crm::campaign.planned'), 'width' => '6rem',
         'render' => fn ($r) => $r->planned === null ? '-' : (string) $r->planned],
        ['key' => 'send_at', 'label' => __('crm::campaign.send_at'), 'width' => '10rem',
         'render' => fn ($r) => $r->send_at?->format('d M Y H:i') ?? __('crm::campaign.asap')],
        ['key' => 'status', 'label' => __('crm::campaign.status_label'), 'width' => '9rem',
         'render' => fn ($r) => __('crm::campaign.status.' . $r->status)],
    ];
    $statusOptions = collect(\App\Modules\Crm\Http\Controllers\CampaignController::STATUSES)
        ->mapWithKeys(fn ($s) => [$s => __('crm::campaign.status.' . $s)])->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::campaign.campaigns') }}</x-slot:title>

    @unless (\App\Core\Support\AbosHead::on())
    <x-slot:header>
        <x-ui.page-header :title="__('crm::campaign.campaigns')" :subtitle="__('crm::campaign.campaigns_note')" />
    </x-slot:header>
    @endunless

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border)
                bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('crm::campaign.campaigns')"
                          :info="\App\Core\Support\AbosHead::on() ? __('crm::campaign.campaigns_note') : null"
                          :columns="$columns"
                          :search-placeholder="__('crm::campaign.search')"
                          :export="false" :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.select name="status" id="campaign-status" :label="__('crm::campaign.status_label')"
                                 :options="$statusOptions" :placeholder="__('crm::campaign.all_statuses')"
                                 :selected="request('status')" />
                    @can('crm.campaign.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('crm.campaign.create')">
                            {{ __('crm::campaign.new') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :view-url="fn ($r) => route('crm.campaign.show', $r->id)" :rows="$campaigns" :columns="$columns"
                    :empty="$q ? __('core.empty.no_results') : __('crm::campaign.none')" />

        <x-ui.pager :rows="$campaigns" />
    </div>
</x-layouts.app>

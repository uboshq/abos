{{-- ⭐ দ্বিতীয় ফাঁক ৭ — রেকর্ডের পাতায় PDF ভাগ: কে কবে কতক্ষণ দেখল ([[CrmPanels]], [[DocViews]]) --}}
<section data-record-docs class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-1 font-semibold">{{ __('crm::doc.panel_title') }}</h2>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::doc.panel_note') }}</p>

    @if (session('doc_link'))
        <p class="mb-3 text-sm">{{ __('crm::doc.copy_once') }}
            <code class="mt-1 block break-all rounded-(--radius-field) bg-(--color-surface-muted) px-2 py-1">{{ session('doc_link') }}</code></p>
    @endif

    @if ($docs->isEmpty())
        <x-ui.empty-state :message="__('crm::doc.none')" />
    @else
        <table class="ui-list mb-3 w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::doc.title') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::doc.sent_by') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::doc.views') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::doc.time') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::doc.last_view') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::doc.state') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('crm::doc.revoke') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($docs as $doc)
                    <tr>
                        <td>{{ $doc->title }}</td>
                        <td>{{ $doc->sender?->name }}</td>
                        <td class="text-right tabular-nums">{{ (int) $doc->views_count }}</td>
                        <td class="text-right tabular-nums">{{ __('crm::doc.minutes', ['m' => intdiv((int) $doc->views_sum_seconds, 60), 's' => (int) $doc->views_sum_seconds % 60]) }}</td>
                        <td class="tabular-nums">{{ $doc->views_max_viewed_at ? \Carbon\CarbonImmutable::parse($doc->views_max_viewed_at)->format('d M Y, H:i') : __('crm::doc.not_opened') }}</td>
                        <td>{{ $doc->isLive() ? __('crm::doc.live_until', ['date' => $doc->expires_at->format('d M Y')]) : __('crm::doc.closed') }}</td>
                        <td>
                            @if ($doc->isLive() && ((int) $doc->created_by === (int) auth()->id() || auth()->user()->can('crm.email_template.manage')))
                                <form method="POST" action="{{ route('crm.doc.revoke', $doc->id) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="danger">{{ __('crm::doc.revoke') }}</x-ui.button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" colspan="2" class="text-left">{{ __('crm::doc.total') }}</th>
                    <td class="text-right tabular-nums">{{ $docs->sum('views_count') }}</td>
                    <td class="text-right tabular-nums">{{ __('crm::doc.minutes', ['m' => intdiv((int) $docs->sum('views_sum_seconds'), 60), 's' => (int) $docs->sum('views_sum_seconds') % 60]) }}</td>
                    <td colspan="3"></td>
                </tr>
            </tfoot>
        </table>
    @endif

    <form method="POST" action="{{ route('crm.doc.share') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="id" value="{{ $id }}">
        <x-ui.field name="title" id="doc-title" :label="__('crm::doc.title')" maxlength="160" required />
        <x-ui.field name="days" id="doc-days" type="number" :label="__('crm::doc.days')" value="30" min="1" max="90" />
            <x-ui.file-input name="file" id="doc-file" accept="application/pdf" required :max-bytes="\App\Modules\Crm\Services\DocViews::MAX_BYTES" />
        <x-ui.button type="submit" tone="primary">{{ __('crm::doc.share') }}</x-ui.button>
    </form>
</section>

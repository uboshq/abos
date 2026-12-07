{{--
    ⭐ ডকুমেন্ট ইনবক্সের ডান পাশ — অনুমোদনের বোর্ডের ডান পাশের একই গড়ন ([[board-detail]]):
      উজ্জ্বল মাথা: কাজ · নম্বর ····· চলতি ভার্সন বড়
      ঘর: চেয়েছেন/দিয়েছেন · তারিখ · ধরন ও ফোল্ডার · মেয়াদ;  চিপ: অপেক্ষা · ধাপ · গোপনীয়তা · ফাইল · ট্যাগ · বিভাগ
      বার্তা · যাত্রা (অনুমোদন/সইয়ে) · ভার্সনের ইতিহাস (শেষ তিনটা) · প্রিভিউ
      নিচে কাজের বোতাম — অনুমোদন/সই অনুমোদন ইঞ্জিনের নিজের দরজায়, ফেরে এখানেই (`back=documents.inbox`)।
    ⓘ প্রতিটা নম্বর, নাম আর মানুষ লিংক (মালিক, ২৩ নভেম্বর ২০২৬)।
--}}
@php
    $d = $item['document'];
    $approval = $item['approval'];
    $v = $detail['version'];
    $levelName = __('documents::catalog.level.'.$d->confidentiality);
    $tiles = [
        [__($item['kind'] === 'shared' ? 'documents::inbox.shared_by' : ($item['kind'] === 'expiry' ? 'documents::inbox.owner' : 'documents::inbox.asked_by')),
            e($item['kind'] === 'expiry' ? ($d->owner?->name ?? '—') : ($item['from'] ?? __('documents::inbox.from_system'))), 2],
        [__('documents::inbox.date'), e(\App\Core\Support\DateFormat::format($item['at']) ?: '—'), 3],
        [__('documents::inbox.type_folder'), e($detail['type'].' · '.$detail['folder']), 4],
        [__('documents::field.expiry_date'), e(\App\Core\Support\DateFormat::format($d->expiry_date) ?: '—'), 5],
    ];
    $chips = array_values(array_filter([
        [__('documents::inbox.waited'), e($whenText($item)).($item['due'] && $item['kind'] !== 'expiry' ? ' · '.e(__('documents::inbox.due_on', ['date' => \App\Core\Support\DateFormat::format($item['due'])])) : ''), $item['late']],
        $approval ? [__('documents::inbox.step'), e($approval->current_level ?? '—'), false] : null,
        [__('documents::field.confidentiality'), e($levelName), false],
        $v ? [__('documents::inbox.file'), e('v'.$v->label()), false] : null,
        $d->tagList() !== [] ? [__('documents::field.tag'), e(implode(', ', $d->tagList())), false] : null,
        $d->department ? [__('documents::field.department'), e($d->department->name ?? ''), false] : null,
    ]));
    $note = trim((string) ($item['note'] ?? ''));
@endphp

<div class="inbox-board-detail" style="--k: {{ $tone }}; --kd: {{ $tone }}" data-doc-inbox-detail="{{ $item['key'] }}">
    <a href="{{ request()->fullUrlWithQuery(['open' => null]) }}" class="mb-2 inline-flex min-h-(--spacing-touch) items-center gap-1 text-sm text-(--color-link) lg:hidden">
        <span aria-hidden="true">&lsaquo;</span> {{ __('documents::menu.inbox') }}
    </a>
    <header class="inbox-board-dhead">
        <div class="min-w-0">
            <p class="inbox-board-dtitle">
                <span class="inbox-board-dkind">{{ __('documents::inbox.kind_'.$item['kind']) }}</span>
                <a href="{{ route('documents.show', $d) }}" class="inbox-board-dno num">{{ $d->document_no }}</a>
            </p>
            <p class="inbox-board-who">
                <span>{{ __('documents::inbox.document') }}</span> <b><a href="{{ route('documents.show', $d) }}" class="inbox-board-link">{{ $d->name }}</a></b>
                @if ($d->owner)
                    <span>· {{ __('documents::field.owner') }}</span> <b class="inbox-board-point">{{ $d->owner->name }}</b>
                @endif
            </p>
        </div>
        <p class="inbox-board-dmoney">
            <a href="{{ route('documents.show', $d) }}#versions" class="inbox-board-damount num">{{ $v ? 'v'.$v->label() : '—' }}</a>
            <span class="inbox-board-dwords">{{ __('documents::inbox.current_version') }}@if ($detail['versions']->count() > 1) · {{ __('documents::inbox.before', ['v' => 'v'.$detail['versions'][1]->label()]) }}@endif</span>
        </p>
    </header>

    <div class="inbox-board-dscroll" data-board-scroll>
        <dl class="inbox-board-tiles">
            @foreach ($tiles as [$label, $value, $hue])
                <div class="inbox-board-tile" data-tile="{{ $hue }}">
                    <dt>{{ $label }}</dt>
                    <dd>{!! $value !!}</dd>
                </div>
            @endforeach
        </dl>

        <p class="inbox-board-chips">
            @foreach ($chips as [$label, $value, $late])
                <span @class(['is-late' => $late])><i>{{ $label }}</i> {!! $value !!}</span>
            @endforeach
        </p>

        @if ($note !== '')
            <dl class="inbox-board-tiles !pt-0">
                <div class="inbox-board-tile is-wide" data-tile="2">
                    <dt>{{ __('documents::inbox.message') }}</dt>
                    <dd>{{ $note }}</dd>
                </div>
            </dl>
        @endif

        @if ($approval)
            <div class="inbox-board-route" data-doc-inbox-route>
                <b>{{ __('documents::inbox.journey') }}:</b>
                <span>✓ {{ __('documents::inbox.submitted_by', ['name' => $approval->requesterName()]) }}@if ($approval->requested_at), {{ \App\Core\Support\DateFormat::formatWithTime($approval->requested_at) }}@endif</span>
                @foreach ($detail['decisions'] as $decision)
                    → <span>✓ {{ $decision->user?->name ?? '—' }} ({{ __('documents::inbox.decision_'.(in_array($decision->decision, ['approved', 'rejected', 'returned', 'forwarded'], true) ? $decision->decision : 'other')) }})</span>
                @endforeach
                @if ($approval->isPending())
                    → <span class="font-semibold">● {{ $detail['canDecide'] ? __('documents::inbox.you_now') : __('documents::inbox.waiting_step') }}</span>
                @endif
            </div>
        @endif

        <div class="inbox-board-boxes">
            <section class="inbox-board-box" data-doc-inbox-versions>
                <p class="inbox-board-boxhead">
                    <span>{{ __('documents::inbox.versions', ['count' => $detail['versions']->count()]) }}</span>
                    <a href="{{ route('documents.show', $d) }}#versions" class="inbox-board-link">{{ __('documents::inbox.all_versions') }} →</a>
                </p>
                <table class="ui-list inbox-board-mini">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('documents::field.version') }}</th>
                            <th scope="col">{{ __('documents::inbox.author') }}</th>
                            <th scope="col">{{ __('documents::inbox.date') }}</th>
                            <th scope="col">{{ __('documents::inbox.what_changed') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($detail['versions'] as $version)
                            <tr>
                                <td class="num font-semibold">v{{ $version->label() }}</td>
                                <td>{{ $version->author?->name ?? '—' }}</td>
                                <td class="num">{{ \App\Core\Support\DateFormat::format($version->created_at) }}</td>
                                <td>{{ $version->comment ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            @if ($detail['canPreview'])
                <section class="inbox-board-box" data-doc-inbox-preview>
                    <p class="inbox-board-boxhead">
                        <span>{{ __('documents::inbox.preview') }}</span>
                        <a href="{{ route('documents.preview', $d) }}" class="inbox-board-link" target="_blank" rel="noopener">{{ __('documents::inbox.open_full') }} →</a>
                    </p>
                    <iframe src="{{ route('documents.preview', $d) }}#toolbar=0&amp;view=FitH" title="{{ $d->name }}" loading="lazy"
                            class="inbox-board-paperframe" style="height: 22rem"></iframe>
                </section>
            @endif
        </div>
    </div>

    <div class="inbox-board-actions">
        @if ($detail['canDecide'])
            {{-- ⓘ একটাই মন্তব্যের ঘর, তিন বোতাম — প্রতিটা অনুমোদন ইঞ্জিনের নিজের দরজায় (`formaction`); ফেরত আর বাতিলে মন্তব্য লাগে --}}
            <form method="POST" action="{{ route('approval.inbox.approve', $approval->id) }}" id="doc-inbox-decide" data-doc-inbox-decide>
                @csrf
                <input type="hidden" name="back" value="documents.inbox">
                <input type="hidden" name="from" value="{{ $from }}">
                <label class="inbox-board-remark block">
                    <span class="mb-1 block text-2xs text-(--color-ink-muted)">{{ __('documents::inbox.remark') }}</span>
                    <textarea name="remarks" rows="1" maxlength="500" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2 py-1.5 text-sm"></textarea>
                </label>
            </form>
            {{-- ⓘ ★-এর নিজের ফর্ম — তাই বোতামগুলো ফর্মের বাইরে, `form=` দিয়ে জোড়া (ফর্মের ভিতরে ফর্ম HTML-এ চলে না) --}}
            <div class="flex flex-wrap items-center justify-end gap-2">
                @include('documents::partials.star', ['document' => $d, 'on' => array_key_exists($d->id, $favourites), 'label' => __('documents::action.favourite_short')])
                <span class="flex-1"></span>
                <x-ui.button type="submit" tone="secondary" form="doc-inbox-decide" :formaction="route('approval.inbox.reject', $approval->id)" class="border-(--color-danger) text-(--color-danger)">
                    {{ __('documents::inbox.reject') }}
                </x-ui.button>
                {{-- ⓘ "বদল চাই" = ইঞ্জিনের ফেরত, কারণ "কাগজপত্র" — ডকুমেন্টে এটাই "বদল চাওয়া" ([[DocumentWorkflow]]: reason `document`
                     → CHANGES_REQUESTED, কারণ ছাড়া → REJECTED); বোতামের নিজের name/value কেবল সেই বোতাম চাপলেই যায় --}}
                <x-ui.button type="submit" tone="secondary" form="doc-inbox-decide" :formaction="route('approval.inbox.reject', $approval->id)"
                             name="reason_code" value="document">
                    {{ __('documents::inbox.send_back') }}
                </x-ui.button>
                <x-ui.button type="submit" tone="primary" form="doc-inbox-decide" data-key="a">
                    {{ __($item['kind'] === 'sign' ? 'documents::action.sign_now' : 'documents::inbox.approve') }}
                </x-ui.button>
            </div>
        @else
            <div class="flex flex-wrap items-center justify-end gap-2">
                @include('documents::partials.star', ['document' => $d, 'on' => array_key_exists($d->id, $favourites), 'label' => __('documents::action.favourite_short')])
                <span class="flex-1"></span>
                @if ($approval && ! $item['done'])
                    <p class="inbox-board-note">{{ __('documents::inbox.not_your_turn') }}</p>
                @endif
                <x-ui.button tone="primary" :href="route('documents.show', $d)">{{ __('documents::action.open') }}</x-ui.button>
            </div>
        @endif
    </div>
</div>

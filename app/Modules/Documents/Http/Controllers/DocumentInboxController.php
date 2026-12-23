<?php

declare(strict_types=1);

namespace App\Modules\Documents\Http\Controllers;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Documents\Services\DocumentChoices;
use App\Modules\Documents\Services\DocumentFavourites;
use App\Modules\Documents\Services\DocumentInbox;
use App\Core\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * ডকুমেন্ট ইনবক্স — অনুমোদনের ইনবক্সের বোর্ড (মালিকের "ok", ২৩ নভেম্বর ২০২৬, নমুনা v5) হুবহু, ডকুমেন্টের চার রকম খবরে
 * (নমুনা "ডকুমেন্ট ইনবক্স", মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বাঁয়ে রঙিন বাক্সে খবর, কাজ ধরে; ডানে বাছা কাগজ (`?open=`), নিচে কাজের বোতাম। ট্যাব: সব · চার কাজ · শেষ করা।
 * ⓘ অনুমোদন আর সইয়ের সিদ্ধান্ত যায় অনুমোদন ইঞ্জিনের নিজের দরজায় — নতুন কোনো দরজা নয় — আর ফেরে এখানেই (`back`)।
 * ⓘ ক্রম: শেষ সময় পেরোনো আগে, তারপর শেষ সময়, তারপর পুরনো আগে; "নতুন আগে" আর "পুরনো আগে" বাছাই করা যায়।
 *
 * @phpstan-import-type InboxItem from DocumentInbox
 */
final class DocumentInboxController extends Controller
{
    public const TABS = ['all', 'approve', 'sign', 'shared', 'expiry', 'done'];

    public function __construct(
        private readonly DocumentInbox $inbox,
        private readonly ApprovalEngine $engine,
        private readonly MenuBuilder $menu,
    ) {}

    public function index(Request $request, DocumentChoices $choices, DocumentFavourites $favourites): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'all';
        $term = mb_strtolower(trim(PhoneInput::text($request, 'q', '')));
        $sort = in_array($request->query('sort'), ['due', 'newest', 'oldest'], true) ? PhoneInput::text($request, 'sort') : 'due';

        $all = $this->inbox->items($user);

        $counts = ['all' => $all->where('done', false)->count(), 'done' => $all->where('done', true)->count()];
        foreach (DocumentInbox::KINDS as $kind) {
            $counts[$kind] = $all->where('done', false)->where('kind', $kind)->count();
        }

        $folders = $choices->folders();
        $folder = array_key_exists(PhoneInput::text($request, 'folder'), $folders) ? PhoneInput::text($request, 'folder') : null;

        $rows = $all->filter(fn (array $i) => $tab === 'done' ? $i['done'] : (! $i['done'] && ($tab === 'all' || $i['kind'] === $tab)))
            ->filter(fn (array $i) => $folder === null || $i['document']->folder === $folder)
            ->filter(fn (array $i) => $term === '' || str_contains(mb_strtolower($i['document']->document_no.' '.$i['document']->name.' '.($i['from'] ?? '')), $term));
        $listed = $this->sorted($rows, $sort)
            ->sortBy(fn (array $i) => array_search($i['kind'], DocumentInbox::KINDS, true), SORT_REGULAR)
            ->values();
        $page = $this->paginate($listed, $request);
        $rows = collect($page->items());

        $open = $rows->firstWhere('key', PhoneInput::text($request, 'open')) ?? $rows->first();

        return view('documents::inbox', [
            'menu' => $this->menu->forUser($user),
            'tab' => $tab,
            'counts' => $counts,
            'groups' => $rows->groupBy('kind'),
            'rows' => $rows,
            'page' => $page,
            // ⓘ মোট আর দেরি — পুরো ছাঁকা তালিকার, কেবল এই পাতার নয়
            'total' => $listed->count(),
            'lateTotal' => $listed->where('late', true)->count(),
            'open' => $open,
            'detail' => $open === null ? null : $this->detail($open, $user, $choices),
            'favourites' => $favourites->of($user, $rows->pluck('document.id')),
            'sort' => $sort,
            'choices' => $choices,
            // ⓘ ছাঁকনি ডান প্যানেলে — অন্য সব তালিকার একই যন্ত্র ([[Facets]])
            'facets' => \App\Core\ListFilter\Facets::panel([
                \App\Core\ListFilter\Facets::pick('folder', __('documents::field.folder'), $folders, '—'),
            ]),
            // ⓘ ফোনে একটা দিক — কাগজ বাছা থাকলে ডান পাশ, নাহলে তালিকা (অনুমোদনের বোর্ডের একই নিয়ম)
            'picked' => $request->filled('open') && $open !== null,
        ]);
    }

    /**
     * একটা পাতার সারি — খবর তিন জায়গা থেকে (অনুমোদন, শেয়ার, মেয়াদ) মিলিয়ে সাজানো, তাই ডাটাবেজে নয়, এখানে পাতা ভাগ;
     * অন্য সব তালিকার একই মাপ ([[PerPage]]) আর একই পাতা-বদল (`<x-ui.pager>`)।
     *
     * @param  Collection<int, InboxItem>  $rows
     * @return LengthAwarePaginator<int, InboxItem>
     */
    private function paginate(Collection $rows, Request $request): LengthAwarePaginator
    {
        $per = PerPage::of();
        $current = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator($rows->forPage($current, $per)->values(), $rows->count(), $per, $current, ['path' => $request->url()]))
            ->withQueryString();
    }

    /**
     * স্থির ক্রম (একই মানের সারি আগের ক্রমে থাকে) — পরে কাজ ধরে বাক্সে ভাগ হয়।
     *
     * @param  Collection<int, InboxItem>  $rows
     * @return Collection<int, InboxItem>
     */
    private function sorted(Collection $rows, string $sort): Collection
    {
        return match ($sort) {
            'newest' => $rows->sortByDesc(fn (array $i) => $i['at']?->getTimestamp() ?? 0),
            'oldest' => $rows->sortBy(fn (array $i) => $i['at']?->getTimestamp() ?? 0),
            default => $rows->sortBy(fn (array $i) => [$i['late'] ? 0 : 1, $i['due']?->getTimestamp() ?? PHP_INT_MAX, $i['at']?->getTimestamp() ?? 0]),
        };
    }

    /**
     * ডান পাশের খবর — ঘর, চিপ, যাত্রা, শেষ তিন ভার্সন, আর কী কী করা যায়।
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function detail(array $item, User $user, DocumentChoices $choices): array
    {
        $document = $item['document'];
        $approval = $item['approval'];
        $version = $document->currentVersion;

        return [
            'canDecide' => $approval !== null && ! $item['done'] && $approval->isPending() && $this->engine->canDecide($approval, $user),
            'decisions' => $approval === null ? collect() : $approval->decisions()->with('user:id,name')->orderBy('id')->get(),
            'versions' => $document->versions()->with('author:id,name')->orderByDesc('major')->orderByDesc('minor')->limit(3)->get(),
            'version' => $version,
            'type' => $choices->typeName($document->doc_type),
            'folder' => $choices->folderName($document->folder),
            'canPreview' => $user->can('view', $document) && $version !== null,
        ];
    }
}

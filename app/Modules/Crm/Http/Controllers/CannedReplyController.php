<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\CannedReply;
use App\Modules\Crm\Services\Inbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * তৈরি উত্তর — ছোট নাম (/hello), শিরোনাম, লেখা ({name} {ticket} {agent} বসে)। সবার জন্য, বা কেবল নিজের।
 * নিয়ম [[Inbox::saveCanned()]]-এ; ⛔ অন্যের নিজের উত্তর তালিকায় আসে না, খোলাও যায় না (৪০৪)।
 * ⓘ চাবি crm.inbox.manage — যিনি উত্তর দেন তিনিই নিজের উত্তর সাজান।
 */
class CannedReplyController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.inbox.manage')];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), সাজানো, পাতা (CO ২০ ডিসেম্বর ২০২৬, মালিকের অডিট)
        $base = fn () => $this->visible((int) $request->user()->id)
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim(PhoneInput::text($request, 'q'))).'%';
                $q->where(fn ($w) => $w->where('shortcut', 'like', $like)->orWhere('title', 'like', $like)->orWhere('body', 'like', $like));
            });
        $filters = Columns::set([
            Columns::is('active', __('crm::inbox.active'), 'is_active', ['1' => __('core.state.active'), '0' => __('core.state.inactive')]),
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at'));
        $filters->apply($query, $request);
        $replies = ListSort::apply($query, $request, ['code' => ['shortcut', 'asc'], 'name_az' => ['title', 'asc'], 'newest' => ['id', 'desc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::canned.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $base, $request),
            'replies' => $replies,
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::canned.form', [
            'menu' => $this->menu->forUser($request->user()),
            'reply' => new CannedReply(['is_active' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, null);

        return redirect()->route('crm.canned.index')->with('saved', __('crm::inbox.saved'));
    }

    public function edit(Request $request, int $reply): View
    {
        return view('crm::canned.form', [
            'menu' => $this->menu->forUser($request->user()),
            'reply' => $this->visible((int) $request->user()->id)->findOrFail($reply),
        ]);
    }

    public function update(Request $request, int $reply): RedirectResponse
    {
        $this->save($request, $this->visible((int) $request->user()->id)->findOrFail($reply));

        return redirect()->route('crm.canned.index')->with('saved', __('crm::inbox.saved'));
    }

    private function save(Request $request, ?CannedReply $reply): void
    {
        $data = $request->validate([
            'shortcut' => ['required', 'string', 'max:31'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:60'],
            'only_mine' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['owner_user_id'] = ! empty($data['only_mine']) ? (int) $request->user()->id : null;
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        try {
            $this->inbox->saveCanned((int) CompanyContext::id(), $data, $reply);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['shortcut' => $e->getMessage()]);
        }
    }

    /** সবার উত্তর আর এই মানুষের নিজের — অন্যের নিজেরটা নয় */
    private function visible(int $userId): Builder
    {
        return CannedReply::query()->where(fn ($q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $userId));
    }
}

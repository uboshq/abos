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
use App\Models\Branch;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Services\LiveChat;
use App\Modules\Crm\Services\SiteTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৩ — ওয়েবসাইটের চ্যাট-উইজেট বানানো, বসানোর লেখা, বন্ধ করা (crm.chat.manage)। বার্তা ইনবক্সেই পড়া হয়।
 */
class ChatWidgetController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly LiveChat $chat,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.chat.manage')];
    }

    public function index(Request $request): View
    {
        $base = ChatWidget::query()->where('company_id', CompanyContext::id());
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা, চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো
        $list = fn () => (clone $base)->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('active', __('crm::chat.state'), 'is_active', ['1' => __('crm::chat.on'), '0' => __('crm::chat.off')]),
        ]);
        $query = $list()->with('branch');
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::chat.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'widgets' => ListSort::apply($query, $request, ['newest' => ['id', 'desc'], 'name_az' => ['name', 'asc']])
                ->paginate(PerPage::of())->withQueryString(),
            'totals' => [
                'all' => (clone $base)->count(),
                'active' => (clone $base)->where('is_active', true)->count(),
                'chats' => Conversation::acrossDealers()->withoutGlobalScope('user-branch')->where('company_id', CompanyContext::id())
                    ->where('channel', 'chat')->where('address', 'like', LiveChat::ADDRESS_PREFIX.'%')->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return view('crm::chat.create', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => Branch::query()->where('company_id', CompanyContext::id())->ordered()->get()
                ->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['required', 'integer'],
            'origins' => ['required', 'string', 'max:2000'],
            'greeting' => ['nullable', 'string', 'max:500'],
            'hourly_cap' => ['nullable', 'integer', 'min:10', 'max:5000'],
        ]);

        try {
            $widget = $this->chat->create($data, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['origins' => $e->getMessage()]);
        }

        return redirect()->route('crm.chat.show', $widget->id)->with('saved', __('crm::chat.saved'));
    }

    public function show(Request $request, int $widget): View
    {
        $record = ChatWidget::query()->where('company_id', CompanyContext::id())->findOrFail($widget);

        return view('crm::chat.show', [
            'menu' => $this->menu->forUser($request->user()),
            'widget' => $record,
            'snippet' => '<script src="'.asset('crm-chat-widget.js').'" data-abos-chat="'.$record->token.'" async></script>',
            'trackSnippet' => '<script src="'.asset('crm-track.js').'" data-abos-track="'.$record->token.'" data-endpoint="'.e(route('api.crm.track.beat', $record->token)).'" data-consent-text="'
                .e(app(SiteTracker::class)->consentText($record)).'" data-yes="'.e(__('crm::visits.yes')).'" data-no="'.e(__('crm::visits.no')).'" data-stop="'.e(__('crm::visits.stop')).'" async></script>',
        ]);
    }

    /** ⭐ তৃতীয় ফাঁক ১৪ — নিয়মের বট: চালু/বন্ধ, অফিস-সময়, দূরে-থাকার কথা ([[ChatBot]]) */
    public function bot(Request $request, int $widget): RedirectResponse
    {
        $record = ChatWidget::query()->where('company_id', CompanyContext::id())->findOrFail($widget);
        $data = $request->validate([
            'bot_on' => ['nullable', 'boolean'],
            'bot_kb' => ['nullable', 'boolean'],
            'bot_asks_phone' => ['nullable', 'boolean'],
            'open_from' => ['nullable', 'date_format:H:i', 'required_with:open_to'],
            'open_to' => ['nullable', 'date_format:H:i', 'required_with:open_from', 'different:open_from'],
            'open_days' => ['nullable', 'array'],
            'open_days.*' => ['integer', 'between:1,7'],
            'away_text' => ['nullable', 'string', 'max:500'],
        ]);
        $record->fill([
            'bot_on' => $request->boolean('bot_on'),
            'bot_kb' => $request->boolean('bot_kb'),
            'bot_asks_phone' => $request->boolean('bot_asks_phone'),
            'open_from' => $data['open_from'] ?? null,
            'open_to' => $data['open_to'] ?? null,
            'open_days' => array_values(array_unique(array_map('intval', $data['open_days'] ?? []))),
            'away_text' => filled($data['away_text'] ?? null) ? trim((string) $data['away_text']) : null,
        ])->save();

        return redirect()->route('crm.chat.show', $record->id)->with('saved', __('crm::chat.bot_saved'));
    }

    /** ⭐ তৃতীয় ফাঁক ১৮ — পাতা-দেখা চালু/বন্ধ আর সম্মতির লেখা ([[SiteTracker]]) */
    public function track(Request $request, int $widget): RedirectResponse
    {
        $record = ChatWidget::query()->where('company_id', CompanyContext::id())->findOrFail($widget);
        $data = $request->validate([
            'track_on' => ['nullable', 'boolean'],
            'track_consent_text' => ['nullable', 'string', 'max:300'],
        ]);
        $record->fill([
            'track_on' => $request->boolean('track_on'),
            'track_consent_text' => filled($data['track_consent_text'] ?? null) ? trim((string) $data['track_consent_text']) : null,
        ])->save();

        return redirect()->route('crm.chat.show', $record->id)->with('saved', __('crm::visits.track_saved'));
    }

    public function close(Request $request, int $widget): RedirectResponse
    {
        $record = ChatWidget::query()->where('company_id', CompanyContext::id())->findOrFail($widget);
        $this->chat->close($record);

        return redirect()->route('crm.chat.show', $record->id)->with('saved', __('crm::chat.closed'));
    }
}

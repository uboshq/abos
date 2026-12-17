<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Services\LiveChat;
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

        return view('crm::chat.index', [
            'menu' => $this->menu->forUser($request->user()),
            'widgets' => (clone $base)->with('branch')->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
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
        ]);
    }

    public function close(Request $request, int $widget): RedirectResponse
    {
        $record = ChatWidget::query()->where('company_id', CompanyContext::id())->findOrFail($widget);
        $this->chat->close($record);

        return redirect()->route('crm.chat.show', $record->id)->with('saved', __('crm::chat.closed'));
    }
}

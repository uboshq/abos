<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Services\QueueDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রিসেপশনের ওয়াক-ইন লাইন (বিউটি B0, নমুনা ট্যাব ২) — টোকেন দিন, ডাকুন, চেয়ারে বসান, শেষ, চলে গেছেন।
 * ⓘ অবস্থার সব বদল [[QueueDesk]]-এ; এখানে কেবল ফর্ম পড়া আর পর্দা।
 */
final class QueueController extends Controller
{
    public function __construct(private readonly QueueDesk $desk, private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $branch = $this->branch();
        $today = QueueTicket::query()->where('branch_id', $branch)->whereDate('day', today());

        return view('beauty::foh.queue.index', [
            'menu' => $this->menu->forUser($request->user()),
            'waiting' => $this->desk->waiting($branch),
            'serving' => (clone $today)->where('state', QueueTicket::SERVING)->orderBy('serving_at')->get(),
            'finished' => (clone $today)->whereIn('state', [QueueTicket::DONE, QueueTicket::LEFT])->orderByDesc('number')->limit(50)->get(),
            'stats' => $this->desk->stats($branch),
            'fromAway' => (clone $today)->whereIn('state', QueueTicket::OPEN)->whereIn('source', ['web', 'sms', 'qr'])->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:20'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'services' => ['nullable', 'string', 'max:200'],
            'priority' => ['nullable', Rule::in(QueueTicket::PRIORITIES)],
        ]);
        $data['services'] = array_values(array_filter(array_map('trim', explode('+', (string) ($data['services'] ?? '')))));

        $ticket = $this->desk->issue($this->branch(), $data);

        return back()->with('status', __('beauty::foh.queue.issued', ['token' => $ticket->token()]));
    }

    public function call(Request $request, QueueTicket $ticket): RedirectResponse
    {
        $this->desk->call($ticket, $request->string('station')->toString());

        return back()->with('status', __('beauty::foh.queue.called', ['token' => $ticket->token()]));
    }

    public function serve(Request $request, QueueTicket $ticket): RedirectResponse
    {
        $this->desk->serve($ticket, $request->string('station')->toString());

        return back();
    }

    public function finish(QueueTicket $ticket): RedirectResponse
    {
        $this->desk->finish($ticket);

        return back();
    }

    public function leave(Request $request, QueueTicket $ticket): RedirectResponse
    {
        $this->desk->leave($ticket, $request->string('reason')->toString());

        return back();
    }

    /** টিভি-পর্দা আর দরজার QR-এর ঠিকানা — চাবি না থাকলে প্রথমবার তৈরি (কেবল লাইন চালানোর চাবিধারী) */
    public function screen(Request $request, string $what = 'tv'): RedirectResponse
    {
        $settings = app(SettingsService::class);
        $token = (string) $settings->get('beauty.queue_token', '');
        if ($token === '') {
            $token = Str::random(40);
            $settings->set('beauty.queue_token', $token);
        }
        $code = strtolower((string) Company::query()->find(CompanyContext::id())?->code);
        $params = ['company' => $code, 'branch' => $this->branch(), 'token' => $token];

        return redirect()->route($what === 'join' ? 'beauty.queue.join' : 'beauty.queue.tv', $params);
    }

    private function branch(): int
    {
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();
        abort_if($branch === null, 404);

        return (int) $branch;
    }
}

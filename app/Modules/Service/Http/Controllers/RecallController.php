<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SmsOutboxService;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Recall;
use App\Modules\Service\Services\RecallDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৮ — রিকল/প্রচারের SMS ([[RecallDesk]]): আগে কতজন পাবেন দেখা, তারপর পাঠানো; আগের পাঠানোর খাতা।
 *   অনুমতি service.recall.send।
 */
final class RecallController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.recall.send')];
    }

    public function index(Request $request, RecallDesk $desk): View
    {
        $filters = $request->validate($this->filterRules(false));
        $who = ($filters['brand'] ?? '') !== '' ? $desk->audience($filters) : null;

        return view('service::recall.index', [
            'menu' => $this->menu->forUser($request->user()), 'filters' => $filters, 'who' => $who,
            'history' => Recall::query()->inViewedBranch()->latest('id')->limit(30)->get(), 'max' => RecallDesk::MAX,
            // ⓘ abos-64 — ফোনগুলোর দৈনিক সীমা মিলিয়ে কত দিনে যাবে, পাঠানোর আগেই বলা
            'perDay' => (int) \App\Models\SmsGatewayPhone::query()->where('is_active', true)->sum('daily_limit'),
        ]);
    }

    public function store(Request $request, RecallDesk $desk, SmsOutboxService $sms): RedirectResponse
    {
        $data = $request->validate($this->filterRules(true) + [
            'message' => ['required', 'string', 'max:300'],
            'confirm' => ['accepted'],
        ]);
        if (RecallDesk::mentionsDiscount($data['message'])) {
            throw ValidationException::withMessages(['message' => __('service::message.recall_no_discount')]);
        }
        if (! $sms->hasPhone()) {
            throw ValidationException::withMessages(['message' => __('service::message.recall_no_gateway')]);
        }
        $recall = $desk->send($data);

        return redirect()->route('service.recall.index')->with('saved', __('service::message.recall_sent', ['sent' => $recall->sent, 'out' => $recall->opted_out]));
    }

    /** @return array<string, list<string>> */
    private function filterRules(bool $sending): array
    {
        return [
            'brand' => [$sending ? 'required' : 'nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_from' => ['nullable', 'string', 'max:60'],
            'serial_to' => ['nullable', 'string', 'max:60'],
        ];
    }
}

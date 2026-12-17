<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\StageGates;
use App\Modules\MasterData\Models\OpportunityStage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১ — ধাপের শর্তের পাতা (crm.stage_rule.manage) আর হার-জিতের পাতা (crm.win_loss.view; দেখার দেয়াল মেনে)।
 */
class DealStageController extends Controller implements HasMiddleware
{
    /** হার-জিতের সময়ের সবচেয়ে বড় ফাঁক — এক বছরের বেশি নয় (ভারী প্রশ্ন আটকাতে)। */
    private const MAX_DAYS = 366;

    public function __construct(
        private readonly StageGates $gates,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.stage_rule.manage', only: ['rules', 'save']),
            new Middleware('can:crm.win_loss.view', only: ['winLoss']),
        ];
    }

    public function rules(Request $request): View
    {
        return view('crm::deal_stage.rules', [
            'menu' => $this->menu->forUser($request->user()),
            'stages' => OpportunityStage::query()->active()->orderBy('sort_order')->orderBy('id')->get(),
            'fields' => StageGates::FIELDS,
            'rules' => $this->gates->rules(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rule' => ['nullable', 'array'],
            'rule.*' => ['array'],
            'rule.*.*' => ['string', Rule::in(array_keys(StageGates::FIELDS))],
        ]);

        $chosen = (array) ($data['rule'] ?? []);

        /* ⛔ কেবল এই কোম্পানির ধাপ — না পাঠানো ধাপের শর্ত মুছে যায় (সব টিক তুলে দিলে ঘর আসে না) */
        foreach (OpportunityStage::query()->active()->pluck('id') as $stageId) {
            $this->gates->setRules((int) $stageId, array_values((array) ($chosen[$stageId] ?? [])));
        }

        return redirect()->route('crm.deal_stage.rules')->with('saved', __('crm::stage.saved'));
    }

    public function winLoss(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->startOfMonth();

        if ($from->greaterThan($to) || $from->diffInDays($to) > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => __('crm::stage.period_bad')]);
        }

        return view('crm::deal_stage.win_loss', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'report' => $this->gates->winLoss($request->user(), $from, $to),
        ]);
    }
}

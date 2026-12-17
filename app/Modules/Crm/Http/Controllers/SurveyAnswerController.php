<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Services\Surveys;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * গ্রাহকের জরিপ-পাতা: SMS-এর লিংক খুলে নম্বর আর কথা ([[Surveys::answer()]])।
 *
 * ⛔ লগইন নেই — টোকেনই চাবি; না মিললে, বাদ দেওয়া সারি বা CRM বন্ধ হলে ৪০৪। একবারই উত্তর, মেয়াদের ভেতরে।
 * ⓘ রুট-গোষ্ঠী `picks_its_company` — কোম্পানি জরিপ থেকে।
 */
final class SurveyAnswerController extends Controller
{
    public function __construct(
        private readonly Surveys $surveys,
        private readonly ModulesOn $modules,
    ) {}

    public function show(string $token): View
    {
        $survey = $this->survey($token);

        return view('crm::survey.public', [
            'survey' => $survey,
            'token' => $token,
            'company' => Company::query()->find($survey->company_id),
            'open' => in_array($survey->status, ['ready', 'sent'], true) && ($survey->expires_at === null || $survey->expires_at->isFuture()),
        ]);
    }

    public function answer(Request $request, string $token): RedirectResponse
    {
        $survey = $this->survey($token);
        [$min, $max] = $survey->kind === 'csat' ? [1, 5] : [0, 10];
        $data = $request->validate([
            'score' => ['required', 'integer', 'between:'.$min.','.$max],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->surveys->answer($token, (int) $data['score'], $data['comment'] ?? null);
        } catch (InvalidArgumentException|LogicException) {
            throw ValidationException::withMessages(['score' => __('crm::survey.cannot_answer')]);
        }

        return redirect()->route('crm.survey.public', $token)->with('saved', __('crm::survey.thanks'));
    }

    private function survey(string $token): Survey
    {
        $survey = Survey::query()->withoutGlobalScopes()->where('token', $token)->first();
        abort_if($survey === null || $survey->status === 'skipped', 404);
        CompanyContext::set((int) $survey->company_id, $survey->branch_id === null ? null : (int) $survey->branch_id);
        abort_unless($this->modules->guestDoorOpen(), 404);

        return $survey;
    }
}

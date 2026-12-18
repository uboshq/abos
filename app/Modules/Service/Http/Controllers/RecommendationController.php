<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\VisitRecommendation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৫৩ — ভিজিট থেকে টেকনিশিয়ানের পরামর্শ ([[VisitRecommendation]]): পৌঁছানোর পরে বা শেষ হলে লেখা যায়।
 */
final class RecommendationController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:collect,visit', only: ['store']),
        ];
    }

    public function store(Request $request, FieldVisit $visit): RedirectResponse
    {
        abort_unless(in_array($visit->state, [FieldVisit::ARRIVED, FieldVisit::DONE], true), 422);
        $data = $request->validate([
            'rec_work' => ['required', 'string', 'max:300'],
            'rec_amount' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'rec_urgency' => ['required', 'string', \Illuminate\Validation\Rule::in(VisitRecommendation::URGENCY)],
        ]);
        $visit->loadMissing('job');
        VisitRecommendation::query()->create([
            'branch_id' => $visit->branch_id, 'field_visit_id' => $visit->id, 'job_card_id' => $visit->job_card_id,
            'equipment_id' => $visit->job?->equipment_id, 'technician_id' => $visit->technician_id, 'work' => $data['rec_work'],
            'est_amount' => ($data['rec_amount'] ?? '') === '' ? null : (string) $data['rec_amount'], 'urgency' => $data['rec_urgency'],
            'state' => VisitRecommendation::OPEN, 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('service.field.show', ['visit' => $visit->id])->with('saved', __('service::message.recommendation_saved'));
    }
}

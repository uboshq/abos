<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Services\FieldGuard;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Sales\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * ⭐ CRM C7 — কোম্পানির খোলা API-র CRM অংশ, কেবল পড়া: `/api/open/v1/crm/*` (১৭ ডিসেম্বর ২০২৬)।
 * ⓘ চাবি, হারের সীমা, কোম্পানির প্রসঙ্গ — সব Platform-এর [[AuthenticatesCompanyKey]] (ইঞ্জিন একটাই);
 *   পাতা আর `updated_since` প্ল্যাটফর্মের [[OpenApiController]]-এর মতোই।
 * ⛔ CRM বন্ধ থাকলে 404 — বন্ধ মডিউলের খবর চাবি দিয়েও বের হয় না।
 * ⛔ ঘরের পাহারা চালু থাকলে ([[FieldGuard]], চতুর্থ ফাঁক ২৬) API-র চাবি কোনো মানুষ নয়, তাই কারো চাবিও নেই — লিডের phone/email আর
 *   জেতা ডিলের total উত্তর থেকে বাদ (রিভিউ abos-64)।
 */
final class CrmOpenApiController extends Controller
{
    public function __construct(
        private readonly ModulesOn $modules,
        private readonly FieldGuard $guard,
    ) {}

    public function leads(Request $request): JsonResponse
    {
        return $this->list($request, Lead::query()->withoutGlobalScopes(),
            ['id', 'public_id', 'document_no', 'branch_id', 'name', 'contact_person', 'phone', 'email', 'source', 'status', 'owner_user_id', 'customer_id', 'created_at', 'updated_at']);
    }

    public function tickets(Request $request): JsonResponse
    {
        return $this->list($request, Ticket::acrossDealers(),
            ['id', 'public_id', 'ticket_no', 'branch_id', 'customer_id', 'subject', 'category', 'channel', 'priority', 'status', 'assignee_user_id',
                'first_response_due', 'resolve_due', 'first_responded_at', 'resolved_at', 'closed_at', 'csat_score', 'created_at', 'updated_at']);
    }

    public function wonDeals(Request $request): JsonResponse
    {
        return $this->list($request, WonDeal::acrossDealers(),
            ['id', 'public_id', 'branch_id', 'customer_id', 'quotation_id', 'opportunity_id', 'won_on', 'total', 'status', 'sales_order_id', 'created_at', 'updated_at']);
    }

    public function surveys(Request $request): JsonResponse
    {
        return $this->list($request, Survey::acrossDealers()->where('status', 'answered'),
            ['id', 'kind', 'branch_id', 'customer_id', 'ticket_id', 'score', 'comment', 'answered_at', 'created_at', 'updated_at']);
    }

    public function campaigns(Request $request): JsonResponse
    {
        return $this->list($request, Campaign::query(),
            ['id', 'public_id', 'document_no', 'branch_id', 'name', 'road', 'status', 'planned', 'started_at', 'finished_at', 'created_at', 'updated_at']);
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $fields
     */
    private function list(Request $request, Builder $query, array $fields): JsonResponse
    {
        if ($this->guard->on()) {
            $fields = array_values(array_diff($fields, ['phone', 'email', 'total']));
        }
        abort_unless($this->modules->guestDoorOpen(), 404);
        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'updated_since' => ['nullable', 'date'],
        ]);

        $table = $query->getModel()->getTable();
        $query->where($table.'.company_id', (int) $request->attributes->get('company_api_key')->company_id);
        if ($request->filled('updated_since')) {
            // ⛔ ঘরের মাপের পাহারা (২৪ ডিসেম্বর ২০২৬): `?updated_since=abc` বা অ্যারে আগে Carbon-এ ৫০০ — এখন ৪২২, কারণসহ
            $since = PhoneInput::moment($request->query('updated_since'));
            abort_if($since === null, 422, 'updated_since is not a date or time.');
            $query->where($table.'.updated_at', '>=', Carbon::parse($since));
        }

        $page = $query->orderBy($table.'.id')->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'data' => collect($page->items())->map(fn ($row) => $row->only($fields))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}

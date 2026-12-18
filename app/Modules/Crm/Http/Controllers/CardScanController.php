<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Services\CardReader;
use App\Modules\MasterData\Models\Location;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড স্ক্যান করে লিড (crm.card.scan + sales.lead.view)।
 * লেখা পড়ে ব্রাউজার ([[card-scan.js]]), ঘর বাছে [[CardReader]], লিড বানায় বিক্রির নিজের [[LeadService]] — একই নিয়ম, একই নম্বর।
 */
class CardScanController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly CardReader $cards,
        private readonly LeadService $leads,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.lead.view'), new Middleware('can:crm.card.scan', except: ['image'])];
    }

    public function create(Request $request): View
    {
        return view('crm::card.create', [
            'menu' => $this->menu->forUser($request->user()),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->ordered()->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all() : [],
            'locations' => Location::query()->inViewedBranch()->active()->orderBy('name_en')->get()->mapWithKeys(fn (Location $l) => [$l->id => $l->label()])->all(),
        ]);
    }

    /** লেখা → ঘরের প্রস্তাব, কারণ, আর একই ফোন/মেইলের লিড */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:4000'], 'branch_id' => ['nullable', 'integer']]);
        $read = $this->cards->read($data['text']);
        $branchId = (int) (CompanyContext::branchId() ?? $data['branch_id'] ?? 0);
        $twins = $branchId > 0
            ? $this->cards->twins($request->user(), (int) CompanyContext::id(), $branchId, $read['fields']['phone'] ?? null, $read['fields']['email'] ?? null)
            : collect();

        return response()->json([
            'fields' => $read['fields'],
            'why' => collect($read['why'])->map(fn ($w) => __('crm::card.why.'.$w))->all(),
            'twins' => $twins->map(fn ($l) => ['label' => $l->document_no.' · '.$l->name, 'url' => route('sales.lead.show', $l->id)])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'contact_person' => ['nullable', 'string', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:500'],
            'location_id' => ['nullable', 'integer', Rule::exists('mdm_locations', 'id')->where('company_id', CompanyContext::id())],
            'notes' => ['nullable', 'string', 'max:5000'],
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', CompanyContext::id())],
            'card' => ['nullable', 'file', 'max:'.(CardReader::MAX_BYTES / 1024)],
            'still_new' => ['nullable', 'boolean'],
        ]);
        $branchId = (int) (CompanyContext::branchId() ?? $data['branch_id']);

        /* ⛔ একই ফোন/মেইলের লিড থাকলে টিক ছাড়া নতুন হয় না — আগে পুরনোটা দেখুন */
        $twins = $this->cards->twins($request->user(), (int) CompanyContext::id(), $branchId, $data['phone'] ?? null, $data['email'] ?? null);
        if ($twins->isNotEmpty() && ! $request->boolean('still_new')) {
            throw ValidationException::withMessages(['still_new' => __('crm::card.twins', ['list' => $twins->pluck('document_no')->join(', ')])]);
        }

        $fields = collect($data)->except(['card', 'still_new'])->all();
        try {
            $lead = $this->cards->create([...$fields, 'branch_id' => $branchId], $request->user(), $request->file('card'));
        } catch (AttachmentException $e) {
            throw ValidationException::withMessages(['card' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return redirect()->route('sales.lead.show', $lead->id)->with('saved', __('crm::card.saved'));
    }

    /** কার্ডের ছবি — কেবল যিনি লিডটা দেখতে পান */
    public function image(Request $request, int $lead): Response
    {
        $record = $this->leads->find($lead, $request->user());
        $file = $this->cards->cardOf($record);
        $engine = app(AttachmentEngine::class);
        abort_if($file === null || ! $engine->exists($file), 404);

        return response($engine->contents($file), 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => 'inline; filename="card-'.$record->document_no.'.'.$file->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

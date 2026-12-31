<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Modules\Crm\Models\DataRequest;
use App\Modules\Crm\Services\PersonalData;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * গ্রাহকের ব্যক্তিগত তথ্যের অনুরোধ — খাতা, নতুন, ফাইল নামানো, মোছা সইয়ে ([[PersonalData]])।
 *
 * ⛔ একটাই চাবি crm.privacy.manage — এই কাজ সবার নয়। গ্রাহক দেখার শাখার হতে হবে (শাখাপিছু আলাদা গ্রাহক)।
 * ⓘ ঘরের পাহারা ([[FieldGuard]]) এখানে ইচ্ছাকৃতভাবে খাটে না — রপ্তানি মানুষটার নিজের তথ্য, তাঁরই অনুরোধে (রিভিউ abos-64, ২৬)।
 */
final class PersonalDataController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly PersonalData $data,
        private readonly ApprovalEngine $approvals,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.privacy.manage')];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নম্বর), ধরন আর অবস্থা প্যানেলে (গোনাসহ), সাজানো
        $base = fn () => DataRequest::query()
            ->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('request_no', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('kind', __('crm::privacy.kind'), 'kind', (array) __('crm::privacy.kinds')),
            Columns::is('status', __('crm::privacy.status_label'), 'status', (array) __('crm::privacy.status')),
        ]);
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);
        $requests = ListSort::apply($query, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']])
            ->paginate(PerPage::of())->withQueryString();
        $names = Customer::query()->withoutGlobalScopes()->whereIn('id', $requests->getCollection()->pluck('customer_id'))->get()
            ->mapWithKeys(fn (Customer $c) => [(int) $c->id => $c->drillLabel()]);

        return view('crm::privacy.index', [
            'menu' => $this->menu->forUser($request->user()),
            'requests' => $requests,
            'filters' => Panel::of($filters, $base, $request),
            'names' => $names,
            'customers' => Customer::query()->inViewedBranch()->orderBy('name_en')->limit(1000)->get()
                ->mapWithKeys(fn (Customer $c) => [(int) $c->id => $c->drillLabel()]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(['export', 'erase'])],
            'asked_via' => ['required', Rule::in(PersonalData::VIAS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $customer = Customer::query()->inViewedBranch()->find((int) $data['customer_id']);
        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => __('crm::privacy.not_yours')]);
        }
        $record = $this->data->open($customer, $data['kind'], $data['asked_via'], $data['note'] ?? null, (int) $request->user()->id);

        return redirect()->route('crm.privacy.show', $record->id)->with('saved', __('crm::privacy.opened'));
    }

    public function show(Request $request, int $id): View
    {
        $record = DataRequest::query()->findOrFail($id);

        return view('crm::privacy.show', [
            'menu' => $this->menu->forUser($request->user()),
            'record' => $record,
            'customer' => Customer::query()->withoutGlobalScopes()->find($record->customer_id)?->drillLabel(),
            'approval' => $this->approvals->latestFor($record, PersonalData::ACTION),
        ]);
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $record = DataRequest::query()->findOrFail($id);
        abort_unless($record->kind === 'export', 404);
        $out = $this->data->export($record, (int) $request->user()->id);

        return response()->streamDownload(function () use ($out): void {
            echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }, $record->request_no.'.json', ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public function erase(Request $request, int $id): RedirectResponse
    {
        $record = DataRequest::query()->findOrFail($id);
        try {
            $after = $this->data->submitErase($record, (int) $request->user()->id);
        } catch (LogicException) {
            throw ValidationException::withMessages(['erase' => __('crm::privacy.not_open')]);
        }

        return back()->with('saved', $after->status === 'done' ? __('crm::privacy.erased_now') : __('crm::privacy.sent_for_signature'));
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $record = DataRequest::query()->findOrFail($id);
        abort_unless(in_array($record->status, ['open', 'waiting'], true), 404);
        $pending = $this->approvals->latestFor($record, PersonalData::ACTION);
        if ($pending !== null && $pending->status === Approval::PENDING) {
            try {
                $this->approvals->cancel($pending, $request->user());
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['erase' => __('crm::privacy.only_asker_withdraws')]);
            }
        }
        $record->forceFill(['status' => 'cancelled'])->save();

        return back()->with('saved', __('crm::privacy.cancelled'));
    }
}

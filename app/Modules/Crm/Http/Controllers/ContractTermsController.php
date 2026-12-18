<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\ContractSla;
use App\Modules\Crm\Models\ContractTerm;
use App\Modules\Crm\Services\ServiceContracts;
use App\Modules\Crm\Services\TicketDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * সেবা-চুক্তির CRM শর্ত — অগ্রাধিকার ধরে ঘণ্টা, অভিযোগের সীমা, CRM-এ কে দেখেন ([[ServiceContracts]])।
 *
 * ⛔ চুক্তি নিজে Service-এর খাতায়; এখানে কেবল CRM-এর শর্ত (CO, ১৭ ডিসেম্বর ২০২৬: Service-এর পাতায় হাত নয়)।
 * ⛔ চুক্তি খোঁজা [[CustomerServiceContracts::one()]] দিয়ে — Service-এর শাখার দেয়ালের ভেতরে; Service বন্ধ থাকলে ৪০৪।
 * চাবি: crm.contract.manage।
 */
class ContractTermsController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ServiceContracts $contracts,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.contract.manage')];
    }

    public function edit(Request $request, int $contract): View
    {
        $found = $this->contracts->one($contract) ?? abort(404);

        return view('crm::contract.terms', [
            'menu' => $this->menu->forUser($request->user()),
            'contract' => $found,
            'terms' => ContractTerm::query()->where('contract_id', $contract)->first(),
            'hours' => ContractSla::query()->where('contract_id', $contract)->get()->keyBy('priority'),
            'people' => $this->people(),
        ]);
    }

    public function update(Request $request, int $contract): RedirectResponse
    {
        $this->contracts->one($contract) ?? abort(404);
        $data = $request->validate([
            'tickets_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'owner_user_id' => ['nullable', 'integer'],
            'hours' => ['array'],
            'hours.*.first' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'hours.*.resolve' => ['nullable', 'integer', 'min:1', 'max:8760'],
        ]);
        $owner = isset($data['owner_user_id']) ? (int) $data['owner_user_id'] : null;
        if ($owner !== null && ! $this->people()->has($owner)) {
            throw ValidationException::withMessages(['owner_user_id' => __('crm::desk.cannot_take')]);
        }

        try {
            DB::transaction(function () use ($contract, $data, $owner) {
                $this->contracts->setTerms($contract, [
                    'tickets_limit' => isset($data['tickets_limit']) ? (int) $data['tickets_limit'] : null,
                    'owner_user_id' => $owner,
                ]);
                foreach (TicketDesk::PRIORITIES as $priority) {
                    $first = $data['hours'][$priority]['first'] ?? null;
                    $resolve = $data['hours'][$priority]['resolve'] ?? null;
                    if ($first === null && $resolve === null) {
                        $this->contracts->clearHours($contract, $priority);
                    } else {
                        $this->contracts->setHours($contract, [$priority => [(int) $first, (int) $resolve]]);
                    }
                }
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['hours' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::desk.terms_saved'));
    }

    private function people()
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->can('crm.ticket.view'))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name]);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Actor;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Service\Models\Loaner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** ⭐ S6 — লোনার যন্ত্রের তালিকা ([[JobLogistics]]) */
class LoanerController extends Controller implements HasMiddleware
{
    use AuthorizesResource;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return static::resourcePermissions(Loaner::class, 'loaner');
    }

    public function index(Request $request): View
    {
        $loaners = Loaner::query()->inViewedBranch()->with(['branch', 'issues' => fn ($q) => $q->whereNull('returned_at')->with('job')])
            ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('service::field.status'), 'status', 'service::field.loaner_is.']], branch: 'branch_id', by: 'created_by'))
            ->orderByRaw("case status when 'out' then 0 when 'available' then 1 else 2 end")->orderBy('name')->get();

        return view('service::loaner.index', ['menu' => $this->menu->forUser($request->user()), 'loaners' => $loaners]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Loaner(['status' => Loaner::AVAILABLE]));
    }

    public function store(Request $request): RedirectResponse
    {
        Loaner::query()->create([...$this->validated($request, null), 'status' => Loaner::AVAILABLE, 'created_by' => Actor::userId()]);

        return redirect()->route('service.loaner.index')->with('saved', __('service::message.loaner_saved'));
    }

    public function edit(Request $request, Loaner $loaner): View
    {
        return $this->form($request, $loaner);
    }

    public function update(Request $request, Loaner $loaner): RedirectResponse
    {
        $loaner->update($this->validated($request, $loaner));

        return redirect()->route('service.loaner.index')->with('saved', __('service::message.loaner_saved'));
    }

    private function form(Request $request, Loaner $loaner): View
    {
        return view('service::loaner.form', [
            'menu' => $this->menu->forUser($request->user()),
            'loaner' => $loaner,
            'branches' => Branch::query()->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Loaner $loaner): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'imei' => ['nullable', 'string', 'max:40'],
            'branch_id' => ['nullable', 'integer', Rule::in(Branch::query()->pluck('id')->all())],
            'condition_note' => ['nullable', 'string', 'max:300'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // ⓘ বাইরে থাকা যন্ত্রের অবস্থা হাতে বদলানো যায় না — ফেরত নিলে নিজে বদলায়
            'retired' => ['nullable', 'boolean'],
        ]);

        $status = $loaner?->status ?? Loaner::AVAILABLE;
        if ($status !== Loaner::OUT) {
            $status = $request->boolean('retired') ? Loaner::RETIRED : Loaner::AVAILABLE;
        }
        unset($data['retired']);

        return [...$data, 'deposit_amount' => $data['deposit_amount'] ?? '0', 'status' => $status];
    }
}

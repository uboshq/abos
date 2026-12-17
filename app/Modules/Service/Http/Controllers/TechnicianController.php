<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Actor;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ টেকনিশিয়ান — কে কোন কাজে দক্ষ, কোন বেঞ্চে, কার হাতে কত খোলা কাজ (S3, অংশ ৫)।
 * ⓘ মাপকাঠি (প্রথমবারেই সারানো, ফেরত আসা, গড় সময়, আয়) আর কমিশন আসবে রিপোর্ট আর বিলের সাথে (S4–S5)।
 */
class TechnicianController extends Controller implements HasMiddleware
{
    use AuthorizesResource;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return static::resourcePermissions(Technician::class, 'technician');
    }

    public function index(Request $request): View
    {
        $technicians = Technician::query()->inViewedBranch()->with(['user', 'branch'])
            ->withCount(['jobs as open_jobs' => fn ($q) => $q->whereIn('status', JobCard::OPEN_STATES)])
            ->withSum(['jobs as minutes' => fn ($q) => $q->where('received_at', '>=', now()->subDays(30))], 'work_minutes')
            ->orderByDesc('is_active')->orderBy('id')->get();

        return view('service::technician.index', [
            'menu' => $this->menu->forUser($request->user()),
            'technicians' => $technicians,
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Technician(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        Technician::query()->create([...$data, 'created_by' => Actor::userId()]);

        return redirect()->route('service.technician.index')->with('saved', __('service::message.technician_saved'));
    }

    public function edit(Request $request, Technician $technician): View
    {
        return $this->form($request, $technician);
    }

    public function update(Request $request, Technician $technician): RedirectResponse
    {
        $technician->update($this->validated($request, $technician));

        return redirect()->route('service.technician.index')->with('saved', __('service::message.technician_saved'));
    }

    private function form(Request $request, Technician $technician): View
    {
        return view('service::technician.form', [
            'menu' => $this->menu->forUser($request->user()),
            'technician' => $technician,
            'users' => User::query()->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'branches' => Branch::query()->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Technician $technician): array
    {
        $users = User::query()->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))->pluck('id')->all();
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in($users),
                Rule::unique('svc_technicians', 'user_id')->where('company_id', \App\Core\Support\CompanyContext::id())->ignore($technician?->id)],
            'branch_id' => ['nullable', 'integer', Rule::in(Branch::query()->pluck('id')->all())],
            'skills' => ['nullable', 'array'],
            'skills.*' => [Rule::in(Technician::SKILLS)],
            'bench' => ['nullable', 'string', 'max:40'],
            'is_active' => ['nullable', 'boolean'],
            'off_until' => ['nullable', 'date'], // ⭐ ফাঁক ৬০
        ]);

        return [...$data, 'skills' => array_values($data['skills'] ?? []), 'is_active' => $request->boolean('is_active')];
    }
}

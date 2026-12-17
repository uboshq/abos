<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\ShiftNote;
use App\Modules\Service\Models\Technician;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৪ — শিফট শেষের হস্তান্তর নোট (ServiceTitan / Zoho FSM-এর "shift handover")।
 *   ⓘ লেখার সময় লেখকের হাতের খোলা কাজগুলো নিজে থেকে জোড়া হয়; যাঁর জন্য লেখা তিনি (কারও নামে না হলে
 *   লেখক ছাড়া যে কেউ) "পড়েছি" দেন। তালিকা দেখা শাখার।
 */
final class ShiftNoteController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:viewAny,'.JobCard::class)];
    }

    public function index(Request $request): View
    {
        $notes = ViewedBranch::narrow(ShiftNote::query(), 'svc_shift_notes.branch_id')->with(['writer', 'receiver', 'reader'])
            ->latest('id')->paginate(30);
        $jobIds = $notes->getCollection()->flatMap(fn (ShiftNote $n) => (array) $n->job_ids)->unique()->all();

        return view('service::shift.index', [
            'menu' => $this->menu->forUser($request->user()),
            'notes' => $notes,
            'jobs' => JobCard::query()->whereKey($jobIds)->get(['id', 'document_no', 'status'])->keyBy('id'),
            'mine' => $this->openJobs((int) $request->user()->id)->count(),
            'people' => $this->people(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:1000'],
            'to_user_id' => ['nullable', 'integer', Rule::in(array_keys($this->people()))],
        ]);
        $me = (int) $request->user()->id;
        if ((int) ($data['to_user_id'] ?? 0) === $me) {
            throw ValidationException::withMessages(['to_user_id' => __('service::validation.shift_note_self')]);
        }
        ShiftNote::query()->create([
            'branch_id' => CompanyContext::branchId() ?? $request->user()->current_branch_id,
            'note' => trim($data['note']), 'to_user_id' => $data['to_user_id'] ?? null,
            'job_ids' => $this->openJobs($me)->pluck('id')->map(fn ($id) => (int) $id)->values()->all() ?: null,
            'created_by' => $me,
        ]);

        return redirect()->route('service.shift.index')->with('saved', __('service::message.shift_note_saved'));
    }

    public function read(Request $request, ShiftNote $note): RedirectResponse
    {
        DB::transaction(function () use ($note, $request): void {
            $locked = ShiftNote::query()->lockForUpdate()->findOrFail($note->id);
            if (! $locked->readableBy((int) $request->user()->id)) {
                throw ValidationException::withMessages(['note' => __('service::validation.shift_note_not_yours')]);
            }
            $locked->forceFill(['read_at' => now(), 'read_by' => $request->user()->id])->save();
        });

        return redirect()->route('service.shift.index')->with('saved', __('service::message.shift_note_read'));
    }

    /** @return \Illuminate\Support\Collection<int, JobCard> লেখকের হাতের খোলা কাজ */
    private function openJobs(int $userId): \Illuminate\Support\Collection
    {
        $techIds = Technician::query()->where('user_id', $userId)->pluck('id');

        return $techIds->isEmpty() ? collect() : JobCard::query()->whereIn('technician_id', $techIds)
            ->whereIn('status', JobCard::BOARD)->orderBy('id')->limit(100)->get(['id']);
    }

    /** @return array<int, string> সক্রিয় টেকনিশিয়ানরা — নোট কার জন্য */
    private function people(): array
    {
        return Technician::query()->with('user')->where('is_active', true)->get()
            ->filter(fn (Technician $t) => $t->user_id !== null)
            ->mapWithKeys(fn (Technician $t) => [(int) $t->user_id => $t->name()])->all();
    }
}

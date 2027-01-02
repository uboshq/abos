<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\ShiftNote;
use App\Modules\Service\Models\Technician;
use Illuminate\Database\Eloquent\Builder;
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
        $term = trim(PhoneInput::text($request, 'q', ''));
        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'created_at'),
            (new ChoiceFacet('state', (string) __('service::field.status'), [
                'unread' => ['label' => (string) __('service::field.shift_unread'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->whereNull('read_at')],
                'read' => ['label' => (string) __('service::field.shift_read'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->whereNotNull('read_at')],
            ]))->look('amber', '●'),
        ]);
        $list = ShiftNote::query()->inViewedBranch()->when($term !== '', fn ($q) => $q->where('note', 'like', '%'.$term.'%'));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, branch: 'branch_id', by: 'created_by'));
        $filters->apply($list, $request);
        $notes = $list->with(['writer', 'receiver', 'reader'])->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->latest('id')->paginate(30)->withQueryString();
        $jobIds = $notes->getCollection()->flatMap(fn (ShiftNote $n) => (array) $n->job_ids)->unique()->all();

        return view('service::shift.index', [
            'menu' => $this->menu->forUser($request->user()),
            'notes' => $notes,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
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
            $locked = ShiftNote::acrossBranches()->inViewedBranch()->lockForUpdate()->findOrFail($note->id); // ⓘ দেখা শাখার নোটই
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

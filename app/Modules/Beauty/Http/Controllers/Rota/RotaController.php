<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Rota;

use App\Core\Engines\Rota\RotaEngine;
use App\Core\Engines\Rota\RotaRefused;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি রোস্টার — শাখার সপ্তাহের ছক ([[RotaEngine]] ছাড়া কিছু লেখে না): শিফট বসানো/বদল/তোলা, বিরতি, অন্য শাখায় বদলি
 *   (শাখা বেছে শিফট), আগের সপ্তাহ নকল; ছুটি HR থেকে দেখায়।
 */
final class RotaController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly RotaEngine $rota) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:beauty.rota.view', only: ['index']),
            new Middleware('can:beauty.rota.manage', only: ['save', 'remove', 'copy']),
        ];
    }

    public function index(Request $request): View
    {
        $branchId = (int) CompanyContext::branchId();
        $monday = $this->monday($request);
        $pick = $request->integer('professional_id') ?: null;
        $day = PhoneInput::text($request, 'date', '');

        $grid = $this->rota->week($branchId, $monday);
        // ⭐ ছাঁকনির বার (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬) — সপ্তাহ (আগের `week` চাবি) আর ঘরের ধরন; ছক নিজেই হিসাব, তাই গোনা ছাড়া প্যানেল
        $kinds = ['shift' => __('beauty::rota.f.has_shift'), 'leave' => __('beauty::rota.leave'), 'elsewhere' => __('beauty::rota.elsewhere'), 'off' => __('beauty::rota.off')];
        $has = is_string($request->query('has')) && isset($kinds[$request->query('has')]) ? PhoneInput::text($request, 'has') : null;
        if ($has !== null) {
            $grid['people'] = array_values(array_filter($grid['people'], fn (array $p) => collect($p['cells'])->contains(fn ($c) => $c['kind'] === $has)));
        }

        return view('beauty::rota.index', ['menu' => $this->menu->forUser($request->user()), 'monday' => $monday,
            'grid' => $grid, 'branchId' => $branchId,
            'filters' => \App\Core\ListFilter\Facets::panel([
                \App\Core\ListFilter\Facets::day('week', __('beauty::rota.f.week'), $monday->toDateString()),
                \App\Core\ListFilter\Facets::pick('has', __('beauty::rota.f.has'), $kinds),
            ], $request),
            'branches' => \App\Models\Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all(),
            'professionals' => Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'pick' => $pick, 'day' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? $day : $monday->toDateString()]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'professional_id' => ['required', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('company_id', CompanyContext::id())],
            'date' => ['required', 'date_format:Y-m-d'],
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i'],
            'breaks' => ['nullable', 'string', 'max:200'],
        ]);
        $breaks = [];
        foreach (preg_split('/[,;\r\n]+/', (string) ($data['breaks'] ?? '')) ?: [] as $part) {
            if (trim($part) === '') {
                continue;
            }
            if (preg_match('/^\s*(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})\s*$/', $part, $m) !== 1) {
                throw ValidationException::withMessages(['breaks' => __('beauty::rota.v.bad_break', ['break' => trim($part)])]);
            }
            $breaks[] = [str_pad($m[1], 5, '0', STR_PAD_LEFT), str_pad($m[2], 5, '0', STR_PAD_LEFT)];
        }
        $this->engine(fn () => $this->rota->put((int) $data['professional_id'], (int) $data['branch_id'], $data['date'], $data['start'], $data['end'], $breaks, $request->user()?->id));

        return $this->back($data['date'], 'saved');
    }

    public function remove(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'professional_id' => ['required', 'integer'], 'branch_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $this->engine(fn () => $this->rota->remove((int) $data['professional_id'], (int) $data['branch_id'], $data['date']));

        return $this->back($data['date'], 'removed');
    }

    public function copy(Request $request): RedirectResponse
    {
        $to = $this->monday($request);
        $done = $this->engine(fn () => $this->rota->copyWeek((int) CompanyContext::branchId(), $to->subWeek(), $to, $request->user()?->id));

        return redirect()->route('beauty.rota.index', ['week' => $to->toDateString()])->with('saved', __('beauty::rota.m.copied', ['n' => $done['copied'], 'skipped' => $done['skipped']]));
    }

    private function monday(Request $request): CarbonImmutable
    {
        $w = PhoneInput::day($request->input('week'));

        return ($w !== null ? CarbonImmutable::parse($w) : CarbonImmutable::today())->startOfWeek();
    }

    private function back(string $date, string $message): RedirectResponse
    {
        return redirect()->route('beauty.rota.index', ['week' => CarbonImmutable::parse($date)->startOfWeek()->toDateString()])->with('saved', __('beauty::rota.m.'.$message));
    }

    /** রোস্টার ইঞ্জিনের "না" — কারণের কোড বিউটির ভাষায় */
    private function engine(callable $call): mixed
    {
        try {
            return $call();
        } catch (RotaRefused $e) {
            throw ValidationException::withMessages(['start' => __('beauty::rota.v.'.$e->reason, $e->params)]);
        }
    }
}

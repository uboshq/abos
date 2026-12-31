<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\Company;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Sales\Models\CardTerminal;
use App\Modules\Sales\Services\CardTerminalService;
use App\Modules\Sales\Support\CardTerminalDrivers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ ব্যাংকের কার্ড মেশিন (ECR) — কোন মেশিন কোন ব্যাংকে, হাতে লেখা না জোড়া (মালিক, ৩১ ডিসেম্বর ২০২৬; নিয়ম [[CardTerminalService]])।
 *
 * ⛔ মেশিনের গোপন চাবি বানানোর পরে একবারই দেখা যায় (ফ্ল্যাশ); তালিকা বা বদলের পাতায় কখনো নয়।
 */
final class CardMachineController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly CardTerminalService $machines) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.settings.manage')];
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = fn () => CardTerminal::query()->with('paymentMethod')
            ->when($q !== '', function (Builder $w) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn (Builder $any) => $any->where('name', 'like', $like)->orWhere('terminal_ref', 'like', $like)
                    ->orWhereHas('paymentMethod', fn (Builder $m) => $m->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)));
            });

        $filters = Columns::set([
            (new ChoiceFacet('state', __('pos::card_machine.state'), [
                'on' => ['label' => __('pos::card_machine.on'), 'tone' => 'success', 'apply' => fn (Builder $w) => $w->where('is_active', true)],
                'off' => ['label' => __('pos::card_machine.off'), 'apply' => fn (Builder $w) => $w->where('is_active', false)],
            ]))->look('teal', '●'),
            (new ChoiceFacet('driver', __('pos::card_machine.driver'), collect(app(CardTerminalDrivers::class)->keys())->mapWithKeys(fn (string $d): array => [
                $d => ['label' => __('pos::card_machine.driver_'.$d), 'apply' => fn (Builder $w) => $w->where('driver', $d)],
            ])->all()))->look('blue', '⇄'),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', by: 'created_by'));
        $filters->apply($query, $request);
        ListSort::apply($query, $request, ['name_az' => ['name', 'asc'], 'newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']]);

        return view('pos::card-machines', [
            'menu' => $this->menu->forUser($request->user()),
            'machines' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, $list, $request),
            'methods' => $this->methods(),
            'drivers' => app(CardTerminalDrivers::class)->keys(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saved($this->machines->save($request->only(['name', 'payment_method_id', 'driver', 'terminal_ref'])));
    }

    public function edit(Request $request, CardTerminal $machine): View
    {
        return view('pos::card-machine-edit', [
            'menu' => $this->menu->forUser($request->user()),
            'machine' => $machine->load('paymentMethod'),
            'methods' => $this->methods(),
            'drivers' => app(CardTerminalDrivers::class)->keys(),
            'used' => $this->machines->used($machine),
            'doors' => $this->doors($machine),
        ]);
    }

    public function update(Request $request, CardTerminal $machine): RedirectResponse
    {
        return $this->saved($this->machines->save([
            'name' => $request->input('name', $machine->name),
            'payment_method_id' => $request->input('payment_method_id', $machine->payment_method_id),
            'driver' => $request->input('driver', $machine->driver),
            'terminal_ref' => $request->input('terminal_ref', $machine->terminal_ref),
            'new_secret' => $request->boolean('new_secret'),
        ], $machine));
    }

    public function toggle(CardTerminal $machine): RedirectResponse
    {
        $this->machines->toggle($machine);

        return back()->with('saved', __('pos::card_machine.saved'));
    }

    /** @param array{terminal: CardTerminal, secret: ?string} $result */
    private function saved(array $result): RedirectResponse
    {
        // ⛔ চাবি একবারই — বদলের পাতায়, যেখানে মেশিনের ঠিকানাও আছে
        if ($result['secret'] !== null) {
            return redirect()->route('pos.card_machines.edit', $result['terminal'])
                ->with('saved', __('pos::card_machine.saved'))->with('card_machine_secret', $result['secret']);
        }

        return redirect()->route('pos.card_machines')->with('saved', __('pos::card_machine.saved'));
    }

    /** @return Collection<int, PaymentMethod> */
    private function methods(): Collection
    {
        return PaymentMethod::query()->active()->with('account')->orderBy('code')->get()
            ->filter(fn (PaymentMethod $m): bool => EmiPlanService::takesEmi($m))->values();
    }

    /** @return array{next: string, result: string}|null মেশিন (বা সংযোগ-প্রোগ্রাম) যে দুই ঠিকানায় কথা বলে */
    private function doors(CardTerminal $machine): ?array
    {
        if ($machine->driver !== CardTerminalDrivers::SIGNED_CALLBACK) {
            return null;
        }
        $where = ['company' => (string) Company::query()->whereKey(CompanyContext::id())->value('public_id'), 'terminal' => (string) $machine->public_id];

        return ['next' => route('api.sales.api.card-terminals.next', $where), 'result' => route('api.sales.api.card-terminals.result', $where)];
    }
}

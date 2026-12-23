<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Plans;

use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Models\AuditTrail;
use App\Models\Branch;
use App\Modules\Beauty\Models\Service;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Tax;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ প্যাকেজ আর সদস্যপদের পাতার ভাগ করা অংশ — শাখা, ভ্যাট, সেবা আর পণ্যের তালিকা, বদলের ইতিহাস ([[PackagePlanController]],
 *   [[MembershipPlanController]])।
 */
trait PlanPages
{
    /** @return array<int, string> */
    protected function branchOptions(): array
    {
        return Branch::query()->where('company_id', CompanyContext::id())->orderBy('name_en')->get()
            ->mapWithKeys(fn ($b) => [(int) $b->id => $b->name()])->all();
    }

    /** @return \Illuminate\Support\Collection<int, Branch> ছাঁকনির শাখা */
    protected function branchModels(): \Illuminate\Support\Collection
    {
        return Branch::query()->where('company_id', CompanyContext::id())->orderBy('name_en')->get();
    }

    /** @return array<int, string> */
    protected function taxOptions(): array
    {
        return Tax::query()->where('kind', 'vat')->orderBy('rate')->get()
            ->mapWithKeys(fn ($t) => [(int) $t->id => $t->name_en.' · '.rtrim(rtrim(bcadd((string) $t->rate, '0', 4), '0'), '.').'%'])->all();
    }

    /** @return array<int, array{name: string, price: string}> সক্রিয় সেবা — সারির ঘরে আর মূল্যমানের প্রস্তাবে */
    protected function serviceOptions(): array
    {
        return Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'name_en', 'price'])
            ->mapWithKeys(fn ($s) => [(int) $s->id => ['name' => (string) $s->name_en, 'price' => bcadd((string) ($s->price ?? '0'), '0', 2)]])->all();
    }

    /** @return array<int, array{name: string, price: string}> বিক্রির পণ্য (সেবা-পণ্য বাদ), বড়জোর হাজারটা */
    protected function productOptions(): array
    {
        return Product::query()->active()->where('is_service', false)->orderBy('name_en')->limit(1000)->get()
            ->mapWithKeys(fn ($p) => [(int) $p->id => ['name' => $p->name(), 'price' => bcadd((string) ($p->sale_price ?? '0'), '0', 2)]])->all();
    }

    /**
     * শাখার বাছাই — কোম্পানির শাখাই; খালি = সব শাখা।
     *
     * @return list<int>|null
     */
    protected function chosenBranches(Request $request): ?array
    {
        $request->validate([
            'branches' => ['nullable', 'array', 'max:200'],
            'branches.*' => ['integer', Rule::in(array_keys($this->branchOptions()))],
        ]);
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('branches', []))));

        return $ids === [] ? null : $ids;
    }

    /** টাকার ঘর — bcmath-এ চার দশমিক; খালি হলে `$empty` */
    protected function money(mixed $raw, string $field, bool $positive = false, string $empty = '0.0000'): string
    {
        $raw = trim((string) ($raw ?? ''));
        if ($raw === '') {
            return $empty;
        }
        if (! is_numeric($raw) || bccomp($raw, '0', 4) < 0 || ($positive && bccomp($raw, '0', 4) <= 0) || bccomp($raw, '99999999', 4) > 0) {
            throw ValidationException::withMessages([$field => __('beauty::plan.bad_money')]);
        }

        return bcadd($raw, '0', 4);
    }

    /** শতাংশ — ০ থেকে ১০০, দুই দশমিক; শূন্য হলে null */
    protected function percent(mixed $raw, string $field): ?string
    {
        $raw = trim((string) ($raw ?? ''));
        if ($raw === '') {
            return null;
        }
        if (! is_numeric($raw) || bccomp($raw, '0', 4) < 0 || bccomp($raw, '100', 4) > 0) {
            throw ValidationException::withMessages([$field => __('beauty::plan.bad_percent')]);
        }

        return bccomp($raw, '0', 4) === 0 ? null : bcadd($raw, '0', 2);
    }

    /**
     * রেকর্ডের বদলের খাতা — কবে, কে, কী (আগে → পরে), নতুনটা আগে।
     *
     * @return LengthAwarePaginator<int, AuditTrail>
     */
    protected function trail(Model $record, ?Request $request = null): LengthAwarePaginator
    {
        // ⓘ ইতিহাসও তালিকা — কাজের ধরনে ছাঁকা, ঘরের নামে খোঁজা, পুরনো/নতুন আগে (CO ২০ ডিসেম্বর ২০২৬)
        $request ??= request();
        $action = PhoneInput::text($request, 'action', '');
        $term = trim(PhoneInput::text($request, 'q', ''));

        return AuditTrail::query()->forRecord($record::class, (int) $record->getKey())->with(['user:id,name', 'changes'])
            ->when(in_array($action, self::TRAIL_ACTIONS, true), fn ($q) => $q->where('action', $action))
            ->when($term !== '', fn ($q) => $q->whereHas('changes', fn ($c) => $c->where('field', 'like', '%'.mb_substr($term, 0, 60).'%')))
            ->when($request->query('sort') === 'oldest', fn ($q) => $q->oldest('id'), fn ($q) => $q->latest('id'))
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();
    }

    /** @var list<string> ইতিহাসের ছাঁকনির কাজগুলো */
    protected const TRAIL_ACTIONS = ['created', 'updated', 'deleted'];

    /** @return array<string, mixed> ইতিহাসের পাতার ছাঁকনি আর সাজানো */
    protected function trailFilters(Request $request): array
    {
        return [
            'filters' => \App\Core\ListFilter\Facets::panel([
                \App\Core\ListFilter\Facets::pick('action', __('beauty::plan.history_action'),
                    collect(self::TRAIL_ACTIONS)->mapWithKeys(fn ($a) => [$a => __('beauty::plan.actions.'.$a)])->all()),
            ], $request),
            'sortOptions' => ['latest' => __('beauty::plan.sort.latest'), 'oldest' => __('beauty::plan.sort.oldest')],
            'q' => trim(PhoneInput::text($request, 'q', '')),
        ];
    }

    /** ⓘ একই নামের পরিকল্পনা — কপির নাম "(কপি)" যোগে, ১২০ অক্ষরের ভেতরে */
    protected function copyName(?string $name): ?string
    {
        return $name === null ? null : mb_substr($name, 0, 110).' '.__('beauty::plan.copy_suffix');
    }
}

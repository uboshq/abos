<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Engines\Pricing\PricingEngine;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Beauty digital (D1) — what a brand shows online: its branches, the services a buyer may book online with today's price,
 * and the professionals who show online. Reads only; free times and the booking itself come from the one booking engine
 * (App\Core\Booking), never from here.
 *
 * Price: always [[PricingEngine::servicePrice()]] (the most specific valid row wins there).
 */
final class BookingCatalog
{
    /** @return Collection<int, array{profile: BranchProfile, branch: Branch}> */
    public function branches(Brand $brand): Collection
    {
        $profiles = BranchProfile::query()->where('brand_id', $brand->id)->get()->keyBy('branch_id');
        $branches = Branch::query()->whereIn('id', $profiles->keys()->all())->orderBy('name_en')->get();

        return $branches->map(fn (Branch $b) => ['profile' => $profiles->get($b->id), 'branch' => $b])->values();
    }

    /** The brand's branch by its public id, or null (another brand's branch is not this brand's) */
    public function branch(Brand $brand, string $publicId): ?array
    {
        return $this->branches($brand)->first(fn (array $row) => (string) $row['branch']->public_id === $publicId);
    }

    /**
     * @return Collection<int, array{service: Service, price: string, category: ?string, request_only: bool}>
     */
    public function services(Brand $brand, int $branchId): Collection
    {
        $services = Service::query()->where('active', true)->where('online_bookable', true)->orderBy('name_en')->get();
        $prices = $this->prices($brand, $branchId, $services->pluck('id')->all());
        $categories = ServiceCategory::query()->whereIn('id', $services->pluck('category_id')->filter()->unique()->all())->get()->keyBy('id');

        return $services->map(fn (Service $s) => [
            'service' => $s,
            'price' => $prices[(int) $s->id],
            'category' => $s->category_id !== null ? $this->label($categories->get($s->category_id)) : null,
            // owner decision 19 Dec (via CO): a clinical service comes in online only as a request — staff confirm it
            'request_only' => (bool) $s->clinical,
        ])->values();
    }

    /** @return Collection<int, Professional> online-visible, active, working at this branch today (home branch or a current transfer) */
    public function professionals(int $branchId): Collection
    {
        $today = now()->toDateString();
        $moved = DB::table('bw_professional_branches')->where('company_id', CompanyContext::id())->where('branch_id', $branchId)
            ->where(fn ($q) => $q->whereNull('from')->orWhere('from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('to')->orWhere('to', '>=', $today))
            ->pluck('professional_id')->all();

        return Professional::query()->where('active', true)->where('online_visible', true)
            ->where(fn ($q) => $q->where('home_branch_id', $branchId)->orWhereIn('id', $moved))
            ->orderBy('display_name')->get();
    }

    /**
     * @param  list<int>  $serviceIds
     * @return array<int, string>
     */
    public function prices(Brand $brand, int $branchId, array $serviceIds): array
    {
        // owner rule (design 6): every price from the one Core pricing engine, never read from the tables here
        $engine = app(PricingEngine::class);
        $out = [];

        foreach ($serviceIds as $id) {
            $out[(int) $id] = $engine->servicePrice((int) $id, null, (int) $brand->id, $branchId);
        }

        return $out;
    }

    private function label(?ServiceCategory $c): ?string
    {
        if ($c === null) {
            return null;
        }

        return app()->getLocale() === 'bn' && filled($c->name_bn) ? (string) $c->name_bn : (string) $c->name_en;
    }
}

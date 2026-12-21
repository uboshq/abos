<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Supplier\Models\Supplier;
use Carbon\CarbonImmutable;

/**
 * What one demo:business run knows while it goes: the file, the company and its user, and the rows already made or found,
 * by the file's own codes - so a story row says "P-PARA" and the step gets the product.
 * Counts and notes are what the command prints at the end.
 */
final class DemoRun
{
    /** @var array<string, Branch> */
    public array $branches = [];

    /** @var array<string, Warehouse> branch code => its store */
    public array $warehouses = [];

    /** @var array<string, Product> */
    public array $products = [];

    /** @var array<string, Customer> */
    public array $customers = [];

    /** @var array<string, Supplier> */
    public array $suppliers = [];

    /** The shop's second person (accounts) - confirms what its first person proposed ([[DemoSecondHand]]). */
    public ?User $checker = null;

    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $notes = [];

    public function __construct(
        public readonly BusinessFile $file,
        public readonly Company $company,
        public readonly User $user,
    ) {}

    public function count(string $what, int $by = 1): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + $by;
    }

    public function note(string $note): void
    {
        $this->notes[] = $note;
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return $this->counts;
    }

    /** @return list<string> */
    public function notes(): array
    {
        return $this->notes;
    }

    /** The story's day as a date, at a fixed hour so a day's papers sort the way the file lists them. */
    public function day(int $offset, int $order = 0): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays($offset)->setTime(10, 0)->addMinutes($order);
    }

    /** The branch a story row happens in - its own, or the main (first) one. */
    public function branch(?string $code): Branch
    {
        return $this->branches[$code ?? $this->file->branches()[0]['code']];
    }

    public function warehouse(?string $branchCode): Warehouse
    {
        return $this->warehouses[$branchCode ?? $this->file->branches()[0]['code']];
    }

    /** The marker written on every paper a story row makes - how a second run knows the row is done. */
    public function mark(int $index): string
    {
        return 'demo:'.$this->file->kind.':'.$index;
    }
}

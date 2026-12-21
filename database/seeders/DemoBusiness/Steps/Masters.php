<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness\Steps;

use Database\Seeders\DemoBusiness\DemoRun;
use App\Models\Branch;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Services\EmployeeService;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Services\WarehouseService;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\Department;
use App\Modules\MasterData\Models\Designation;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Sales\Demo\WalkInCustomer;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\SupplierService;
use Illuminate\Validation\ValidationException;

/**
 * The shop's lists, through the same services as their screens: a store per branch, categories, brands, products, customers
 * (with their opening dues), suppliers (with theirs) and employees. Each row is found by its code first.
 */
final class Masters implements DemoStep
{
    public function __construct(
        private readonly WarehouseService $warehouses,
        private readonly ProductService $productService,
        private readonly CustomerService $customerService,
        private readonly SupplierService $supplierService,
        private readonly EmployeeService $employeeService,
    ) {}

    public function run(DemoRun $run): void
    {
        $this->stores($run);
        $categories = $this->simple($run, ProductCategory::class, 'categories');
        $brands = $this->simple($run, Brand::class, 'brands');
        $this->products($run, $categories, $brands);
        $this->walkIn();
        $this->customers($run);
        $this->suppliers($run);
        $this->employees($run);
    }

    /** One store per branch, the main branch's is the default. */
    private function stores(DemoRun $run): void
    {
        foreach ($run->file->branches() as $i => $row) {
            $branch = Branch::query()->withoutGlobalScopes()->where('company_id', $run->company->id)->where('code', $row['code'])->firstOrFail();
            $run->branches[$row['code']] = $branch;
            $code = 'WH-'.$row['code'];
            $store = Warehouse::query()->withoutGlobalScopes()->where('company_id', $run->company->id)->where('code', $code)->first();
            if ($store === null) {
                $store = $this->warehouses->create(['code' => $code, 'name_en' => $row['name_en'].' store', 'name_bn' => isset($row['name_bn']) ? $row['name_bn'].' গুদাম' : null,
                    'branch_id' => $branch->id, 'is_default' => $i === 0]);
                $run->count('stores');
            }
            $run->warehouses[$row['code']] = $store;
        }
    }

    /**
     * @param  class-string<ProductCategory|Brand>  $model
     * @return array<string, int> code => id
     */
    private function simple(DemoRun $run, string $model, string $list): array
    {
        $ids = [];
        foreach ($run->file->list($list) as $row) {
            $found = $model::query()->where('code', $row['code'])->first();
            if ($found === null) {
                $found = $model::query()->create(['code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null,
                    'is_active' => true, 'created_by' => $run->user->id]);
                $run->count($list);
            }
            $ids[$row['code']] = (int) $found->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $brands
     */
    private function products(DemoRun $run, array $categories, array $brands): void
    {
        $units = Unit::query()->pluck('id', 'code')->all();
        foreach ($run->file->products() as $row) {
            $product = Product::query()->where('code', $row['code'])->first();
            if ($product === null) {
                $unit = $units[$row['unit'] ?? 'PCS'] ?? null;
                if ($unit === null) {
                    throw ValidationException::withMessages(['unit' => "product {$row['code']}: unit {$row['unit']} is not a unit of this company"]);
                }
                $serial = $run->file->isSerial($row);
                $product = $this->productService->create(array_filter([
                    'code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null,
                    'unit_id' => $unit, 'category_id' => $categories[$row['category'] ?? ''] ?? null, 'brand_id' => $brands[$row['brand'] ?? ''] ?? null,
                    'purchase_price' => (string) $row['purchase_price'], 'sale_price' => (string) $row['sale_price'],
                    'wholesale_price' => isset($row['wholesale_price']) ? (string) $row['wholesale_price'] : null,
                    'mrp' => isset($row['mrp']) ? (string) $row['mrp'] : null,
                    'barcode' => $row['barcode'] ?? null, 'reorder_level' => isset($row['reorder_level']) ? (string) $row['reorder_level'] : null,
                    'generic_name' => $row['generic_name'] ?? null, 'strength' => $row['strength'] ?? null, 'rx_required' => $row['rx_required'] ?? null,
                    'track_batch' => (bool) ($row['batch'] ?? false),
                    'track_serial' => $serial,
                    'serial_kind' => $serial ? ($row['serial_kind'] ?? 'imei') : null,
                    'warranty_days' => $row['warranty_days'] ?? null,
                    'is_service' => $run->file->isService($row),
                ], fn ($v) => $v !== null));
                $run->count('products');
            }
            $run->products[$row['code']] = $product;
        }
    }

    private function customers(DemoRun $run): void
    {
        foreach ($run->file->customers() as $row) {
            $customer = Customer::query()->where('code', $row['code'])->first();
            if ($customer === null) {
                $customer = $this->customerService->create(array_filter([
                    'code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null, 'owner_name' => $row['owner_name'] ?? null,
                    'phone' => $row['phone'] ?? null, 'email' => $row['email'] ?? null, 'address_en' => $row['address_en'] ?? null, 'address_bn' => $row['address_bn'] ?? null,
                    'branch_id' => $run->branch($row['branch'] ?? null)->id,
                    'party_type_id' => $this->partyType($run, $row['type'] ?? null),
                    'credit_limit' => '0', 'credit_days' => (int) ($row['credit_days'] ?? 0),
                    'opening_balance' => isset($row['opening_due']) ? (string) $row['opening_due'] : null,
                    'opening_date' => isset($row['opening_due']) ? $run->file->openingDay()->toDateString() : null,
                ], fn ($v) => $v !== null));
                // a new customer is born without a limit; the limit is the file's decision, set straight as DemoSeeder does
                $run->count('customers');
            }
            // the credit terms are the file's decision, set straight as DemoSeeder does - also on a rerun after the file changed them
            $terms = ['credit_limit' => (string) ($row['credit_limit'] ?? '0'), 'credit_days' => (int) ($row['credit_days'] ?? 0)];
            if (bccomp((string) $customer->credit_limit, $terms['credit_limit'], 2) !== 0 || (int) $customer->credit_days !== $terms['credit_days']) {
                $customer->forceFill($terms)->save();
            }
            // ⓘ a customer the file gives no branch buys in every branch - company-wide, as the customer form's "-" makes it (a party
            //   belongs to one branch otherwise, and the books refuse its bill elsewhere: mgo run 1, CO 20 Dec 2026); also one an
            //   earlier run made in the main branch
            if (blank($row['branch'] ?? null) && $customer->branch_id !== null) {
                $customer = $this->customerService->update($customer, ['branch_id' => null]);
            }
            $run->customers[$row['code']] = $customer;
        }
    }

    /**
     * The counter's cash customer - the Sales module's own demo helper ([[WalkInCustomer]]), then company-wide, so every branch's
     * counter can bill it.
     */
    private function walkIn(): void
    {
        $walkIn = app(WalkInCustomer::class)->ensure();
        if ($walkIn->branch_id !== null) {
            $this->customerService->update($walkIn, ['branch_id' => null]);
        }
    }

    private function suppliers(DemoRun $run): void
    {
        foreach ($run->file->suppliers() as $row) {
            $supplier = Supplier::query()->where('code', $row['code'])->first();
            if ($supplier === null) {
                $supplier = $this->supplierService->create(array_filter([
                    'code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null, 'short_name' => $row['short_name'] ?? null,
                    'phone' => $row['phone'] ?? null, 'email' => $row['email'] ?? null, 'address_en' => $row['address_en'] ?? null, 'address_bn' => $row['address_bn'] ?? null,
                    'contact_person' => $row['contact_person'] ?? null, 'contact_phone' => $row['contact_phone'] ?? null, 'bin' => $row['bin'] ?? null,
                    'opening_balance' => isset($row['opening_due']) ? (string) $row['opening_due'] : null,
                    'opening_date' => isset($row['opening_due']) ? $run->file->openingDay()->toDateString() : null,
                ], fn ($v) => $v !== null) + [
                    // a supplier the file gives no branch serves every branch (company-wide)
                    'branch_id' => blank($row['branch'] ?? null) ? null : $run->branch($row['branch'])->id,
                ]);
                $run->count('suppliers');
            }
            if (blank($row['branch'] ?? null) && $supplier->branch_id !== null) {
                $supplier = $this->supplierService->update($supplier, ['branch_id' => null]);
            }
            $run->suppliers[$row['code']] = $supplier;
        }
    }

    private function employees(DemoRun $run): void
    {
        foreach ($run->file->employees() as $row) {
            if (Employee::query()->where('code', $row['code'])->exists()) {
                continue;
            }
            $this->employeeService->create(array_filter([
                'code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null, 'mobile' => $row['mobile'] ?? null,
                'email' => $row['email'] ?? null, 'gender' => $row['gender'] ?? null,
                'branch_id' => $run->branch($row['branch'] ?? null)->id,
                'department_id' => $this->named(Department::class, $row['department'] ?? null, $run),
                'designation_id' => $this->named(Designation::class, $row['designation'] ?? null, $run),
                'joining_date' => $row['joining_date'] ?? $run->file->openingDay()->subMonths(6)->toDateString(),
                'payment_method' => $row['payment_method'] ?? 'cash',
                'is_active' => true,
            ], fn ($v) => $v !== null));
            $run->count('employees');
        }
    }

    /** A customer kind by its code - made (for customers) when the company does not have it, named from the file's 'types'. */
    private function partyType(DemoRun $run, ?string $code): ?int
    {
        if ($code === null || trim($code) === '') {
            return null;
        }
        $found = PartyType::query()->where('code', $code)->first();
        if ($found === null) {
            $named = collect($run->file->list('types'))->firstWhere('code', $code) ?? [];
            $found = PartyType::query()->create(['code' => $code, 'name_en' => $named['name_en'] ?? $code, 'name_bn' => $named['name_bn'] ?? null,
                'applies_to' => PartyType::CUSTOMER, 'is_default' => false, 'is_active' => true, 'created_by' => $run->user->id]);
            $run->count('customer types');
        }

        return (int) $found->id;
    }

    /** A department or designation by its English name - made when the company does not have it yet. @param class-string<Department|Designation> $model */
    private function named(string $model, ?string $name, DemoRun $run): ?int
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        $found = $model::query()->where('name_en', $name)->first();
        if ($found === null) {
            $found = $model::query()->create(['code' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?? 'X', 0, 6)).'-'.substr(md5($name), 0, 4),
                'name_en' => $name, 'is_active' => true, 'created_by' => $run->user->id]);
        }

        return (int) $found->id;
    }
}

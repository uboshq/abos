<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Services\DuplicateGuard;
use App\Core\Support\CompanyContext;
use App\Modules\Customer\Models\Customer;
use App\Modules\Customer\Services\CustomerService;
use Illuminate\Validation\ValidationException;

/**
 * Beauty digital — [[CustomerByPhone]]: the phone in one shape ([[DuplicateGuard::normalisePhone()]], the last 9 digits the
 * whole system matches on), then the whole company (not one branch); else a new customer through [[CustomerService::create()]]
 * (never a direct table write). CRM extends this class (home branch, prepaid).
 */
class CustomerByPhoneLookup implements CustomerByPhone
{
    public function __construct(private readonly CustomerService $customers) {}

    public function forPhone(int $companyId, string $phone, ?string $name, int $branchId): int
    {
        $needle = DuplicateGuard::normalisePhone($phone);

        if (strlen($needle) < 9) {
            throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.phone')]);
        }

        abort_unless(CompanyContext::id() === $companyId, 404);

        $known = Customer::query()->where('phone', 'like', '%'.$needle)->orderBy('id')->get()
            ->first(fn (Customer $c) => DuplicateGuard::normalisePhone($c->phone) === $needle);

        if ($known !== null) {
            if (! (bool) $known->is_active) {
                throw ValidationException::withMessages(['phone' => __('beauty::booking.refuse.inactive')]);
            }

            return (int) $known->id;
        }

        $name = trim((string) $name) !== '' ? trim((string) $name) : $phone;

        return (int) $this->customers->create([
            'name_en' => $name,
            'name_bn' => $name,
            'phone' => $phone,
            'branch_id' => $branchId,
            'opening_balance' => '0',
            'allow_duplicate' => true,
        ])->id;
    }
}

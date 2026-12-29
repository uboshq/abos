<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⛔ হাজিরা, ছুটি, চূড়ান্ত নিষ্পত্তি আর বেতনের টাকার সারি — কর্মী, অর্থবছর বা আবেদনকারীর সারি মুছলেও থাকে: CASCADE → RESTRICT, ডাটাবেস মোছাটাই থামায় ([[SafeForeignKeys::lock()]], ৩০ ডিসেম্বর ২০২৬)। ⓘ কোনো সারি বদলায় না। */
return new class extends Migration
{
    private const LINKS = [
        ['hr_attendance', 'employee_id', 'hr_employees'],
        ['hr_bank_unpaid_lines', 'employee_id', 'hr_employees'],
        ['hr_final_settlements', 'employee_id', 'hr_employees'],
        ['hr_leave_applications', 'employee_id', 'hr_employees'],
        ['hr_leave_carry_forwards', 'employee_id', 'hr_employees'],
        ['hr_maternity_deliveries', 'employee_id', 'hr_employees'],
        ['hr_payment_changes', 'employee_id', 'hr_employees'],
        ['hr_salary_structures', 'employee_id', 'hr_employees'],
        ['hr_wppf_provisions', 'financial_year_id', 'financial_years'],
        ['hr_bank_unpaid_lines', 'requested_by', 'users'],
        ['hr_final_settlements', 'requested_by', 'users'],
        ['hr_payment_changes', 'requested_by', 'users'],
    ];

    public function up(): void
    {
        SafeForeignKeys::lock(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::unlock(self::LINKS);
    }
};

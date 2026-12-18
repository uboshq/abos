<?php

declare(strict_types=1);

namespace App\Modules\Crm\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;

/**
 * ⭐ সম্মতি একসাথে CSV থেকে — পুরনো ব্যবস্থার "হ্যাঁ/না" ABOS-এ আনা (CRM ইমপোর্ট, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বসায় [[ConsentRegister::record()]] — হাতে লেখার একই পথ, উৎস 'import'; খাতা কেবল যোগ হয়, পুরনো সারি মোছে না।
 * ⛔ শাখার নিয়ম (মালিক, ১২ ডিসেম্বর): প্রতিটা সারি একটা শাখার — গ্রাহকের কোড দিলে তাঁর শাখা, নইলে শাখার কোড
 *   (বা খোলা শাখা)। অন্য শাখায় ছড়ায় না।
 * ⓘ ইঞ্জিনের নিয়মে আগে দেখা ([[ImportRunner]]); ভুলের সারি বসে না।
 */
final class ConsentImporter implements Importer, ImportNeedsKeys
{
    public function __construct(private readonly ConsentRegister $register) {}

    public static function requiredPermissions(): array
    {
        return ['crm.consent.import'];
    }

    public static function label(): string
    {
        return 'crm::import.consent';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'customer_code' => ['label' => 'crm::import.customer_code', 'required' => false],
            'branch_code' => ['label' => 'crm::import.branch_code', 'required' => false],
            'phone' => ['label' => 'crm::import.phone', 'required' => false],
            'email' => ['label' => 'crm::import.email', 'required' => false],
            'channel' => ['label' => 'crm::import.channel', 'required' => true],
            'state' => ['label' => 'crm::import.state', 'required' => true],
            'said_at' => ['label' => 'crm::import.said_at', 'required' => false],
            'proof' => ['label' => 'crm::import.proof', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $code = trim((string) ($row['customer_code'] ?? ''));
        $customer = $code !== '' ? $this->customer($code) : null;

        if ($code !== '' && $customer === null) {
            $errors[] = 'customer_code: no customer with this code in this branch';
        }
        if ($customer === null && $this->branchId($row) === null) {
            $errors[] = 'branch_code: give the branch code (or open one branch first)';
        }
        $phone = ConsentRegister::phone($row['phone'] ?? null);
        $email = ConsentRegister::email($row['email'] ?? null);
        if ($customer === null && $phone === null && $email === null) {
            $errors[] = 'customer_code, phone or email: one is needed';
        }
        if ($phone !== null && (strlen($phone) < 10 || strlen($phone) > 15)) {
            $errors[] = 'phone: not a phone number';
        }
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'email: not an email address';
        }
        if (ConsentChannel::tryFrom(strtolower(trim((string) ($row['channel'] ?? '')))) === null) {
            $errors[] = 'channel: one of '.implode(', ', array_map(fn ($c) => $c->value, ConsentChannel::cases()));
        }
        if (ConsentState::tryFrom(strtolower(trim((string) ($row['state'] ?? '')))) === null) {
            $errors[] = 'state: opt_in or opt_out';
        }
        if (trim((string) ($row['said_at'] ?? '')) !== '' && $this->when((string) $row['said_at']) === null) {
            $errors[] = 'said_at: a date like 2026-12-01 or 01/12/2026';
        }
        if (mb_strlen(trim((string) ($row['proof'] ?? ''))) > 500) {
            $errors[] = 'proof: at most 500 letters';
        }

        return $errors;
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $code = trim((string) ($row['customer_code'] ?? ''));
        $customer = $code !== '' ? $this->customer($code) : null;

        $this->register->record(
            channel: ConsentChannel::from(strtolower(trim((string) $row['channel']))),
            state: ConsentState::from(strtolower(trim((string) $row['state']))),
            source: ConsentSource::IMPORT,
            customer: $customer,
            branchId: $customer === null ? $this->branchId($row) : null,
            phone: trim((string) ($row['phone'] ?? '')) ?: null,
            email: trim((string) ($row['email'] ?? '')) ?: null,
            proof: trim((string) ($row['proof'] ?? '')) ?: 'import',
            saidAt: trim((string) ($row['said_at'] ?? '')) !== '' ? $this->when((string) $row['said_at']) : null,
        );
    }

    /** ⛔ এই কোম্পানির, আর শাখা খোলা থাকলে সেই শাখারই — Customer-এর নিজের দেয়ালে ভরসা নয় (abos-64) */
    private function customer(string $code): ?Customer
    {
        return Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->where('code', $code)->first();
    }

    /** @param array<string, string> $row */
    private function branchId(array $row): ?int
    {
        $code = trim((string) ($row['branch_code'] ?? ''));

        if ($code === '') {
            return CompanyContext::branchId();
        }

        $id = Branch::query()->where('code', $code)->value('id');

        /* ⛔ একটা শাখা খোলা থাকলে অন্য শাখার কোড চলে না */
        if ($id === null || (CompanyContext::branchId() !== null && (int) $id !== (int) CompanyContext::branchId())) {
            return null;
        }

        return (int) $id;
    }

    /** ⛔ কেবল 2026-12-01 বা 01/12/2026 — আন্দাজে পড়া নয় ("next friday", 12/01 মাস-দিন উল্টো) */
    private function when(string $raw): ?CarbonImmutable
    {
        $raw = trim($raw);

        foreach (['!Y-m-d' => '/^\d{4}-\d{2}-\d{2}$/', '!d/m/Y' => '/^\d{2}\/\d{2}\/\d{4}$/'] as $format => $shape) {
            if (preg_match($shape, $raw) !== 1) {
                continue;
            }
            $at = CarbonImmutable::createFromFormat($format, $raw);
            $errors = CarbonImmutable::getLastErrors();

            if ($at === null || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
                return null;
            }

            return $at->isFuture() ? null : $at;
        }

        return null;
    }
}

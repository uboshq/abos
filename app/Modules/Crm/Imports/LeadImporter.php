<?php

declare(strict_types=1);

namespace App\Modules\Crm\Imports;

use App\Core\Contracts\Importer;
use App\Core\Contracts\ImportNeedsKeys;
use App\Models\User;
use App\Modules\Crm\Services\ConsentRegister;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * ⭐ CRM বাড়তি অংশ — লিড একসাথে CSV থেকে (১৭ ডিসেম্বর ২০২৬; আন্তর্জাতিক মানের ফাঁক, C6+)।
 *
 * ⓘ ABOS-এর ইমপোর্টের ইঞ্জিন ([[ImportRunner]]) — আগে দেখা, তারপর বসানো; বসায় Sales-এর LeadService (ইঞ্জিন একটাই),
 *   তাই নম্বর, বণ্টনের নিয়ম, স্কোর আর নিয়মে চলা কাজ হাতে লেখা লিডের মতোই চলে।
 * ⓘ গ্রাহক ইমপোর্ট এখানে নয় — Customer মডিউলের নিজেরটাই ([[CustomerImporter]])।
 * ⛔ একই মোবাইল বা মেইলের খোলা লিড থাকলে সারিটা ভুল দেখায় — দুবার বসলে দুজন কর্মী একই দোকানে ফোন করতেন।
 */
final class LeadImporter implements Importer, ImportNeedsKeys
{
    public function __construct(private readonly LeadService $leads) {}

    public static function requiredPermissions(): array
    {
        return ['sales.lead.view'];
    }

    public static function label(): string
    {
        return 'sales::crm.leads';
    }

    /** @return array<string, array{label: string, required: bool}> */
    public static function columns(): array
    {
        return [
            'name' => ['label' => 'sales::crm.lead_name', 'required' => true],
            'contact_person' => ['label' => 'sales::crm.contact_person', 'required' => false],
            'phone' => ['label' => 'sales::crm.phone', 'required' => false],
            'email' => ['label' => 'customer::field.email', 'required' => false],
            'address' => ['label' => 'sales::crm.address', 'required' => false],
            'source' => ['label' => 'sales::crm.source_label', 'required' => false],
            'owner_email' => ['label' => 'sales::crm.owner', 'required' => false],
            'notes' => ['label' => 'sales::crm.notes', 'required' => false],
            /* ⛔ হেডারে "সব শাখা" থাকলে প্রতিটা সারিতে লাগে (abos-64, ১৯ ডিসেম্বর ২০২৬) */
            'branch_code' => ['label' => 'sales::crm.branch_code', 'required' => false],
        ];
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $phone = ConsentRegister::phone($row['phone'] ?? null);
        $email = ConsentRegister::email($row['email'] ?? null);

        if (trim((string) ($row['name'] ?? '')) === '') {
            $errors[] = 'name: required';
        }
        if ($phone === null && $email === null) {
            $errors[] = 'phone or email: one is needed to reach the lead';
        }
        if ($phone !== null && (strlen($phone) < 10 || strlen($phone) > 15)) {
            $errors[] = 'phone: not a phone number';
        }
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'email: not an email address';
        }
        $source = trim((string) ($row['source'] ?? ''));
        if ($source !== '' && ! in_array($source, Lead::SOURCES, true)) {
            $errors[] = 'source: one of '.implode(', ', Lead::SOURCES);
        }
        if (trim((string) ($row['owner_email'] ?? '')) !== '' && $this->owner((string) $row['owner_email']) === null) {
            $errors[] = 'owner_email: no active user with that email';
        }
        $branchId = $this->branchId($row);
        if ($branchId === null) {
            $errors[] = 'branch_code: give a branch code of yours (or open one branch first)';
        }
        if (($phone !== null || $email !== null) && $branchId !== null && $this->openLead($phone, $email, $branchId)) {
            $errors[] = 'already an open lead with this phone or email';
        }

        return $errors;
    }

    /** @param array<string, string> $row */
    public function import(array $row): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User) {
            throw new LogicException('An import runs as a signed-in user.');
        }
        $owner = trim((string) ($row['owner_email'] ?? '')) !== '' ? $this->owner((string) $row['owner_email']) : null;

        $this->leads->create([
            'name' => trim((string) $row['name']),
            'contact_person' => trim((string) ($row['contact_person'] ?? '')) ?: null,
            'phone' => ConsentRegister::phone($row['phone'] ?? null),
            'email' => ConsentRegister::email($row['email'] ?? null),
            'address' => trim((string) ($row['address'] ?? '')) ?: null,
            'source' => trim((string) ($row['source'] ?? '')) ?: 'other',
            'owner_user_id' => $owner?->id,
            'notes' => trim((string) ($row['notes'] ?? '')) ?: null,
            'branch_id' => $this->branchId($row),
        ], $actor);
    }

    private function owner(string $email): ?User
    {
        return User::query()->where('email', strtolower(trim($email)))->where('is_active', true)->first();
    }

    /**
     * ⓘ সারির শাখা: কোড দেওয়া থাকলে সেটা (খোলা শাখার সাথে মিলতে হবে, আর লেখকের নাগালে), নইলে খোলা শাখা; না মিললে null।
     *
     * @param  array<string, string>  $row
     */
    private function branchId(array $row): ?int
    {
        $open = \App\Core\Support\CompanyContext::branchId();
        $code = trim((string) ($row['branch_code'] ?? ''));
        $id = $code === '' ? $open : \App\Models\Branch::query()->withoutGlobalScopes()
            ->where('company_id', \App\Core\Support\CompanyContext::id())->where('code', $code)->value('id');
        if ($id === null || ($open !== null && (int) $id !== (int) $open)) {
            return null;
        }
        $reach = app(\App\Core\Services\DataScope::class)->idsFor(Auth::user(), \App\Models\UserDataScope::BRANCH);

        return $reach === null || in_array((int) $id, array_map('intval', $reach), true) ? (int) $id : null;
    }

    private function openLead(?string $phone, ?string $email, int $branchId): bool
    {
        /* ⛔ মিল খোঁজা সারির শাখার ভেতরেই — একই মানুষ শাখাপিছু আলাদা লিড */
        return Lead::query()->withoutGlobalScopes()->where('company_id', \App\Core\Support\CompanyContext::id())
            ->where('branch_id', $branchId)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->where(function ($q) use ($phone, $email) {
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
            })->exists();
    }
}

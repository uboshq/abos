<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Contracts\ShapesANewCompany;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformPlan;
use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\Models\PlatformStaffRole;
use App\Core\Services\CompanyProvisioner;
use App\Core\Support\CodeFromName;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * ⭐ কোম্পানি আসা থেকে বন্ধ পর্যন্ত — মালিক, ১৩ ডিসেম্বর ২০২৬: *"নতুন কোম্পানি শুধু আমি করব, গ্রাহক অনুরোধ করবে, নিজে নিবন্ধন করবে
 *   গ্রাহক, তিনটাই লাগবে"*।
 *
 * ⓘ তিন পথ, এক দরজা ([[self::open()]]):
 *   প্ল্যাটফর্ম খোলে     → `platform`, সরাসরি ট্রায়াল বা চালু; প্রথম অ্যাডমিন আমন্ত্রণের লিংক পান (পাসওয়ার্ড হাতে দিতে হয় না)
 *   গ্রাহকের অনুরোধ     → `request` সারি অপেক্ষায়; অনুমোদনে খোলে ([[self::approve()]])
 *   নিজে নিবন্ধন         → `signup` সারি + সাথে সাথে ট্রায়াল; নিজের দেওয়া পাসওয়ার্ড ([[self::signUp()]])
 * ⓘ কোম্পানি বানানো আগের মতোই [[CompanyProvisioner]] দিয়ে — শাখা, অর্থবছর, সিরিজ, মডিউলের ভিত্তি; মালিকের রোল `grantAccess()`-এ।
 * ⛔ কিছু মোছা হয় না: বন্ধ মানে নতুন কাজ বন্ধ (`is_active = false`), খাতা যেমন ছিল।
 */
final class PlatformDesk
{
    /** ⓘ ব্যবসার ধরন — নমুনার তালিকা; প্রতিটার শুরুর মডিউল-সাজ [[ShapesANewCompany]] (প্রশাসন মডিউলে)-এ। */
    public const BUSINESS_TYPES = ['gadget_shop', 'grocery', 'pharmacy', 'service_centre', 'restaurant', 'distributor', 'barber', 'beauty_parlour', 'spa', 'nail_studio', 'beauty_clinic', 'beauty_chain', 'other'];

    public const LIVE = ['trial', 'active', 'vendor'];

    public function __construct(private readonly CompanyProvisioner $provisioner, private readonly ShapesANewCompany $modules) {}

    /**
     * @param  array{business_name: string, business_type: string, plan_id: int|null, start: string, admin_name: string, email: string, mobile?: string|null, password?: string|null, district?: string|null}  $data
     * @return array{company: Company, admin: User, invite: string|null}
     */
    public function open(array $data, string $origin, ?User $by): array
    {
        return DB::transaction(function () use ($data, $origin, $by): array {
            $plan = $data['plan_id'] !== null ? PlatformPlan::query()->find($data['plan_id']) : null;
            $trial = $data['start'] === 'trial';

            $code = CodeFromName::forQuery($data['business_name'], Company::query());
            if ($code === '') {
                $code = 'C'.strtoupper(Str::random(5));
            }

            $branchCode = CodeFromName::forQuery('Main '.$data['business_name'], Branch::query()->withoutGlobalScopes());

            $company = $this->provisioner->create(
                ['code' => $code, 'name_en' => $data['business_name'], 'name_bn' => $data['business_name'], 'locale' => 'bn'],
                ['code' => $branchCode !== '' ? $branchCode : $code, 'name_en' => 'Main Branch', 'name_bn' => 'প্রধান শাখা', 'is_default' => true],
                CompanyProvisioner::currentBangladeshiYear(),
            );

            $company->forceFill([
                'platform_status' => $trial ? 'trial' : 'active',
                'platform_plan_id' => $plan?->id,
                'trial_ends_at' => $trial ? now()->addDays($plan->trial_days ?? 14)->toDateString() : null,
                'platform_origin' => $origin,
                'business_type' => $data['business_type'],
                'brand' => config('abos.login_brand') === 'managio' ? 'managio' : null,
                'status_changed_at' => now(),
            ])->save();

            $ownPassword = filled($data['password'] ?? null);

            $admin = User::query()->create([
                'name' => $data['admin_name'],
                'email' => mb_strtolower(trim($data['email'])),
                'mobile' => filled($data['mobile'] ?? null) ? $data['mobile'] : null,
                'password' => $ownPassword ? $data['password'] : Str::password(32),
                'locale' => 'bn',
                'is_active' => true,
            ]);
            $admin->forceFill(['current_company_id' => $company->id])->save();

            $this->provisioner->grantAccess($company, $admin);

            PlatformEvent::write($by, $company->id, 'opened', 'platform_status', null, $company->platform_status, $origin);

            // ⭐ ব্যবসার ধরনের সাজ — দোকানে HR/স্থায়ী সম্পদ বন্ধ, ডিস্ট্রিবিউটরে POS বন্ধ ইত্যাদি; পরে যেকোনোটা খোলা যায়
            $this->modules->preset($company, $data['business_type'], $by);
            // ⭐ গ্রাহক/সরবরাহকারীর ডিফল্ট ধরন ব্যবসার ধরন মেনে — ডিপোয় পরিবেশক ও প্রিন্সিপাল, দোকানে সাধারণ গ্রাহক ও সরাসরি সরবরাহকারী (মালিক, ১৬ ডিসেম্বর ২০২৬)
            if (app()->bound(\App\Core\Contracts\PresetsPartyKinds::class)) {
                app(\App\Core\Contracts\PresetsPartyKinds::class)->presetFor($company, $data['business_type']);
            }

            $invite = $ownPassword ? null : route('password.reset', ['token' => Password::broker()->createToken($admin), 'email' => $admin->email]);

            return ['company' => $company->fresh() ?? $company, 'admin' => $admin, 'invite' => $invite];
        });
    }

    /**
     * ⭐ গ্রাহকের "সীমা বাড়ান" অনুরোধ — নিজের সাবস্ক্রিপশনের পাতা থেকে; প্ল্যাটফর্মের অপেক্ষার সারিতে বসে।
     * ⛔ একই কোম্পানির একটা খোলা অনুরোধ থাকলে নতুনটা নয় — সেটাই ফেরত।
     */
    public function askToRaise(Company $company, User $by, string $note): PlatformRequest
    {
        $open = PlatformRequest::query()->where('company_id', $company->id)->where('source', 'raise')->where('status', 'pending')->first();
        if ($open !== null) {
            return $open;
        }

        return PlatformRequest::query()->create([
            'source' => 'raise', 'status' => 'pending', 'business_name' => $company->name(), 'business_type' => $company->business_type ?? 'other',
            'platform_plan_id' => $company->platform_plan_id, 'contact_name' => $by->name, 'mobile' => (string) ($by->mobile ?? ''),
            'email' => $by->email, 'note' => $note, 'company_id' => $company->id,
        ]);
    }

    /**
     * @return array{company: Company, admin: User, invite: string|null}
     */
    public function approve(PlatformRequest $request, string $start, User $by): array
    {
        abort_unless($request->status === 'pending', 409);
        abort_if($request->source === 'raise', 409);   // ⓘ সীমা বাড়ানোর অনুরোধে কোম্পানি খোলে না — সীমা কোম্পানির পাতায়, তারপর "নিষ্পত্তি"

        return DB::transaction(function () use ($request, $start, $by): array {
            $opened = $this->open([
                'business_name' => $request->business_name,
                'business_type' => $request->business_type,
                'plan_id' => $request->platform_plan_id,
                'start' => $start,
                'admin_name' => $request->contact_name,
                'email' => (string) $request->email,
                'mobile' => $request->mobile,
                'district' => $request->district,
            ], 'request', $by);

            $request->forceFill(['status' => 'approved', 'company_id' => $opened['company']->id, 'decided_by' => $by->id, 'decided_at' => now()])->save();

            return $opened;
        });
    }

    public function reject(PlatformRequest $request, string $note, User $by): void
    {
        abort_unless($request->status === 'pending', 409);

        $raise = $request->source === 'raise';
        $request->forceFill(['status' => $raise ? 'done' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        PlatformEvent::write($by, $raise ? $request->company_id : null, $raise ? 'raise_done' : 'request_rejected', 'request', $request->business_name, null, $note);
    }

    /**
     * ⭐ নিজে নিবন্ধন — সাথে সাথে ট্রায়াল, নিজের পাসওয়ার্ড।
     *
     * @param  array{business_name: string, business_type: string, plan_id: int|null, contact_name: string, mobile: string, email: string, password: string, district?: string|null}  $data
     */
    public function signUp(array $data, ?string $ip): User
    {
        return DB::transaction(function () use ($data, $ip): User {
            $row = PlatformRequest::query()->create([
                'source' => 'signup', 'status' => 'approved', 'business_name' => $data['business_name'], 'business_type' => $data['business_type'],
                'platform_plan_id' => $data['plan_id'], 'contact_name' => $data['contact_name'], 'mobile' => $data['mobile'],
                'email' => $data['email'], 'district' => $data['district'] ?? null, 'ip' => $ip, 'decided_at' => now(),
            ]);

            $opened = $this->open([
                'business_name' => $data['business_name'], 'business_type' => $data['business_type'], 'plan_id' => $data['plan_id'],
                'start' => 'trial', 'admin_name' => $data['contact_name'], 'email' => $data['email'], 'mobile' => $data['mobile'],
                'password' => $data['password'],
            ], 'signup', null);

            $row->forceFill(['company_id' => $opened['company']->id])->save();

            return $opened['admin'];
        });
    }

    /**
     * ⭐ জীবনচক্র — স্থগিত, আবার চালু, বন্ধ; কারণ লাগে, খাতায় লেখা হয়।
     * ⛔ প্ল্যাটফর্মের নিজের কোম্পানি (`vendor`) এখান থেকে বদলায় না — নিজের ডালে করাত চালানো।
     */
    public function move(Company $company, string $to, string $reason, ?User $by): void
    {
        abort_if($company->platform_status === 'vendor', 409);
        abort_unless(in_array($to, ['active', 'suspended', 'closed'], true), 422);

        $before = (string) $company->platform_status;

        $company->forceFill([
            'platform_status' => $to,
            'is_active' => $to === 'active',
            'status_reason' => $reason,
            'status_changed_at' => now(),
            'trial_ends_at' => $to === 'active' ? null : $company->trial_ends_at,
        ])->save();

        PlatformEvent::write($by, $company->id, 'status', 'platform_status', $before, $to, $reason);
    }

    /**
     * ⭐ প্ল্যাটফর্মের কর্মী খোলা — নিজের কোম্পানিতে (`vendor`) সদস্য, কোনো কোম্পানির রোল ছাড়া; আমন্ত্রণের লিংক।
     *
     * @return array{user: User, invite: string}
     */
    public function addStaff(string $name, string $email, string $role, User $by): array
    {
        // ⛔ প্ল্যাটফর্ম অ্যাডমিন একজনই — পর্দা থেকে কেবল তৈরি বা অ্যাডমিনের বানানো ভূমিকা (মালিক, ১৪ ডিসেম্বর ২০২৬)
        abort_unless(array_key_exists($role, PlatformRole::assignable()), 422);

        return DB::transaction(function () use ($name, $email, $role, $by): array {
            $vendor = $this->vendor($by);

            $user = User::query()->create([
                'name' => $name, 'email' => mb_strtolower(trim($email)), 'password' => Str::password(32), 'locale' => 'bn', 'is_active' => true,
            ]);
            $user->forceFill(['platform_role' => $role, 'current_company_id' => $vendor?->id])->save();

            if ($vendor !== null) {
                $user->companies()->attach($vendor->id, ['is_active' => true]);
            }

            PlatformEvent::write($by, null, 'staff_added', 'platform_role', null, $role, $user->email);

            return ['user' => $user, 'invite' => route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email])];
        });
    }

    public function setStaffRole(User $staff, ?string $role, User $by): void
    {
        abort_if($staff->id === $by->id, 409);   // ⛔ নিজের ভূমিকা নিজে নয় — অ্যাডমিন নিজেকে বের করে দিতে পারতেন
        // ⛔ অ্যাডমিনকে পর্দা থেকে নামানো যায় না, আর কাউকে অ্যাডমিন বানানো যায় না — হস্তান্তর কেবল `platform:staff --transfer`-এ
        abort_if($staff->platform_role === PlatformRole::ADMIN, 409);
        abort_unless($role === null || array_key_exists($role, PlatformRole::assignable()), 422);

        $before = (string) $staff->platform_role;
        $staff->forceFill(['platform_role' => $role])->save();

        PlatformEvent::write($by, null, 'staff_role', 'platform_role', $before, $role ?? '—', $staff->email);
    }

    /**
     * ⭐ অ্যাডমিনের বানানো ভূমিকা — নাম আর টিক দেওয়া কাজ (মালিক, ১৪ ডিসেম্বর ২০২৬: "তাদের জন্য আলাদা রুল ক্রিয়েট করতে পারবে")।
     * ⛔ কাজ কেবল [[PlatformRole::GRANTABLE]] থেকে — "কর্মী ও ভূমিকা" অ্যাডমিনেরই থাকে। `$key` দিলে সেই ভূমিকা বদলায়।
     *
     * @param  list<string>  $abilities
     */
    public function saveRole(?string $key, string $name, array $abilities, User $by): string
    {
        $abilities = array_values(array_intersect(PlatformRole::GRANTABLE, $abilities));
        abort_if($abilities === [], 422);

        $key = DB::transaction(function () use ($key, $name, $abilities, $by): string {
            if ($key !== null) {
                $role = PlatformStaffRole::query()->where('key', $key)->first();
                abort_if($role === null, 404);
                $before = implode(',', $role->abilities ?? []);
                $role->update(['name' => $name, 'abilities' => $abilities]);
                PlatformEvent::write($by, null, 'role_changed', $key, $before, implode(',', $abilities), $name);

                return $key;
            }

            $role = PlatformStaffRole::query()->create([
                'key' => 'pending-'.Str::random(8), 'name' => $name, 'abilities' => $abilities, 'created_by' => $by->id,
            ]);
            $key = 'custom_'.$role->id;
            $role->update(['key' => $key]);
            PlatformEvent::write($by, null, 'role_added', $key, null, implode(',', $abilities), $name);

            return $key;
        });

        PlatformRole::forget();

        return $key;
    }

    /** ⓘ প্ল্যাটফর্মের নিজের কোম্পানি — যাঁর চোখে দেখছি তাঁর চলতি কোম্পানি, প্রথমবার সেটাই `vendor` হয়ে যায়। */
    public function vendor(?User $by): ?Company
    {
        $vendor = Company::query()->where('platform_status', 'vendor')->orderBy('id')->first();

        if ($vendor === null && $by?->current_company_id !== null) {
            $vendor = Company::query()->find($by->current_company_id);
            $vendor?->forceFill(['platform_status' => 'vendor'])->save();
        }

        return $vendor;
    }
}

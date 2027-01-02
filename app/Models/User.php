<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Services\AvatarService;
use App\Core\Services\CoverService;
use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Notifications\PasswordResetLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/*
 * টোকেন — মোবাইল অ্যাপের জন্য, ২ সেপ্টেম্বর ২০২৬।
 *
 * ── কেন Sanctum, JWT নয় ─────────────────────────────────────────────
 * একটাই কারণ, আর সেটা ব্যবসার: **হারানো ফোন**। Sanctum-এর টোকেন
 * ডাটাবেজের একটা সারি, তাই সারিটা মুছলেই ওই ফোন তৎক্ষণাৎ বাইরে। JWT
 * বাতিল করা যায় না — মেয়াদ শেষ না হওয়া পর্যন্ত সেটা বৈধ থাকে, আর
 * ডিপোর ফোন হারায়।
 *
 * দাম: প্রতি অনুরোধে একটা বাড়তি DB পড়া। "ফোনটা এখনই বন্ধ করো" বলতে
 * পারার তুলনায় সেটা সস্তা।
 */
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/*
 * ⭐ `login_id`, `mobile`, `remarks` যোগ — ২২ সেপ্টেম্বর ২০২৬।
 *
 * ── ⛔ আর এটা প্রায় ভুলে যাওয়া হয়েছিল ────────────────────────────────
 * তিনটা ঘরই ফর্মে বসানো হয়েছিল, যাচাইয়ের নিয়মও লেখা হয়েছিল, দুইটা
 * সংরক্ষণের পথেও বসানো হয়েছিল। ⚠️ তবু ফর্মটা **৫০০** দিত, কারণ এই
 * তালিকাটা বদলানো হয়নি।
 *
 * ⓘ আমি ধরে নিয়েছিলাম `$fillable` নেই মানে সব ঘর খোলা — উল্টোটা সত্যি,
 * আর তালিকাটা একটা attribute-এ বসে বলে `grep fillable`-ও ওটা মেলায়নি।
 * ⭐ ধরা পড়েছে পাহারাটা চালিয়ে; অনুমান করে নয়।
 *
 * ⚠️ পরের জনের জন্য: এখানে নাম বসানো ছাড়া কোনো নতুন ঘর ফর্ম থেকে
 * সংরক্ষিত হয় না, আর ব্যর্থতাটা **নীরব নয় — ৫০০**, তাই অন্তত সেটা
 * চোখে পড়ে।
 */
/**
 * @property string $public_id বাইরের চাবি ([[HasPublicId]]) — ছবির ঠিকানা আর API এটা দিয়েই মানুষ চেনে
 * @property array<int, string>|null $mfa_recovery_codes  cast 'encrypted:array' — হ্যাশ করা কোড
 */
#[Fillable([
    'name', 'email', 'password', 'locale', 'theme', 'ui', 'accent', 'is_active', 'compact_rows',
    'login_id', 'mobile', 'remarks', 'designation', 'designation_bn',
])]
/*
 * গোপন চাবি ও পুনরুদ্ধার কোড কোনো JSON বা লগে যায় না।
 *
 * একটা `dd($user)` বা একটা API রেসপন্সেই চাবিটা বেরিয়ে গেলে MFA
 * শেষ — আর ওই ভুলটা ধরা পড়ত না, কারণ সবকিছু কাজ করতেই থাকত।
 */
#[Hidden(['password', 'remember_token', 'session_mark', 'mfa_secret', 'mfa_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicId, HasRoles, Notifiable, SoftDeletes;

    /**
     * ⭐ সংকেত — `USR0001` — মালিকের নমুনা, ২২ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কেন মডেলে, কন্ট্রোলারে নয় ────────────────────────────────
     * প্রথম চালে লাইনটা `UserController::store()`-এ বসানো হয়েছিল, আর
     * পরীক্ষা সাথে সাথে লাল: **ডেমো সিডারের তিনজনের সংকেত নেই**।
     *
     * ⓘ কারণ ব্যবহারকারী কেবল ঐ এক পথে জন্মায় না — সিডার, ফ্যাক্টরি,
     * `FirstRun::open()`, আর ভবিষ্যতের ইমপোর্টার সবাই সরাসরি
     * `User::create()` ডাকে। ⚠️ তখন তালিকায় কিছু সারিতে সংকেত, কিছুতে
     * ড্যাশ — আর কেউ বুঝত না কেন।
     *
     * ⭐ মডেলের হুকে বসালে **যে পথেই** একজন মানুষ জন্মান, সংকেত পান।
     *
     * ── ⚠️ সবচেয়ে বড় সংখ্যার পরেরটা, গোনা নয় ──────────────────────
     * ⛔ `count() + 1` লিখলে একজন মুছে গেলে পরেরজন **আগের কারো
     * সংকেতটাই** পেতেন, আর তখন *"USR0007 মাল বুঝে নিয়েছেন"* কথাটা
     * দুইজনকে বোঝাত। ⓘ নরম-মোছা সারিও গোনায় থাকে (`withTrashed`),
     * কারণ ওদের নাম পুরনো কাগজে বসে আছে।
     */
    protected static function booted(): void
    {
        static::creating(function (self $user): void {
            if (filled($user->code)) {
                return;
            }

            $last = (int) self::query()->withTrashed()
                ->where('code', 'like', 'USR%')
                ->selectRaw('MAX(CAST(SUBSTRING(code, 4) AS UNSIGNED)) AS n')
                ->value('n');

            $user->code = 'USR'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
        });
    }

    /*
     * ⛔ কে ঢুকতে পারেন — সেই সিদ্ধান্তটাও এখন খাতায়, ১২ সেপ্টেম্বর ২০২৬।
     *
     * ── কী ভাঙা ছিল ─────────────────────────────────────────────────
     * এই মডেলে অডিট ছিল না। ফলে `UserController::store()` একটা গোটা
     * অ্যাকাউন্ট বানাত আর `update()` নাম-ইমেইল-`is_active` বদলাত,
     * অথচ **খাতায় একটা সারিও বসত না**। কেবল তিনটা কাজ আলাদা করে
     * লেখা হত — `password_set`, `roles_changed`, `scopes_changed` —
     * কারণ ওগুলোর কোনোটাই ব্যবহারকারীর নিজের সারিতে ঘটে না।
     *
     * ⚠️ অর্থাৎ যে প্রশ্ন তিনটা নিরীক্ষায় প্রথমে আসে, তার একটারও উত্তর
     * ছিল না:
     *
     *     এই অ্যাকাউন্টটা কে বানাল, আর কবে
     *     কার ইমেইল বদলে দেওয়া হলো (ইমেইলই লগইনের পরিচয়)
     *     কাকে নিষ্ক্রিয় করা হলো, আর কে করল
     *
     * ⓘ শেষেরটাই সবচেয়ে ধারালো: `is_active` মিথ্যা হলে একজন মানুষ
     * আর ঢুকতে পারেন না, আর কেউ সেটা নীরবে করে দিতে পারতেন।
     *
     * ── কেন এটা রুচির প্রশ্ন নয় ─────────────────────────────────────
     * ⭐ আর্থিক নিরীক্ষায় ব্যবহারকারী-ব্যবস্থাপনার **পূর্ণ** ট্রেইল
     * বাধ্যতামূলক — কারণ প্রতিটা বিলের নিচে যে নামটা বসে, সেই নামটা
     * কে তৈরি করল আর কে তার অধিকার বদলাল, সেটা না জানলে বিলের
     * স্বাক্ষরটারও কোনো মানে থাকে না।
     *
     * ⓘ [[EveryChangeableRowRemembersWhoChangedItTest]] এটা ধরতে পারত
     * না: সে `class X extends ...Model` খোঁজে, আর [[User]] বাড়ে
     * `Authenticatable` থেকে। ⚠️ পাহারাটা ফাঁকি দেয়নি, **তার চোখই
     * এখানে পৌঁছাত না** — আর সেজন্যই ফাঁকটা এত দিন টিকে ছিল।
     */
    use IsAudited;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'view_all_branches' => 'boolean',
            'start_all_branches' => 'boolean',
            // ⓘ ঘন সারি — নিজের সেটিং ([[Ui::compact()]])
            'compact_rows' => 'boolean',
            'last_login_at' => 'datetime',
            // ⓘ শেষ কোন দিন কাজ করেছেন, ওয়েব বা ফোন ([[IdleLogins]], ২ জানুয়ারি ২০২৭)
            'last_seen_on' => 'date',
            // ⓘ "আঙুল বা মুখ চালু করবেন?" — "আর জিজ্ঞেস করবেন না" কবে ([[PasskeyController]]; লগইনের নমুনা ৭ ডিসেম্বর ২০২৬, পর্দা ১৪)
            'passkey_offer_off_at' => 'datetime',
            // ⓘ নিষ্ক্রিয় থাকলে কত মিনিটে বেরিয়ে যাওয়া — নিজের বাছাই, খালি = এখনো বাছেননি ([[IdleClock::minutesFor()]], ৮ ডিসেম্বর ২০২৬)
            'idle_minutes' => 'integer',
            // ⓘ হোমের সাজ — ক্রম আর লুকানো অংশ ([[HomeLayout]], ৪ অক্টোবর ২০২৬)
            'home_layout' => 'array',
            // ⓘ লিকুইড গ্লাসের নিজের বাছাই — ছবি, স্বচ্ছতা, চকচকে, ঝাপসা, বাঁকানো আলো ([[GlassPrefs]]; মালিক, ২ ডিসেম্বর ২০২৬)
            'look_prefs' => 'array',
            // ⓘ বাঁ রেলের নিজের সাজ — পিন আর ক্রম ([[MenuBuilder::arranged()]]; মালিক, ২৪ অক্টোবর ২০২৬)
            'nav_layout' => 'array',

            /*
             * গোপন চাবি ও পুনরুদ্ধার কোড — ডাটাবেজে এনক্রিপ্টেড।
             *
             * ── কেন `encrypted`, শুধু হ্যাশ নয় ──────────────────────
             * TOTP-র চাবিটা যাচাইয়ের সময় **আসল রূপে** লাগে — ওটা দিয়েই
             * কোড বানিয়ে মেলানো হয়, তাই হ্যাশ করা যায় না। কিন্তু সাদা
             * রাখলে ডাটাবেজ ফাঁসে প্রতিটা চাবি বেরিয়ে যেত, আর তখন
             * আক্রমণকারী নিজেই কোড বানিয়ে নিতেন — MFA থাকত নামেই।
             *
             * পুনরুদ্ধার কোডগুলো উল্টো: ওগুলো হ্যাশ করাই থাকে (নিচে
             * `MfaService`), আর এই স্তরটা তার উপরে বাড়তি।
             */
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
        ];
    }

    /**
     * যে ঘরগুলো অডিটে যায় না — আর কেন।
     *
     * ── ⛔ প্রথম দুইটা নিরাপত্তার, বাকিগুলো পাঠযোগ্যতার ───────────────
     * `password` আর `remember_token` [[AuditEngine]]-র `NEVER_LOGGED`
     * তালিকাতেও আছে, অর্থাৎ এখানে না লিখলেও ওগুলো যেত না। ⭐ তবু
     * **দুই জায়গাতেই** লেখা, ইচ্ছাকৃতভাবে: ঐ বৈশ্বিক তালিকাটা একদিন
     * কেউ ছেঁটে দিতে পারেন, আর তখন এই মডেলটাই শেষ দেয়াল। ⚠️ একটা
     * পাসওয়ার্ডের হ্যাশ `audit_field_changes`-এ বসা মানে খাতাটাই
     * একটা পাসওয়ার্ডের তালিকা — আর অডিট পড়ার অনুমতি বদলানোর
     * অনুমতির চেয়ে **অনেক বেশি লোকের** থাকে।
     *
     * ── বাকিগুলো কেন: প্রতিটাই যন্ত্রের বা রুচির ঘর ─────────────────
     * ⓘ প্রতিটার পাশে **কে লেখে** সেটা মেপে দেখা:
     *
     *     last_login_at       CredentialCheck — প্রতিটা সফল লগইনে
     *     current_company_id  switchCompany() — কোম্পানি বদলালেই
     *     current_branch_id   একই জায়গা, একই সাথে
     *     locale              WorkspaceController::switchLocale()
     *     theme               WorkspaceController::switchTheme()
     *     ui, accent          চেহারা পাতার সেভ
     *     avatar_path         AvatarService
     *
     * ⚠️ থিমের মন্তব্যেই লেখা আছে *"যে জিনিস দিনে দুবার বদলায়"* — আর
     * সেটা প্রতিটা ব্যবহারকারীর জন্য। ⛔ এগুলো অডিটে তুললে একজন
     * মানুষের খাতা **"theme: light → dark"** সারিতে ভরে যেত, আর তার
     * নিচে চাপা পড়ত ঠিক সেই একটামাত্র সারি যেটার জন্য খাতাটা বানানো:
     * "is_active: 1 → 0"।
     *
     * ⓘ লগইনের ইতিহাস হারায় না — সেটা `login_attempts`-এ নিজেই একটা
     * পূর্ণ খাতা (`LoginAttempt`, শুধু-যোগের)।
     *
     * ── ⭐ যা ইচ্ছাকৃতভাবে এই তালিকায় **নেই** ────────────────────────
     *     is_active     কাউকে বাইরে করে দেওয়া — সবচেয়ে দরকারি সারি
     *     email         লগইনের পরিচয়টাই বদলে যায়
     *     name          প্রতিটা বিলে ও প্রতিটা অডিট সারিতে এই নামটা বসে
     *     mfa_*         এনক্রিপ্টেড, তাই মান নয় — কিন্তু **ঘটনাটা** যায়
     *                   (`AuditEngine::HIDDEN`), আর "কে কার দ্বিতীয়
     *                   তালাটা খুলে দিল" নিরীক্ষার আসল প্রশ্ন
     *     deleted_at    ⚠️ ছুঁয়ো না — [[IsAudited]] ঠিক এই ঘরটা দেখেই
     *                   "ফেরানো" আর "সম্পাদনা" আলাদা করে
     *
     * @return list<string>
     */
    public function auditIgnores(): array
    {
        return [
            'password', 'remember_token', 'session_mark',
            'last_login_at', 'last_seen_on', 'current_company_id', 'current_branch_id', 'start_all_branches',
            'locale', 'theme', 'ui', 'accent', 'avatar_path',
            // ⓘ মলাট ছবি — ছবির মতোই নাম-দেওয়া ঘটনায় খাতায় ওঠে ([[CoverService]], ২০ নভেম্বর ২০২৬)
            'cover_path',
            // ⓘ রেলের নিজের সাজ — নিজের পছন্দ, ব্যবসার তথ্য নয় (fe, ২৪ অক্টোবর ২০২৬)
            'nav_layout',
        ];
    }

    /**
     * ⛔ ব্যবহারকারীর সারিটা কোনো শাখার নয় — ১২ সেপ্টেম্বর ২০২৬।
     *
     * ── কেন এটা লাগল (সুইট চালিয়ে ধরা পড়েছে) ────────────────────────
     * ⓘ [[AuditEngine]]-র স্বাভাবিক নিয়ম: সারির নিজের `branch_id` না
     * থাকলে **চলতি শাখা** বসাও। ⚠️ [[User]]-এর সেই ঘরটা নেই, তাই
     * চলতি শাখাটাই বসত — আর `DemoSeeder` চলার সময় সেটা এমন একটা
     * শাখার দিকে ইশারা করত **যার তখনো অস্তিত্ব নেই**:
     *
     *     SQLSTATE[23000] … audit_trails_branch_id_foreign
     *     insert into `audit_trails` … (1, 1, …, created, App\Models\User, 5)
     *
     * ⓘ সিডারে কোম্পানি ও ব্যবহারকারী তৈরি হয় **শাখার আগে**, আর
     * `CompanyContext` স্ট্যাটিক — তাই আগের টেস্টের প্রসঙ্গ পরেরটায়
     * রয়ে যেত। ⛔ ফলে ভুলটা **একা চালালে ধরা পড়ত না**, কেবল পুরো
     * সুইটে; আর সেই অস্থিরতাটাই আসল বিপদ ছিল। ⚠️ হুবহু এই জিনিসটাই
     * [[Company]]-তে অডিট বসানোর দিনে ঘটেছিল, আর সমাধানও এক।
     *
     * ── ⭐ কিন্তু এটা কেবল সিডারের সারাই নয় ─────────────────────────
     * ⓘ ব্যবহারকারী-ব্যবস্থাপনা **কোম্পানির স্তরের কাজ**, শাখার নয়।
     * একজন মানুষ কোম্পানিতে ঢোকেন (`company_user` পিভট); শাখা কেবল
     * তাঁর কার্সার কোথায় বসবে। ⚠️ চলতি শাখা বসালে খাতাটা মিথ্যা বলত:
     * নেত্রকোনায় বসে কেউ একজন কর্মী বানালে সারিটা **"নেত্রকোনার
     * ঘটনা"** হয়ে যেত, অথচ কর্মীটি চারটা শাখারই।
     */
    public function auditBranchId(): ?int
    {
        return null;
    }

    /**
     * ⛔ যে কোম্পানির খাতায় সারিটা বসবে — আর সে সত্যিই আছে কি না।
     *
     * ── কেন [[User]]-এর জন্য এই প্রশ্নটা আলাদা ───────────────────────
     * ⓘ প্রায় প্রতিটা অডিটেড সারির নিজের `company_id` আছে, তাই প্রশ্নই
     * ওঠে না। ব্যবহারকারীর নেই — সে `company_user` পিভটে ঝোলে — তাই
     * [[AuditEngine]] **চলতি প্রসঙ্গের** কোম্পানিটা বসায়।
     *
     * ⚠️ আর ঠিক এখানেই [[User]] বাকি সবার থেকে আলাদা: **সে-ই একমাত্র
     * মডেল যে কোম্পানির আগেও জন্মাতে পারে**। `FirstRun::open()`
     * ব্যবহারকারী বানায় আগে (লাইন ~১৪৫), কোম্পানি তার পরে (~২০৩) —
     * কারণ কোম্পানিটা কার, সেটা বলতে একজন মালিক লাগে।
     *
     * ── কী ভাঙে, মেপে দেখা (১২ সেপ্টেম্বর ২০২৬) ─────────────────────
     * প্রসঙ্গটা স্ট্যাটিক, আর সে **রোলব্যাক হওয়া লেনদেনের পরেও বেঁচে
     * থাকে**। ফলে সুইটে আগের পরীক্ষার কোম্পানি-আইডি পরেরটায় রয়ে
     * যেত, অথচ সারিটা আর টেবিলে নেই:
     *
     *     SQLSTATE[23000] … audit_trails_company_id_foreign
     *     insert into `audit_trails` … values (1, …, created, App\Models\User, 5)
     *
     * ⛔ অর্থাৎ **খাতা লেখার চেষ্টাটাই ব্যবহারকারী তৈরি ফেলে দিত**।
     * ⓘ ছয়টা স্থাপত্য-পরীক্ষা এতে লাল হয়েছিল, আর ভুলটা একা চালালে
     * ধরা পড়ত না — কেবল পুরো সুইটে। সেই অস্থিরতাটাই আসল বিপদ।
     *
     * ── ⭐ কেন "না লেখা", "ভুল লেখা" নয় ─────────────────────────────
     * ⓘ `AuditEngine::record()`-এ নিয়মটা আগে থেকেই লেখা: *"কোম্পানি
     * ছাড়া অডিট নয় — বসালে কোন কোম্পানির পর্দায় দেখাবে তার উত্তর
     * থাকত না।"* ⚠️ যে কোম্পানি নেই, তার খাতা তো আরও নেই। এখানে
     * `null` ফেরানো মানে ঐ নিয়মটাই মানা, ব্যতিক্রম নয়।
     *
     * ⚠️ এর একটা দাম আছে, আর সেটা খোলাখুলি লেখা থাকা দরকার: **প্রথম
     * সেটআপের প্রথম ব্যবহারকারীর জন্য কোনো সারি বসে না**, কারণ ঐ
     * মুহূর্তে কোনো কোম্পানিই নেই। ⓘ তাঁর জন্ম `FirstRun` নিজেই
     * ধরে রাখে, আর তিনি একজনই — বাকি প্রতিটা অ্যাকাউন্ট খাতায় ওঠে।
     *
     * ⓘ `withTrashed()` — নরম-মোছা কোম্পানির সারিটা টেবিলে **আছেই**,
     * তাই বিদেশি চাবি সন্তুষ্ট। ওটা বাদ দিলে বন্ধ হয়ে যাওয়া
     * প্রতিষ্ঠানের ব্যবহারকারী-বদলগুলো নীরবে খাতার বাইরে চলে যেত।
     */
    public function auditCompanyId(): ?int
    {
        /*
         * ⛔ প্রসঙ্গ না থাকলে মানুষটার নিজের কোম্পানি — ১৩ সেপ্টেম্বর ২০২৬।
         *
         * ── কেন এই ধাপটা লাগল ───────────────────────────────────────
         * পাসওয়ার্ড রিসেট **অতিথি অবস্থায়** ঘটে: যিনি রিসেট করছেন তিনি
         * তখনো লগইন করেননি, তাই কোনো কোম্পানি বাছাই হয়নি আর
         * `CompanyContext::id()` খালি।
         *
         * ⚠️ কেবল প্রসঙ্গ দেখলে `record()` null পেয়ে **চুপচাপ ফিরে
         * যেত** — অর্থাৎ "কে নিজের পাসওয়ার্ড রিসেট করল" সারিটা কখনো
         * বসত না, আর কেউ টের পেত না, কারণ কিছুই ভাঙত না।
         *
         * ⓘ কিন্তু উত্তরটা হারিয়ে যায়নি — **সারিটা নিজেই জানে**:
         * ব্যবহারকারী কোন কোম্পানিতে বসেন সেটা তাঁর নিজের ঘরে লেখা।
         * ⭐ তাই ক্রমটা এই: চলতি প্রসঙ্গ → তাঁর নিজের চলতি কোম্পানি →
         * তিনি যে কোম্পানিগুলোতে ঢুকতে পারেন তার প্রথমটা।
         *
         * ⚠️ প্রসঙ্গটা **আগে**, আর সেটা ইচ্ছাকৃত: প্রশাসক যখন কাউকে
         * সম্পাদনা করেন তখন সারিটা **প্রশাসক যে খাতায় দাঁড়িয়ে** সেই
         * খাতারই — নাহলে এক কোম্পানিতে বসে অন্য কোম্পানির কাউকে
         * বদলালে সারিটা ভুল পর্দায় গিয়ে বসত।
         */
        $companyId = CompanyContext::id()
            ?? $this->current_company_id
            ?? $this->companies()->orderBy('companies.id')->value('companies.id');

        if ($companyId === null) {
            return null;
        }

        return Company::withTrashed()->whereKey($companyId)->exists() ? (int) $companyId : null;
    }

    /**
     * ⛔ পাসওয়ার্ড রিসেটের চিঠি — ব্যবহারকারীর নিজের ভাষায়।
     *
     * ── কেন Laravel-এর নিজেরটা নয় ───────────────────────────────────
     * ফ্রেমওয়ার্কের `ResetPassword` বিজ্ঞপ্তিটা **কেবল ইংরেজি**, আর
     * তার ছাঁচে ফ্রেমওয়ার্কের নিজের বাক্যও মেশানো থাকে ("If you're
     * having trouble clicking…", "Regards")। ⚠️ ফলে একজন বাংলা
     * ব্যবহারকারীর ইনবক্সে একটা পুরো ইংরেজি চিঠি যেত — আর এই
     * ব্যবস্থার নিয়ম ৯ ঠিক তার উল্টো কথা বলে।
     *
     * ⓘ ভাষাটা নেওয়া হয় **তাঁর নিজের রেকর্ড থেকে**, অনুরোধের চলতি
     * ভাষা থেকে নয়: চিঠিটা লেখা হয় একটা কিউ/অনুরোধের প্রসঙ্গে, কিন্তু
     * পড়া হয় ঘণ্টা পরে তাঁর ফোনে। ⭐ যে ভাষায় তিনি ব্যবস্থাটা চালান,
     * চিঠিটাও সেই ভাষায়।
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PasswordResetLink($token));
    }

    /**
     * ছবির ঠিকানা, না থাকলে null।
     *
     * ফাইলটা মুছে গেলেও কলামে পথ থেকে যেতে পারে (ব্যাকআপ থেকে ফেরানো,
     * হাতে মোছা)। তখন ভাঙা ছবির আইকনের বদলে আদ্যক্ষর দেখানোই ভালো, তাই
     * ফাইলটা আছে কি না দেখে নেওয়া হয়।
     */
    public function avatarUrl(): ?string
    {
        return $this->photoRoute('users.photo', false);
    }

    /**
     * ⭐ ফোনের ছবির ঠিকানা — টোকেন চাওয়া দরজা, পরম (a6, ২০ অক্টোবর ২০২৬)।
     *
     * ⓘ ওয়েবেরটা ([[self::avatarUrl()]]) সেশন-কুকিতে খোলে, ফোনের তা নেই; তাই ফোন পায় `/api/v1/users/{id}/photo`, আর
     * ছবিটা আনে `Authorization: Bearer` সহ। ⛔ দুই ঠিকানাই একই দরজায় যায় — সহকর্মী না হলে ৪০৪ ([[AvatarService::visibleTo()]])।
     */
    public function avatarApiUrl(): ?string
    {
        return $this->photoRoute('api.users.photo', true);
    }

    /**
     * ⛔ ছবি আর `public` ডিস্কের ঠিকানায় নয় — a6, ২০ অক্টোবর ২০২৬।
     *
     * ⚠️ আগে এখানে `/storage/avatars/…` ফিরত, যেটা লগইন ছাড়াই খোলে। এখন পাহারা-দেওয়া দরজা
     * ([[App\Http\Controllers\UserPhotoController]])। ⓘ `v` = পথের ছাপ: ছবি বদলালে ঠিকানা বদলায়, তাই ব্রাউজার
     * পুরনোটা ক্যাশ থেকে দেখায় না — আগের এলোমেলো ফাইলনামের কাজটাই।
     */
    private function photoRoute(string $route, bool $absolute): ?string
    {
        $path = $this->getRawOriginal('avatar_path');

        if (! is_string($path) || $path === '' || ! app(AvatarService::class)->exists($path)) {
            return null;
        }

        return route($route, ['user' => $this->public_id, 'v' => substr(sha1($path), 0, 12)], $absolute);
    }

    /**
     * ⭐ মলাট ছবির ঠিকানা (ওয়েব, আপেক্ষিক) — না থাকলে null (প্রোফাইল পাতা, ২০ নভেম্বর ২০২৬)।
     *
     * ⓘ একই পাহারা: [[App\Http\Controllers\UserCoverController]] → সহকর্মী না হলে ৪০৪।
     */
    public function coverUrl(): ?string
    {
        return $this->coverRoute('users.cover', false);
    }

    /** ⭐ ফোনের মলাট ঠিকানা — টোকেন চাওয়া দরজা, পরম। */
    public function coverApiUrl(): ?string
    {
        return $this->coverRoute('api.users.cover', true);
    }

    private function coverRoute(string $route, bool $absolute): ?string
    {
        $path = $this->getRawOriginal('cover_path');

        if (! is_string($path) || $path === '' || ! app(CoverService::class)->exists($path)) {
            return null;
        }

        return route($route, ['user' => $this->public_id, 'v' => substr(sha1($path), 0, 12)], $absolute);
    }

    /**
     * ছবি না থাকলে যে অক্ষরটা দেখানো হয়।
     *
     * mb_substr, substr নয় — বাংলা নামে প্রথম "অক্ষর" তিন বাইটের, আর
     * substr সেটাকে মাঝখান থেকে কেটে অর্থহীন বাইট ফেরত দিত।
     */
    public function initial(): string
    {
        $name = trim($this->name ?? '');

        return $name === '' ? '?' : mb_strtoupper(mb_substr($name, 0, 1));
    }

    /**
     * যে কোম্পানিগুলোতে এই ব্যবহারকারী ঢুকতে পারে।
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot(['default_branch_id', 'is_active'])
            ->wherePivot('is_active', true)
            ->withTimestamps();
    }

    /**
     * যে কোম্পানিতে প্রবেশ বন্ধ করা হয়েছে (চাকরি ছেড়েছেন, অচল লগইন) — ঢোকার অধিকার নয়, কেবল প্রশাসক যেন তাঁকে খুঁজে আবার খুলতে পারেন।
     *
     * @return BelongsToMany<Company, $this>
     */
    public function closedCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot(['default_branch_id', 'is_active'])
            ->wherePivot('is_active', false)
            ->withTimestamps();
    }

    /**
     * ⭐ কোম্পানিতে ঢোকানো — নতুন সারি, বা আগে বন্ধ করা সারিটা আবার খোলা।
     *
     * ⛔ [[companies()]] কেবল খোলা সারি দেখে; বন্ধ সারির মানুষকে (চাকরি ছেড়েছিলেন, অচল লগইন) সোজা `syncWithoutDetaching()`
     *   দিলে একই সারি দ্বিতীয়বার বসাতে গিয়ে ৫০০ হতো — ২ জানুয়ারি ২০২৭।
     *
     * @param  array<int, int|array<string, mixed>>  $companies  আইডির তালিকা, বা আইডি => পিভটের ঘর
     */
    public function enterCompanies(array $companies): void
    {
        $ids = array_map('intval', is_array(reset($companies)) ? array_keys($companies) : array_values($companies));

        DB::table('company_user')->where('user_id', $this->getKey())->whereIn('company_id', $ids)->where('is_active', false)
            ->update(['is_active' => true, 'updated_at' => now()]);

        $this->companies()->syncWithoutDetaching($companies);
    }

    /** @return BelongsTo<Company, $this> */
    public function currentCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'current_company_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function currentBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'current_branch_id');
    }

    /**
     * ⭐ আঙুল বা মুখের চাবিগুলো — [[PasskeyService]] (লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬)।
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Passkey, $this>
     */
    public function passkeys(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /**
     * ⭐ পর্দায় দেখানোর নাম — ভাষা বাংলা আর বাংলা নাম লেখা থাকলে সেটা, নয়তো `name` (মালিক, ৮ নভেম্বর ২০২৬: "ইউজারের নাম বাংলাতে
     * দেখায় না যদি বাংলা সিলেক্ট করি")। ⓘ `name` নিজে বদলায় না — খোঁজা, লগ, ইমেইল আর ইংরেজি পাতা আগের মতোই সেটা পড়ে।
     */
    public function displayName(): string
    {
        $bn = trim((string) $this->getAttribute('name_bn'));

        return $bn !== '' && str_starts_with(app()->getLocale(), 'bn') ? $bn : (string) $this->name;
    }

    public function canAccessCompany(int $companyId): bool
    {
        // ⛔ বন্ধ কোম্পানিতে ঢোকা নয় — সদস্যপদ থাকলেও (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, SystemAdmin ⛔১)
        return $this->companies()->whereKey($companyId)->where('companies.is_active', true)->exists();
    }

    /**
     * ⭐ ওই কোম্পানিতে এই চাবিটা আছে কি না — চলতি কোম্পানিতে নয় (৩০ সেপ্টেম্বর ২০২৬)।
     *
     * ── ⛔ কেন দরকার হলো ─────────────────────────────────────────────
     * কোম্পানি আর শাখার পর্দা চাবি দেখত **চলতি** কোম্পানিতে, আর অন্য কোম্পানির
     * পাতায় কেবল সদস্যপদ ([[canAccessCompany()]])। A-তে অ্যাডমিন, B-তে সাধারণ
     * সদস্য — A-তে বসে B-র শাখার নাম বদলাতেন, বন্ধ করতেন
     * ([[AKeyInOneCompanyOpenedAnothersBranchesTest]])।
     *
     * ⓘ spatie-র টিম = কোম্পানি, তাই প্রশ্নটা ওই কোম্পানির প্রসঙ্গে বসে করা হয়
     * ([[CompanyContext::forCompany()]] টিম বসায় আর ক্যাশ ছাড়ে), আর প্রসঙ্গ ফেরে।
     * ⚠️ রোল/অনুমতির সম্পর্ক আগের কোম্পানির জন্য তোলা থাকে — দুই দিকেই ফেলে
     * দেওয়া হয়, নাহলে উত্তরটা আগের কোম্পানির হত, বা পরের প্রশ্নটা এই কোম্পানির।
     *
     * ⓘ মালিক প্রতিটা কোম্পানিতে super_admin, তাই তিনি কখনো আটকান না।
     */
    public function canInCompany(int $companyId, string $ability): bool
    {
        if (! $this->canAccessCompany($companyId)) {
            return false;
        }

        $this->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return (bool) CompanyContext::forCompany($companyId, function () use ($ability): bool {
                try {
                    return $this->can($ability);
                } finally {
                    $this->unsetRelation('roles')->unsetRelation('permissions');
                }
            });
        } finally {
            $this->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    /**
     * কোম্পানি বদলানো।
     *
     * পছন্দটা ডাটাবেজে লেখা হয়, সেশনে নয় — DMS-এ এই একটা পার্থক্যের কারণেই
     * সুইচ পাতা রিলোড করলেই মুছে যেত। রেকর্ডে থাকলে অন্য ডিভাইসে লগইন করলেও
     * ব্যবহারকারী যেখানে ছিল সেখানেই ফেরে (সেকশন ১৫.১৫)।
     *
     * শাখাও একসাথে বদলাতে হয়: আগের কোম্পানির শাখা ধরে রাখলে পরের এন্ট্রি
     * ভুল কোম্পানির শাখায় বসত।
     */
    public function switchCompany(int $companyId, ?int $branchId = null): void
    {
        /*
         * অস্বীকারটা ব্যবহারকারীর ভাষায়, ভাঙা ৫০০ পাতায় নয়।
         *
         * ── কী ভাঙা ছিল (২ সেপ্টেম্বর ২০২৬) ─────────────────────────
         * এখানে `RuntimeException` ছিল, অর্থাৎ পর্দায় একটা ৫০০। কিন্তু
         * এটা ব্যবস্থার ভুল নয় — **এটা স্বাভাবিক ঘটনা**: কারও ট্যাব
         * খোলা ছিল, ইতিমধ্যে তাঁকে ওই কোম্পানি থেকে সরিয়ে দেওয়া
         * হয়েছে, আর তিনি পুরনো তালিকা থেকেই বেছেছেন।
         *
         * তিনি দেখতেন "কিছু একটা ভেঙে গেছে", অথচ আসল কথাটা ছিল
         * "আপনার আর ওখানে ঢোকার অধিকার নেই" — দুইটা সম্পূর্ণ আলাদা
         * খবর, আর দ্বিতীয়টা তিনি নিজে সামলাতে পারতেন।
         *
         * ── কেন `ValidationException`, `abort(403)` নয় ──────────────
         * ৪০৩ একটা খালি ত্রুটি-পাতা; ব্যবহারকারী যেখানে ছিলেন সেখান
         * থেকে ছিটকে যেতেন। ValidationException তাঁকে ওই পাতাতেই রাখে
         * আর ঘরের পাশে কারণটা লেখে — আর সেটাই তিনি করতে পারেন এমন
         * কাজের (রিফ্রেশ করে আবার বাছা) সবচেয়ে কাছের জায়গা।
         *
         * ── একটা পার্শ্বফল, যেটা কাম্য ──────────────────────────────
         * `ValidationException` [[ErrorJournal]]-এর "ভুল নয়" তালিকায়
         * পড়ে। আগে প্রতিটা বাসি ট্যাব ভুলের খাতায় একটা সারি বসাত —
         * অর্থাৎ যে খাতাটা আসল ভাঙন দেখানোর জন্য, সেটাই ভরে যেত
         * ব্যবস্থা ঠিক কাজ করার প্রমাণে।
         */
        if (! $this->canAccessCompany($companyId)) {
            throw ValidationException::withMessages([
                'company_id' => __('core.company.no_access'),
            ]);
        }

        $company = Company::query()->findOrFail($companyId);

        if ($branchId !== null) {
            $belongs = Branch::acrossAllCompanies()
                ->whereKey($branchId)
                ->where('company_id', $companyId)
                ->exists();

            if (! $belongs) {
                throw ValidationException::withMessages([
                    'branch_id' => __('core.company.branch_elsewhere'),
                ]);
            }

            /*
             * ⛔ শাখাটা মানুষটার অধিকারের ভিতরে কি না — ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ উপরের যাচাই কেবল দেখে শাখাটা ঐ কোম্পানির কি না। ⚠️ ফলে এক
             * শাখায় বাঁধা কর্মী (`DataScope`-এর `branch` সারি) ঠিকানা দিয়ে
             * পাঠিয়ে অন্য শাখায় ঢুকে পড়তে পারতেন — সুইচারে বোতাম না থাকলেও।
             * ⭐ অধিকার মাপা হয় **লক্ষ্য কোম্পানির** প্রসঙ্গে, চলতিটার নয়।
             */
            $allowed = CompanyContext::forCompany(
                $companyId,
                fn () => app(DataScope::class)->idsFor($this, UserDataScope::BRANCH),
            );

            if ($allowed !== null && ! in_array((int) $branchId, $allowed, true)) {
                throw ValidationException::withMessages([
                    'branch_id' => __('core.company.branch_not_yours'),
                ]);
            }
        } else {
            $pivotBranch = $this->companies()->whereKey($companyId)->first()?->pivot->getAttribute('default_branch_id');

            $branchId = $pivotBranch ?? CompanyContext::forCompany(
                $companyId,
                fn () => $company->defaultBranch()?->id,
            );

            /*
             * ⓘ ডিফল্ট শাখা মানুষটার অধিকারের বাইরে হলে তাঁর প্রথম অনুমোদিত
             * শাখা — ⛔ নাহলে কোম্পানি বদলানোর পথেই তিনি নিষিদ্ধ শাখায় বসতেন।
             */
            $allowed = CompanyContext::forCompany(
                $companyId,
                fn () => app(DataScope::class)->idsFor($this, UserDataScope::BRANCH),
            );

            if ($allowed !== null && ! in_array((int) $branchId, $allowed, true)) {
                // ⛔ দেয়ালের ভেতরে ডিপো না থাকলে তালিকা খালি (১২ নভেম্বর ২০২৬) — তখন কোনো শাখা নয়, ৫০০ নয় (Mac run of fa86dd536)
                $branchId = $allowed[0] ?? null;
            }
        }

        $this->forceFill([
            'current_company_id' => $companyId,
            'current_branch_id' => $branchId,
        ])->save();

        CompanyContext::set($companyId, $branchId);
    }
}

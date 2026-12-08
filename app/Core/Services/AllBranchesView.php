<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * ⛔ "সব শাখা" = কেবল দেখা, লেখা নয় — মালিকের চূড়ান্ত সিদ্ধান্ত, ২০ নভেম্বর ২০২৬।
 *
 * ── কী ঘটেছিল ────────────────────────────────────────────────────────
 * উপরে "সব শাখা" বাছা থাকলে কেবল **দেখা** বদলায়; নতুন কাগজ বসে মানুষটার লুকানো কাজের শাখায় (`users.current_branch_id`,
 * [[WorkspaceController::switchBranch()]], [[FormBranchPin]])। লাইভে আদায় Super-এর বদলে TD-তে বসল, তারপর আবার লেখা হলো।
 *
 * ── ⭐ নিয়ম (সবার — মালিক, CEO, যাঁর নাগালে একাধিক শাখা) ────────────────────
 * "সব শাখা"-তে দেখা চলে (তালিকা, রিপোর্ট, কাগজ, ড্যাশবোর্ড), লেখা নয় — তৈরি, বদল, পোস্ট, বাতিল, মোছা কিছুই না।
 * ছাড় কেবল [[ALLOWED]]-এর দরজাগুলো (অনুমোদনের সিদ্ধান্ত — কাগজের শাখা আগেই বাঁধা; শাখা/কোম্পানি বদল; নিজের পছন্দ …)।
 * ⓘ যাঁর নাগালে একটাই শাখা, তাঁর "সব" মানে সেই শাখাই — তাঁকে থামানো হয় না।
 *
 * ⓘ সার্ভারের পাহারা [[RefusesWritesInAllBranchesView]]; পাতায় চিহ্ন আর ধূসর বোতাম খোলস থেকে ([[all-branches-view.js]])।
 */
final class AllBranchesView
{
    /**
     * ⭐ "সব শাখা"-তেও যে দরজাগুলো খোলা — রুটের নাম ধরে, হাতে দেখা তালিকা (ঢিলা ছাঁচ নয়)।
     *
     * ⓘ GET কখনো থামে না (দেখা, খোঁজা, ছাপা, CSV/PDF) — তাই এখানে কেবল লেখার পদ্ধতির (POST/PUT/PATCH/DELETE) দরজা।
     * ⚠️ নতুন দরজা এখানে না থাকলে "সব শাখা"-তে থামে — সেটাই নিরাপদ দিক।
     *
     * @var list<string>
     */
    public const ALLOWED = [
        // ── দেখা বদলানো আর বেরোনো — এগুলো ছাড়া "সব শাখা" থেকে বেরোনোর পথই থাকত না
        'logout',
        'company.switch',
        'branch.switch',
        'executive.open',                       // সংখ্যা থেকে উৎসে — কোম্পানি/শাখা বদলে পাতা
        'executive.refresh',                    // মালিকের পর্দার সংখ্যা নতুন করে গোনা — কোনো কাগজ নয়

        // ── অনুমোদনের সিদ্ধান্ত — কাগজের শাখা আগেই বাঁধা (SAP/D365-এর একই রীতি)
        'approval.inbox.approve',
        'approval.inbox.confirm_all',
        'approval.inbox.reject',
        'approval.inbox.send_back',
        'approval.inbox.forward',
        'approval.inbox.withdraw',
        'approval.inbox.bulk',
        'accounts.count.approve',
        'finance.insurance.claim.approve',
        'finance.insurance.claim.reject',
        'hr.leave.approve',
        'hr.leave.reject',
        'inventory.count.approve',
        'promotion.approve',
        'promotion.send_back',
        'promotion.withdraw',
        'purchase.requisition.approve',
        'purchase.payment_schedule.sign_all',
        'purchase.bulk.approve',                // তালিকার একসাথে অনুমোদন — একটা একটা অনুমোদনের একই দরজা ([[BulkRun::approve()]])
        'sales.bulk.approve',
        'sales.quotation.approve',
        'sales.quotation.reject',
        'supplier.bank.sign',
        'supplier.bank.reject',
        'supplier.bank.withdraw',
        'system_admin.setting-change.sign',
        'system_admin.setting-change.reject',
        'system_admin.notice.sign',

        // ── নিজের জিনিস — প্রোফাইল, চেহারা, ভাষা, দুই ধাপ, নিজের সেশন
        'profile.update',
        'profile.avatar',
        'profile.avatar.remove',
        'profile.password',
        'profile.email.request',
        'appearance.save',
        'locale.switch',
        'theme.switch',
        // ⓘ লিকুইড গ্লাসের নিজের ছবি আর কাচ — নিজের চেহারা, ব্যবসার কাগজ নয় (demo-তে সব শাখা দেখায় ৪০৯ পেত, ২ ডিসেম্বর)
        'look.glass',
        'home.layout',
        'rail.layout',
        'mfa.begin',
        'mfa.confirm',
        'mfa.destroy',
        // ⓘ লগইনের নতুন নিজের দরজা (লগইনের নমুনা ৭ ডিসেম্বর ২০২৬) — আঙুল/মুখ, ব্যাকআপ কোড, আমার ডিভাইস, আর "আছি"।
        //    ⛔ demo, ৮ ডিসেম্বর: "সব শাখা"-তে "যোগ করুন" ৪০৯ পেত; আর `idle.alive` ৪০৯ পেলে কাজ চলতে চলতেই বের করে দিত।
        'mfa.codes',
        'passkey.later',
        'passkey.never',
        'passkey.options',
        'passkey.store',
        'me.passkeys.forget',
        'me.devices.sign_out',
        'me.computers.forget',
        'idle.alive',
        // ⓘ নিজের নিষ্ক্রিয়তার মিনিট — নিজের সারি, কোনো শাখার কাগজ নয় (৮ ডিসেম্বর ২০২৬)
        'me.idle',
        // ⓘ নিজের Google / Microsoft / SSO জোড়া ও খোলা — নিজের সারি, কোনো শাখার কাগজ নয় (৮ ডিসেম্বর ২০২৬; [[SingleSignOn]])
        'me.sso.link',
        'me.sso.unlink',
        // ⓘ ফোনে QR-এর অনুমোদন — নিজের ঢোকা, ব্যবসার কাগজ নয় (লগইনের নমুনা, পর্দা ২২)
        'qr.approve',
        'qr.deny',
        'governance.session.others',
        'governance.session.destroy',
        'system_admin.look.preview',
        'system_admin.look.preview.stop',

        // ── খবর আর পপআপ — পড়া, সরানো, পরে দেখানো
        'notifications.read',
        'notifications.read-all',
        'notifications.bulk',
        'notifications.archive',
        'notifications.banner.close',
        'notifications.push.subscribe',
        'notifications.push.unsubscribe',
        'notifications.settings.update',
        'notification.quiet.save',
        // ⓘ পার্টিকে বার্তা — কোম্পানির নিয়ম, কোনো শাখার কাগজ নয় (ধাপ ৩, ২৩ নভেম্বর ২০২৬)
        'notification.party_roads.save',
        'notification.party_roads.check',
        'notification.party_auto.save',
        'notification.party_auto.optout.store',
        'notification.party_auto.optout.destroy',
        'governance.error.acknowledge',
        'governance.error.acknowledge_all',
        'system_admin.notice.dismiss',
        'executive.dayclose.snooze',

        // ── তালিকার সংরক্ষিত দৃশ্য, কোপাইলটের প্রশ্ন, কাগজ পাঠানো (ছাপার মতোই — কিছু লেখে না)
        'views.store',
        'views.default',
        'views.destroy',
        'assistant.quick',
        'assistant.dismiss',
        'assistant.feedback',
        'paper.share',
        'paper.revoke',
        'paper.whatsapp',
        'paper.sms',
        // ⓘ ভাউচারের "খাতায় যা যাবে"/হিসাবের সারাংশ — কেবল হিসাব, কিছুই লেখে না ([[VoucherController::simulate()]]); "সব শাখা"-তে
        //    জাবেদার ফর্ম খুললেই প্রতিটা প্রিভিউ ৪০৯ পেত, কনসোলে লাল (demo, ৫ ডিসেম্বর ২০২৬)। জমা নিজে আগের মতোই থামে।
        'accounts.voucher.simulate',

        // ── বার্তা ও কল — সহকর্মীর সাথে কথা, কোনো শাখার কাগজ বা হিসাব নয় (মালিক, ২৩ নভেম্বর ২০২৬: "ওয়েবে বার্তা লেখা যায় না" —
        //    "সব শাখা"-তে পাঠানো 409 পাচ্ছিল, তাই কথোপকথন খুলত না আর লেখার ঘর দেখাত না)। ওয়েবের দুই রাস্তা আর ফোনের API একসাথে।
        'messaging.audit.open',
        'messaging.x.send', 'messaging.x.direct', 'messaging.x.groups', 'messaging.x.members.add', 'messaging.x.forward', 'messaging.x.papers',
        'messaging.x.read', 'messaging.x.typing', 'messaging.x.mute', 'messaging.x.message.delete',
        'messaging.x.calls.start', 'messaging.x.calls.answer', 'messaging.x.calls.decline', 'messaging.x.calls.end',
        // ⓘ মিটিং (২৪ নভেম্বর ২০২৬) — একই কারণ; LiveKit-এর খবর সার্ভার পাঠায়, মানুষ নয়
        'messaging.x.meetings.start', 'messaging.x.meetings.join', 'messaging.x.meetings.renew', 'messaging.x.meetings.leave',
        'messaging.x.meetings.decline', 'messaging.x.meetings.end', 'messaging.x.meetings.invite', 'messaging.x.meetings.lobby',
        'messaging.x.meetings.remove', 'messaging.x.meetings.role', 'messaging.x.meetings.set', 'messaging.x.meetings.mute',
        'messaging.x.meetings.share', 'messaging.x.meetings.stop_share', 'api.messaging.livekit.webhook',
        'api.messaging.send', 'api.messaging.direct', 'api.messaging.groups', 'api.messaging.members.add', 'api.messaging.forward', 'api.messaging.papers',
        'api.messaging.read', 'api.messaging.delivered', 'api.messaging.typing', 'api.messaging.mute', 'api.messaging.message.delete',
        'api.messaging.calls.start', 'api.messaging.calls.answer', 'api.messaging.calls.decline', 'api.messaging.calls.end',
    ];

    public function __construct(private readonly DataScope $scope) {}

    /**
     * এই মানুষ এখন "সব শাখা" দেখছেন, আর তাঁর নাগালে একাধিক শাখা — অর্থাৎ লেখা বন্ধ।
     *
     * ⓘ তিনটা শর্ত, তিনটাই দরকার: কর্মী (কোম্পানির প্রসঙ্গসহ), `view_all_branches`, নাগালে একের বেশি চালু শাখা — শেষেরটা
     * সুইচারের "সব শাখা" লেখার একই হিসাব ([[ShellFacts::branchLabel()]], [[shell.company-switcher]])।
     * ⓘ সুইচ `abos.branch_pin.all_branches_read_only` বন্ধ হলে কখনো নয় — পরীক্ষার ঘর ([[TestCase]]) আর জরুরি অবস্থার জন্য।
     */
    public function on(mixed $user): bool
    {
        if (! (bool) config('abos.branch_pin.all_branches_read_only', true)) {
            return false;
        }

        $companyId = CompanyContext::id();

        if (! $user instanceof User || $companyId === null || ! (bool) ($user->view_all_branches ?? true)) {
            return false;
        }

        return $this->severalInReach($user, $companyId);
    }

    /**
     * ⭐ একটা শাখা বাছা থাকলে ফর্মের মাথার লাইনের শাখার নাম — "আপনি এখন X শাখায় লিখছেন" (মালিক, ২০ নভেম্বর ২০২৬)।
     *
     * ⓘ কেবল যাঁর নাগালে একাধিক শাখা (একটা হলে প্রশ্নই নেই), আর কেবল নতুন/বদলের ফর্মে (`*.create`, `*.edit`)।
     * ⓘ নামটা কাজের শাখার ([[CompanyContext::branchId()]]) — নতুন কাগজ যেখানে বসে, ছাপও সেটাই ([[FormBranchPin::stamp()]])।
     */
    public function writingBranch(mixed $user, ?string $routeName): ?string
    {
        $companyId = CompanyContext::id();
        $branchId = CompanyContext::branchId();
        $route = (string) $routeName;

        if (! $user instanceof User || $companyId === null || $branchId === null
            || (bool) ($user->view_all_branches ?? true)
            || ! (str_ends_with($route, '.create') || str_ends_with($route, '.edit'))
            || ! $this->severalInReach($user, $companyId)) {
            return null;
        }

        return Branch::query()->whereKey($branchId)->first()?->name();
    }

    /**
     * ⓘ উত্তরটা অনুরোধের গায়ে রাখা — তালিকার প্রতিটা সারির মেনু ([[ui.paper-row-menu]]) জিজ্ঞেস করে, প্রশ্ন একবারই; পরের
     * অনুরোধে (নাগাল বদলালে) আবার তাজা। ⚠️ বস্তুর নিজের জমায় নয় — `app()` প্রতিবার নতুন বস্তু দেয়।
     */
    private function severalInReach(User $user, int $companyId): bool
    {
        $key = 'abos.branches_in_reach.'.$companyId.':'.$user->getKey();
        $attributes = app()->bound('request') ? request()->attributes : null;

        if ($attributes !== null && $attributes->has($key)) {
            return (bool) $attributes->get($key);
        }

        $several = $this->reachableBranches($user) > 1;
        $attributes?->set($key, $several);

        return $several;
    }

    /** এই দরজা "সব শাখা"-তেও খোলা কি না — GET/HEAD/OPTIONS সবসময়, বাকিগুলো কেবল [[ALLOWED]]-এ থাকলে। */
    public function lets(Request $request): bool
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        return self::opens((string) $request->route()?->getName());
    }

    /**
     * ⭐ নামটা "সব শাখা"-তে খোলা কি না — হাতে দেখা [[ALLOWED]], আর গোটা কোম্পানির প্রশাসন: ব্যবহারকারী, ভূমিকা, সেটিংস,
     * শাখা-কোম্পানি, নোটিশ, রূপ — কোনো শাখার কাগজ বা হিসাব নয় (মালিক, ২৩ নভেম্বর ২০২৬, "ok")।
     * ⛔ পুরনো খাতা থেকে আনা (`system_admin.import.*`) বাদ — সেটা শাখার কাগজ লেখে।
     */
    public static function opens(string $name): bool
    {
        if (in_array($name, self::ALLOWED, true)) {
            return true;
        }

        return str_starts_with($name, 'system_admin.') && ! str_starts_with($name, 'system_admin.import');
    }

    /**
     * ⭐ খোলা দরজাগুলোর ঠিকানার ছাঁচ — পাতার JS এটা দেখেই ফর্ম ধূসর করে বা ছাড়ে ([[all-branches-view.js]])।
     *
     * ⓘ একটাই তালিকা দুই জায়গায়: সার্ভার নাম মেলায়, পাতা ঠিকানা — `{param}` যেকোনো এক টুকরো।
     *
     * @return list<string>
     */
    public function allowedPathPatterns(): array
    {
        $routes = app('router')->getRoutes();
        $patterns = [];

        $names = self::ALLOWED;
        foreach ($routes->getRoutes() as $any) {
            $anyName = (string) $any->getName();
            if ($anyName !== '' && ! in_array($anyName, self::ALLOWED, true) && self::opens($anyName)) {
                $names[] = $anyName;
            }
        }

        foreach ($names as $name) {
            $route = $routes->getByName($name);

            if (! $route instanceof Route) {
                continue;
            }

            $uri = '/'.ltrim($route->uri(), '/');
            $quoted = preg_quote($uri === '/' ? '/' : rtrim($uri, '/'), '#');
            $patterns[] = '^'.(string) preg_replace('#\\\\\{[^}]+\\\\\}#', '[^/]+', $quoted).'/?$';
        }

        return array_values(array_unique($patterns));
    }

    /** নাগালের চালু শাখা কয়টা — সুইচারের তালিকার একই প্রশ্ন ([[ShellFacts::branches()]])। */
    private function reachableBranches(User $user): int
    {
        $allowed = $this->scope->idsFor($user, UserDataScope::BRANCH);

        return Branch::query()
            ->where('is_active', true)
            ->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))
            ->count();
    }
}

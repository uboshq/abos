<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Platform\ViewAs;
use App\Core\Services\LoginJournal;
use App\Core\Services\SettingsService;
use App\Models\LoginAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ Work only from the office network - each company's own rule (platform and system admin plan of 15 Dec 2026, step B: "IP সীমা";
 *   built 30 Dec 2026). SAP, Dynamics 365 and Salesforce offer the same as "trusted IP ranges".
 *
 * ⓘ Off until a company writes its first address ([[LoginWaysController::saveNetworks()]]): an empty list refuses nobody.
 * ⓘ Asked on every request once the company is known ([[ResolveCompanyContext]]), web and phone alike - asking only at the login
 *   page would leave a session opened in the office working at home all night.
 * ⛔ Nobody is signed out: a person of two companies may still switch to the other one, and a phone keeps the work it has not
 *   sent yet. The answer is 403 with the reason, never the general "no permission".
 *
 * Who is not held: the key `system_admin.login.anywhere` (the owner and the business admin always hold it, [[PermissionSyncer]]),
 * and a support visit the company was asked for ([[ViewAs]]).
 */
final class OfficeNetwork
{
    /** The company's addresses, one on a line: 203.0.113.7 or 203.0.113.0/24, IPv6 too. */
    public const NETWORKS = 'security.login.networks';

    public const KEY = 'system_admin.login.anywhere';

    public const MOST = 50;

    /** A wider range than this is not an office but a country - 0.0.0.0/0 would look switched on and hold nobody. */
    private const WIDEST_V4 = 16;

    private const WIDEST_V6 = 32;

    /** Doors that stay open: leaving, the other company, the language. */
    private const OPEN_ROUTES = ['logout', 'company.switch', 'locale.switch'];

    public function __construct(private readonly SettingsService $settings, private readonly LoginJournal $journal) {}

    /** @return list<string> */
    public function here(): array
    {
        return self::read((string) $this->settings->get(self::NETWORKS, ''))['good'];
    }

    /**
     * What somebody typed, line by line (a comma parts two addresses as well).
     *
     * @return array{good: list<string>, bad: list<string>}
     */
    public static function read(string $typed): array
    {
        $good = $bad = [];

        foreach (preg_split('/[\s,;]+/', $typed, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $one) {
            if (self::isNetwork($one)) {
                $good[strtolower($one)] = true;
            } else {
                $bad[$one] = true;
            }
        }

        return ['good' => array_map('strval', array_keys($good)), 'bad' => array_map('strval', array_keys($bad))];
    }

    /** @param list<string> $networks */
    public static function holds(array $networks, ?string $ip): bool
    {
        return $ip !== null && $networks !== [] && IpUtils::checkIp($ip, $networks);
    }

    /** The refusal, or null when this person may work from where they are. The company must already be in context. */
    public function refusal(Request $request, User $user): ?Response
    {
        $networks = $this->here();

        if ($networks === [] || self::holds($networks, $request->ip())
            || $request->routeIs(...self::OPEN_ROUTES) || ViewAs::active($request) || $user->can(self::KEY)) {
            return null;
        }

        $this->note($request, $user);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => __('auth.office_only.body'), 'code' => 'office_network'], 403);
        }

        return response()->view('errors.office-only', [
            'others' => $user->companies()->where('companies.is_active', true)
                ->where('companies.id', '!=', $user->current_company_id)->orderBy('companies.id')->get(),
        ], 403);
    }

    /** One line an hour for a person and an address - a phone asks every minute, and the login book is read by people. */
    private function note(Request $request, User $user): void
    {
        $once = 'login:office-only:'.$user->getKey().':'.$user->current_company_id.':'.sha1((string) $request->ip());

        if (Cache::add($once, true, now()->addHour())) {
            $this->journal->failed((string) ($user->login_id ?: ($user->email ?: $user->name)), $user, LoginAttempt::OUTSIDE_OFFICE);
        }
    }

    private static function isNetwork(string $one): bool
    {
        [$ip, $bits] = array_pad(explode('/', $one, 2), 2, null);

        $v4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;

        if (! $v4 && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return false;
        }

        return $bits === null
            || (ctype_digit($bits) && (int) $bits >= ($v4 ? self::WIDEST_V4 : self::WIDEST_V6) && (int) $bits <= ($v4 ? 32 : 128));
    }
}

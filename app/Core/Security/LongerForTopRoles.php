<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ পাসওয়ার্ডের দৈর্ঘ্য: সাধারণ ইউজার অন্তত ৮, বড় ক্ষমতার লোক অন্তত ১২ — মালিক, ১৬ ডিসেম্বর ২০২৬
 *   ("৮ অক্ষর হলে তো এনাফ"; NIST SP 800-63B ও OWASP: ব্যবহারকারীর নিজের পাসওয়ার্ড কমপক্ষে ৮,
 *   সাথে ফাঁসের তালিকা আর লগইন-তালা — দুটোই আগে থেকে আছে)।
 *
 * ⓘ প্রতিটা দরজায় `Password::min(8)->letters()->numbers()->uncompromised()` মেঝে হিসেবে থাকে
 *   ([[NoDoorIsWeakerThanTheStaffDoorTest]]); এই নিয়মটা তার উপরে বসে:
 *   · প্ল্যাটফর্মের লোক (platform_role) বা কোনো কোম্পানির সুপার অ্যাডমিন → অন্তত TOP (১২)
 *   · সেটিংস `security.password_min` / `security.password_min_top` কেবল **বাড়াতে** পারে, মেঝের নিচে নামাতে নয়।
 */
final class LongerForTopRoles implements ValidationRule
{
    public const FLOOR = 8;

    public const TOP = 12;

    /** @param  bool  $top  দরজাটাই বড় ক্ষমতার (প্রথম মালিক, নতুন কোম্পানির সাইন-আপ) */
    public function __construct(private readonly ?User $user = null, private readonly bool $top = false) {}

    public static function for(?User $user, bool $top = false): self
    {
        return new self($user, $top);
    }

    public function minimum(): int
    {
        $settings = app(SettingsService::class);

        return $this->top || self::isTop($this->user)
            ? max(self::TOP, (int) $settings->get('security.password_min_top', self::TOP))
            : max(self::FLOOR, (int) $settings->get('security.password_min', self::FLOOR));
    }

    public static function isTop(?User $user): bool
    {
        if ($user === null || ! $user->exists) {
            return false;
        }
        if (filled($user->platform_role ?? null)) {
            return true;
        }

        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('roles.name', PermissionSyncer::SUPER_ADMIN_ROLE)
            ->exists();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $min = $this->minimum();
        if (mb_strlen((string) $value) < $min) {
            $fail('validation.min.string')->translate(['min' => (string) $min]);
        }
    }
}

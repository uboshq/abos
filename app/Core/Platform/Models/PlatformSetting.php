<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * ⭐ প্ল্যাটফর্মের সেটিং — চাবি/মান; না থাকলে DEFAULTS। বদল কাজের খাতায় (PlatformSettingsController)।
 */
final class PlatformSetting extends Model
{
    use \App\Core\Concerns\IsAudited;

    protected $fillable = ['key', 'value', 'updated_by'];

    /** ⓘ ঘর => [ডিফল্ট, ধরন] — ধরন: int | text | email | phone | select:a,b */
    public const FIELDS = [
        'due_days' => ['10', 'int'],
        'remind_before_days' => ['3', 'int'],
        'remind_after_days' => ['3', 'int'],
        'warn_after_days' => ['15', 'int'],
        'suspend_after_days' => ['30', 'int'],
        'auto_suspend' => ['0', 'select:0,1'],
        'two_person' => ['0', 'select:0,1'],
        'seller_name' => ['', 'text'],
        'seller_address' => ['', 'text'],
        'seller_bin' => ['', 'text'],
        'seller_phone' => ['', 'phone'],
        'seller_email' => ['', 'email'],
        'pay_instructions' => ['', 'text'],
        'voice_provider' => ['log', 'select:log,http'],
        'voice_http_url' => ['', 'text'],
        'voice_sender' => ['', 'text'],
    ];

    public static function get(string $key): string
    {
        $all = Cache::remember('platform-settings', 300, fn () => self::query()->pluck('value', 'key')->all());
        $v = $all[$key] ?? null;

        return $v === null || $v === '' ? (string) (self::FIELDS[$key][0] ?? '') : (string) $v;
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function forget(): void
    {
        Cache::forget('platform-settings');
    }
}

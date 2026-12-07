<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⛔ One look at the server screen — who, as what, which host, from where (owner, 7 Dec 2026: every view is logged).
 *
 * ⓘ `company_id` is the company the viewer was in; the platform admin's looks at a customer's server are kept under the
 *   company they were in, and shown to the customer too ([[ViewLog::forCompany()]]).
 *
 * @property int $company_id
 * @property int $user_id
 * @property string $as_level
 * @property string|null $host
 * @property string|null $ip
 * @property \Illuminate\Support\Carbon $viewed_at
 */
class ServerView extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $table = 'srv_views';

    protected $fillable = ['company_id', 'user_id', 'as_level', 'host', 'ip', 'viewed_at'];

    protected function casts(): array
    {
        return ['viewed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

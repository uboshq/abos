<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * একটা সংযুক্ত কাগজ।
 *
 * তালিকা দেখানোর সময় ফাইলের বিষয়বস্তু আসে না — শুধু মেটাডাটা। DMS-এ
 * ফাইলটা base64 হয়ে একই টেবিলে বসত, তাই তালিকা আর বিস্তারিতকে আলাদা করতে
 * হয়েছিল। এখানে ফাইল ডিস্কে, তাই সমস্যাটাই নেই।
 */
class Attachment extends Model
{
    use BelongsToCompany;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'source_module', 'source_entity', 'source_entity_id',
        'original_name', 'stored_path', 'mime_type', 'extension',
        'size_bytes', 'checksum', 'fingerprint', 'version', 'replaces_id', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'version' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<self, $this> */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function scopeFor(Builder $query, string $module, string $entity, int $entityId): Builder
    {
        return $query->where('source_module', $module)
            ->where('source_entity', $entity)
            ->where('source_entity_id', $entityId);
    }

    /** শুধু সর্বশেষ সংস্করণ — পুরনোগুলো ইতিহাসে থাকে। */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNotIn('id', function ($sub) {
            $sub->select('replaces_id')->from('attachments')->whereNotNull('replaces_id');
        });
    }

    public function humanSize(): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max(0, (int) $this->size_bytes);
        $unit = 0;
        $per = 1;

        while ($bytes >= $per * 1024 && $unit < count($units) - 1) {
            $per *= 1024;
            $unit++;
        }

        if ($unit === 0) {
            return $bytes.' '.$units[0];
        }

        // ⓘ এক দশমিকে, পূর্ণ সংখ্যার অঙ্কে — আধা উপরে (আগের round()-এর মতো), float নয় (fc20)
        $tenths = intdiv($bytes * 10 + intdiv($per, 2), $per);

        return intdiv($tenths, 10).($tenths % 10 === 0 ? '' : '.'.($tenths % 10)).' '.$units[$unit];
    }
}

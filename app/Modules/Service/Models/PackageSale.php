<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — গ্রাহকের কেনা প্যাকেজ: কয়বার বাকি, কবে পর্যন্ত ([[PackageDesk]])।
 *
 * ⛔ এক গ্রাহক-ID, তার শাখায় — অন্য শাখার একই মানুষের কাজে চলে না (মালিকের নিয়ম, ১২ ডিসেম্বর)।
 * ⓘ অবস্থা: waiting (ছাড়ের সইয়ের অপেক্ষা) → active → used_up / expired; সইয়ে "না" হলে cancelled।
 */
class PackageSale extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use \App\Core\Concerns\ScopedToUserDealers; // ⓘ sv24a — বিক্রয়কর্মী অন্যের ডিলারের প্যাকেজ খুলতে পারেন না

    public const STATES = ['waiting', 'active', 'used_up', 'expired', 'cancelled'];

    protected $table = 'svc_package_sales';

    protected $fillable = ['company_id', 'branch_id', 'customer_id', 'package_id', 'uses_total', 'uses_left', 'list_price', 'discount', 'price',
        'money_account_id', 'status', 'expires_on', 'sale_voucher_id', 'close_voucher_id', 'note', 'sold_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['uses_total' => 'integer', 'uses_left' => 'integer', 'expires_on' => 'date', 'approved_at' => 'datetime',
            'list_price' => 'decimal:4', 'discount' => 'decimal:4', 'price' => 'decimal:4'];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'package_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withoutGlobalScopes();
    }

    /** @return HasMany<PackageUse, $this> */
    public function uses(): HasMany
    {
        return $this->hasMany(PackageUse::class, 'package_sale_id');
    }

    public function drillDocumentNo(): string
    {
        return 'PKG-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function drillLabel(): string
    {
        return __('service::field.package_paper');
    }

    /** ⭐ সইকারী যা দেখে সই দেবেন — কোন গ্রাহক, কোন প্যাকেজ, তালিকার দাম, ছাড়, যা নেওয়া হবে ([[ShowsItselfForSigning]]) */
    public function signingSheet(): array
    {
        $money = fn ($v): string => \App\Core\Support\Money::format($v);

        return [
            'facts' => [
                ['label' => __('service::field.package_customer'), 'value' => (string) ($this->customer?->name() ?? '')],
                ['label' => __('service::field.package'), 'value' => (string) ($this->package?->name() ?? '')],
                ['label' => __('service::field.package_uses'), 'value' => (string) $this->uses_total],
            ],
            'columns' => [
                ['key' => 'what', 'label' => __('service::field.package')],
                ['key' => 'list', 'label' => __('service::field.package_list_price'), 'numeric' => true],
                ['key' => 'discount', 'label' => __('service::field.package_discount'), 'numeric' => true],
                ['key' => 'price', 'label' => __('service::field.package_price'), 'numeric' => true],
            ],
            'rows' => [[
                'what' => (string) ($this->package?->name() ?? ''),
                'list' => $money($this->list_price),
                'discount' => $money($this->discount),
                'price' => $money($this->price),
            ]],
            'party' => ['type' => 'customer', 'id' => (int) $this->customer_id],
        ];
    }
}

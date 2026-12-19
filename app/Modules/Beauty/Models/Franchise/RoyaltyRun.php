<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Franchise;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — এক চুক্তির এক মাসের রয়্যালটি; draft → approved → invoiced (দুই খাতায় চালান)। */
class RoyaltyRun extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_royalty_runs';

    protected $fillable = ['company_id', 'agreement_id', 'period', 'net_sales', 'royalty', 'marketing', 'master_share', 'vat', 'wht', 'total_due', 'workings', 'state', 'sales_invoice_id', 'approved_by', 'approved_at', 'created_by', 'franchisor_voucher_id', 'franchisee_voucher_id', 'invoiced_at', 'master_voucher_id', 'head_office_voucher_id'];

    protected function casts(): array
    {
        return ['net_sales' => 'decimal:4', 'royalty' => 'decimal:4', 'marketing' => 'decimal:4', 'master_share' => 'decimal:4', 'vat' => 'decimal:4', 'wht' => 'decimal:4', 'total_due' => 'decimal:4', 'workings' => 'array', 'approved_at' => 'datetime', 'invoiced_at' => 'datetime'];
    }

    public const STATES = ['draft', 'approved', 'invoiced'];

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(FranchiseAgreement::class, 'agreement_id');
    }
}

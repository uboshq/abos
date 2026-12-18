'company_id', 'agreement_id', 'period', 'net_sales', 'royalty', 'marketing', 'master_share', 'vat', 'wht', 'total_due', 'workings', 'state', 'sales_invoice_id', 'approved_by', 'approved_at', 'created_by', 'franchisor_voucher_id', 'franchisee_voucher_id', 'invoiced_at'];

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

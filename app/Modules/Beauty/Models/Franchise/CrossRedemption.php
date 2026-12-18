'company_id', 'to_company_id', 'to_branch_id', 'kind', 'source_id', 'reference', 'value', 'rate_percent', 'payable', 'period', 'redeemed_at', 'statement_no', 'settled_at', 'created_by'];

    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'rate_percent' => 'decimal:4', 'payable' => 'decimal:4', 'redeemed_at' => 'datetime', 'settled_at' => 'datetime'];
    }

    public const KINDS = ['package', 'gift', 'membership'];

    public function toCompany(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Company::class, 'to_company_id');
    }
}

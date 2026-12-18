'company_id', 'agreement_id', 'version', 'attachment_id', 'given_on', 'acknowledged_on', 'cooling_days', 'created_by'];

    protected function casts(): array
    {
        return ['given_on' => 'date', 'acknowledged_on' => 'date', 'cooling_days' => 'integer'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(FranchiseAgreement::class, 'agreement_id');
    }

    /** সইয়ের আগের দিন যেদিন শেষ — দেওয়ার দিন + ভাবার দিন */
    public function coolingEnds(): \Illuminate\Support\Carbon
    {
        return $this->given_on->copy()->addDays((int) $this->cooling_days);
    }
}

'company_id', 'agreement_id', 'branch_id', 'checklist_id', 'answers', 'score', 'note', 'inspected_by', 'inspected_at'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'score' => 'decimal:2', 'inspected_at' => 'datetime'];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(InspectionChecklist::class, 'checklist_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Branch::class);
    }
}

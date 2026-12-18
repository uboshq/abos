'company_id', 'name', 'items', 'active'];

    protected function casts(): array
    {
        return ['items' => 'array', 'active' => 'boolean'];
    }
}

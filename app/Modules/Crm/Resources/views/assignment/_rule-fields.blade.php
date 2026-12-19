{{-- ⭐ বণ্টন-নিয়মের ঘরগুলো — নতুন আর বদল দুই পাতায় এক ([[AssignmentController]]) --}}
<x-ui.field name="name" :label="__('crm::assignment.name')" :value="old('name', $rule?->name)" required />
<x-ui.field name="sort_order" type="number" min="0" max="9999" :label="__('crm::assignment.sort_order')" :value="old('sort_order', $rule?->sort_order ?? 100)" />
<x-ui.select name="method" :label="__('crm::assignment.method')" :options="$methods" :selected="old('method', $rule?->method ?? 'round_robin')" required />
<x-ui.select name="source" :label="__('crm::assignment.source')" :options="$sources" :placeholder="__('crm::assignment.any_source')" :selected="old('source', $rule?->source)" />
<x-ui.select name="location_id" :label="__('crm::assignment.area')" :options="$areas" :placeholder="__('crm::assignment.any_area')" :selected="old('location_id', $rule?->location_id)" />
<label class="flex items-center gap-2 text-sm">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rule?->is_active ?? true))>
    {{ __('crm::assignment.on') }}
</label>

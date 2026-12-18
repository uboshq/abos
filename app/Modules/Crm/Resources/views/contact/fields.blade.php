{{-- ⭐ মানুষের ঘরগুলো — যোগ আর বদলের একই ঘর ([[Contacts::save()]]) --}}
<x-ui.field name="name" :id="$prefix . '-name'" :label="__('crm::contact.name')" maxlength="120" required :value="old('name', $contact?->name)" />
<x-ui.field name="job_title" :id="$prefix . '-title'" :label="__('crm::contact.job_title')" maxlength="120" :value="old('job_title', $contact?->job_title)" />
<x-ui.field name="phone" :id="$prefix . '-phone'" :label="__('crm::contact.phone')" maxlength="32" :value="old('phone', $contact?->phone)" />
<x-ui.field name="email" :id="$prefix . '-email'" type="email" :label="__('crm::contact.email')" maxlength="191" :value="old('email', $contact?->email)" />
<x-ui.field name="notes" :id="$prefix . '-notes'" :label="__('crm::contact.notes')" maxlength="1000" :value="old('notes', $contact?->notes)" />
<label class="flex items-center gap-2 text-sm">
    <input type="hidden" name="is_primary" value="0">
    <input type="checkbox" name="is_primary" value="1" class="size-4" @checked(old('is_primary', $contact?->is_primary))>
    {{ __('crm::contact.make_primary') }}
</label>

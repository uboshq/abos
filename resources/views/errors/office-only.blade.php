{{-- ⭐ Outside the office network ([[OfficeNetwork]]) - says why, and leaves the two doors that still work: another company, or leaving.
     @param \Illuminate\Support\Collection<int, \App\Models\Company> $others --}}
@include('errors.layout', [
    'code' => '403',
    'title' => __('auth.office_only.title'),
    'body' => __('auth.office_only.body'),
    'others' => $others,
])

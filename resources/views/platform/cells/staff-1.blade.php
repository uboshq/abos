@if (auth()->id() !== $s->id && $s->platform_role !== \App\Core\Platform\PlatformRole::ADMIN && auth()->user()->can('platform.staff'))
                                <form method="POST" action="{{ route('platform.staff.update', $s) }}" class="flex items-center gap-2">
                                    @csrf @method('PUT')
                                    <select name="role" aria-label="{{ __('platform.col_role') }}" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                                        @foreach ($assignable as $r => $rName)<option value="{{ $r }}" @selected($s->platform_role === $r)>{{ $rName }}</option>@endforeach
                                        <option value="">{{ __('platform.remove_role') }}</option>
                                    </select>
                                    <x-ui.button tone="secondary" type="submit">{{ __('platform.save') }}</x-ui.button>
                                </form>
                            @else
                                <x-ui.badge tone="info">{{ \App\Core\Platform\PlatformRole::label($s->platform_role) }}</x-ui.badge>
                            @endif

                    <form method="POST" action="{{ route('platform.approvals.decide', $r->id) }}" class="flex flex-wrap items-center gap-1">@csrf
                        <input name="note" required minlength="3" maxlength="500" placeholder="{{ __('platform.two.note') }}" aria-label="{{ __('platform.two.note') }}" class="h-(--spacing-field-compact) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                        <x-ui.button tone="success" type="submit" name="approve" value="1">{{ __('platform.two.approve') }}</x-ui.button>
                        <x-ui.button tone="danger" type="submit" name="approve" value="0">{{ __('platform.two.refuse') }}</x-ui.button>
                    </form>

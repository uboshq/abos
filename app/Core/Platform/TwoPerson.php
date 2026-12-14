<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformSetting;
use App\Core\Services\Ownership;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ দুইজনের সই — চালু থাকলে বড় কাজ (কোম্পানি বন্ধ, সুপার অ্যাডমিন বদল, পূর্ণ রপ্তানি) সাথে সাথে হয় না,
 * অপেক্ষায় যায়; **অন্য** একজন কর্মী মঞ্জুর করলে হয় (প্ল্যাটফর্ম সেটিং `two_person`; ডিফল্ট বন্ধ — এখন কর্মী একজন)।
 */
final class TwoPerson
{
    public const KINDS = ['close', 'super_admin', 'export'];

    public static function on(): bool
    {
        return PlatformSetting::get('two_person') === '1';
    }

    /** ⓘ অপেক্ষায় রাখে; ফেরত = অপেক্ষার সারির id */
    public static function ask(string $kind, ?Company $company, array $payload, string $reason, User $by): int
    {
        $id = (int) DB::table('platform_pending_actions')->insertGetId([
            'kind' => $kind, 'company_id' => $company?->id, 'payload' => json_encode($payload), 'reason' => $reason,
            'asked_by' => $by->id, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now(),
        ]);
        PlatformEvent::write($by, $company?->id, 'two_person', $kind, null, 'waiting #'.$id, $reason);

        return $id;
    }

    public static function decide(int $id, bool $approve, string $note, User $by): void
    {
        DB::transaction(function () use ($id, $approve, $note, $by): void {
            $row = DB::table('platform_pending_actions')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null || $row->status !== 'waiting', 404);
            if ((int) $row->asked_by === (int) $by->id) {
                throw ValidationException::withMessages(['note' => __('platform.two.same_person')]);
            }
            $company = $row->company_id ? Company::query()->find($row->company_id) : null;
            $asker = User::query()->find($row->asked_by);
            if ($approve) {
                self::run((string) $row->kind, $company, (array) json_decode((string) $row->payload, true), (string) $row->reason, $asker ?? $by);
            }
            DB::table('platform_pending_actions')->where('id', $id)->update(['status' => $approve ? 'done' : 'refused', 'decided_by' => $by->id, 'decision_note' => $note, 'decided_at' => now(), 'updated_at' => now()]);
            PlatformEvent::write($by, $company?->id, 'two_person', (string) $row->kind, 'waiting #'.$id, $approve ? 'approved' : 'refused', $note);
        });
    }

    private static function run(string $kind, ?Company $company, array $payload, string $reason, User $by): void
    {
        abort_if($company === null, 404);
        match ($kind) {
            'close' => app(PlatformDesk::class)->move($company, 'closed', $reason, $by),
            'super_admin' => self::changeOwner($company, (int) ($payload['user_id'] ?? 0), $reason, $by),
            'export' => PlatformEvent::write($by, $company->id, 'export', 'full', null, implode(' · ', app(CompanyExport::class)->run($company)), $reason),
            default => abort(422),
        };
    }

    private static function changeOwner(Company $company, int $userId, string $reason, User $by): void
    {
        $to = User::query()->whereHas('companies', fn ($q) => $q->whereKey($company->id))->findOrFail($userId);
        $from = app(Ownership::class)->activeOwnersIn($company->id)->first();
        abort_if($from === null, 422);
        app(Ownership::class)->transfer($from, $to, $company->id);
        PlatformEvent::write($by, $company->id, 'super_admin', 'changed', $from->email, $to->email, $reason);
    }
}

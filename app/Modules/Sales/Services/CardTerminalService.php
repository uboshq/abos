<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\CompanyContext;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\EmiPlanService;
use App\Modules\Sales\Models\CardCharge;
use App\Modules\Sales\Models\CardTerminal;
use App\Modules\Sales\Support\CardTerminalDrivers;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কার্ড মেশিন বসানো আর বদলানো (মালিক, ৩১ ডিসেম্বর ২০২৬: "আসছে" লেখা আর নয়) — চার্জের নিয়ম [[CardChargeService]]-এ।
 *
 *   ⛔ মেশিন কেবল ব্যাংক-খাতওয়ালা কার্ড-পদ্ধতিতে বাঁধা যায় — নইলে টাকা কোন ব্যাংকে গেল জানা যেত না।
 *   ⛔ চার্জ হয়ে গেলে মেশিনের পদ্ধতি বদলায় না — পুরনো চার্জ অন্য ব্যাংকের দেখাত; তখন নতুন মেশিন বসাতে হয়।
 *   ⛔ মেশিনে চার্জ চলতে থাকলে বন্ধ হয় না।
 *   ⓘ চাবি এখানেই বানানো, এনক্রিপ্ট করে রাখা; কেবল বানানোর মুহূর্তে একবার ফেরত যায়।
 */
final class CardTerminalService
{
    public function __construct(private readonly CardTerminalDrivers $drivers) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{terminal: CardTerminal, secret: ?string} `secret` কেবল এইমাত্র বানানো হলে
     */
    public function save(array $data, ?CardTerminal $terminal = null): array
    {
        return DB::transaction(function () use ($data, $terminal): array {
            $row = $terminal === null ? new CardTerminal(['company_id' => CompanyContext::id(), 'created_by' => auth()->id(), 'is_active' => true])
                : CardTerminal::query()->lockForUpdate()->findOrFail($terminal->id);

            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 60) {
                throw ValidationException::withMessages(['name' => __('sales::card_machine.name_needed')]);
            }
            // ⓘ মোছা সারিও গোনা — টেবিলের unique সেটাও ধরে
            if (CardTerminal::query()->withTrashed()->where('name', $name)->when($row->exists, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
                throw ValidationException::withMessages(['name' => __('sales::card_machine.name_taken')]);
            }

            $method = PaymentMethod::query()->with('account')->find((int) ($data['payment_method_id'] ?? 0));
            if ($method === null || ! EmiPlanService::takesEmi($method)) {
                throw ValidationException::withMessages(['payment_method_id' => __('sales::card_machine.not_bank')]);
            }
            if ($row->exists && (int) $row->payment_method_id !== (int) $method->id && $this->used($row)) {
                throw ValidationException::withMessages(['payment_method_id' => __('sales::card_machine.method_locked')]);
            }

            $driver = (string) ($data['driver'] ?? '');
            if (! in_array($driver, $this->drivers->keys(), true)) {
                throw ValidationException::withMessages(['driver' => __('sales::card_machine.unknown_driver')]);
            }

            $ref = trim((string) ($data['terminal_ref'] ?? ''));
            if (mb_strlen($ref) > 40) {
                throw ValidationException::withMessages(['terminal_ref' => __('sales::card_machine.ref_long')]);
            }

            $secret = null;
            if ($driver === CardTerminalDrivers::SIGNED_CALLBACK && (blank($row->secret) || ($data['new_secret'] ?? false))) {
                $secret = bin2hex(random_bytes(32));
            }

            $row->fill(['name' => $name, 'payment_method_id' => $method->id, 'driver' => $driver, 'terminal_ref' => $ref === '' ? null : $ref]);
            if ($driver === CardTerminalDrivers::MANUAL) {
                $row->secret = null;
            } elseif ($secret !== null) {
                $row->secret = $secret;
            }
            $row->save();

            return ['terminal' => $row, 'secret' => $secret];
        });
    }

    public function toggle(CardTerminal $terminal): void
    {
        DB::transaction(function () use ($terminal): void {
            $row = CardTerminal::query()->lockForUpdate()->findOrFail($terminal->id);
            if ($row->is_active && CardCharge::query()->where('card_terminal_id', $row->id)->where('status', CardCharge::SENT)->exists()) {
                throw ValidationException::withMessages(['terminal' => __('sales::card_machine.charge_running')]);
            }
            $row->update(['is_active' => ! $row->is_active]);
        });
    }

    public function used(CardTerminal $terminal): bool
    {
        return CardCharge::query()->where('card_terminal_id', $terminal->id)->exists();
    }
}

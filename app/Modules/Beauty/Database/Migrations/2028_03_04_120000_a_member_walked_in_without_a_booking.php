<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বুকিং ছাড়া হাঁটা-সদস্যও সুবিধা পান (CO, ১৯ ডিসেম্বর ২০২৬; [[MembershipBenefits::recordWalkIn()]]) — সারিতে বুকিং-লাইন না
 *   থাকতে পারে (null), তখন টোকেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_membership_benefit_uses')) {
            return;
        }
        if (! $this->nullable('bw_membership_benefit_uses', 'appointment_line_id')) {
            Schema::table('bw_membership_benefit_uses', function (Blueprint $t): void {
                $t->unsignedBigInteger('appointment_line_id')->nullable()->change();
            });
        }
        if (! Schema::hasColumn('bw_membership_benefit_uses', 'queue_ticket_id')) {
            Schema::table('bw_membership_benefit_uses', function (Blueprint $t): void {
                $t->foreignId('queue_ticket_id')->nullable()->constrained('bw_queue_tickets', 'id', 'bwmbu_ticket_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bw_membership_benefit_uses') && Schema::hasColumn('bw_membership_benefit_uses', 'queue_ticket_id')) {
            Schema::table('bw_membership_benefit_uses', function (Blueprint $t): void {
                $t->dropForeign('bwmbu_ticket_fk');
                $t->dropColumn('queue_ticket_id');
            });
        }
    }

    /** ⓘ ->change() ধাপের পাহারা: কলামটা এখনো null নিতে না পারলে তবেই বদলাও */
    private function nullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $c) {
            if ($c['name'] === $column) {
                return (bool) $c['nullable'];
            }
        }

        return false;
    }
};

<?php

declare(strict_types=1);

use App\Core\Support\SafeForeignKeys;
use Illuminate\Database\Migrations\Migration;

/** ⭐ টোকেন, টিপস, রিভিউ, রুমের বিল, রঙের সূত্র আর সদস্যপদ নেই এমন বুকিং বা কর্মীতে ইঙ্গিত করতে পারে না — ডাটাবেস নিজেই আটকায় ([[SafeForeignKeys]], ২৯ ডিসেম্বর ২০২৬)। */
return new class extends Migration
{
    private const LINKS = [
        ['bw_queue_tickets', 'professional_id', 'bw_professionals'],
        ['bw_queue_tickets', 'appointment_id', 'bw_appointments'],
        ['bw_tips', 'appointment_id', 'bw_appointments'],
        ['bw_tips', 'professional_id', 'bw_professionals'],
        ['bw_reviews', 'appointment_id', 'bw_appointments'],
        ['bw_room_charges', 'appointment_id', 'bw_appointments'],
        ['bw_corporate_charges', 'appointment_id', 'bw_appointments'],
        ['bw_colour_formulas', 'appointment_id', 'bw_appointments'],
        ['bw_colour_formulas', 'professional_id', 'bw_professionals'],
        ['bw_membership_renewals', 'membership_id', 'bw_memberships'],
        ['bw_membership_renewals', 'web_order_id', 'bw_web_orders'],
        ['bw_membership_renewals', 'pay_link_id', 'bw_pay_links'],
        ['bw_membership_benefit_uses', 'service_id', 'bw_services'],
        ['bw_prepaid_uses', 'service_id', 'bw_services'],
        ['bw_services', 'consent_form_id', 'bw_consent_forms'],
    ];

    public function up(): void
    {
        SafeForeignKeys::add(self::LINKS);
    }

    public function down(): void
    {
        SafeForeignKeys::drop(self::LINKS);
    }
};

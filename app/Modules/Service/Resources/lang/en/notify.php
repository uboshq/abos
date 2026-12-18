<?php

declare(strict_types=1);

/* Service gap 5 — SLA notices ([[SlaWatch]]) */
return [
    'sla_warned' => ':no (:device) — the ":stage" stage runs out of time at :due',
    'sla_breached' => ':no (:device) — the ":stage" stage is past its time (:due)',
    'sla_escalated' => 'Escalated: :no (:device) has been over time in ":stage" since :due',
    'csat_low' => 'Unhappy customer: :score stars on :no — :name, :phone. Please call them.',
    'parts_short' => 'Short in stock: :list for :no — please arrange to buy',
    'job_assigned' => 'New job for you: :no (:device)',
    'job_go_ahead' => 'Customer said yes — start the repair: :no (:device)',
    'booking_moved' => 'Customer moved their request: :name → :date :slot',
    'booking_cancelled' => 'Customer cancelled their request: :name (:date :slot)',
    'booking_walk_in' => 'Filled the drop-off form by the counter QR: :name',
    'technician_leave' => ':name is on leave until :date but holds :jobs open jobs and :visits visits — please hand them on',
    'job_note' => ':who mentioned you in a note on job :no',
    'job_watched' => 'Watched job :no is now: :state', // ⭐ gap 189
    'hold_resumed' => 'The hold is over — back to work: :no (:device)', // ⭐ gap 195
    // gap 237
    'equipment_due_title' => ':n equipment services due',
    'equipment_due_body' => ':n customer equipment services due within :d days; :late already overdue.',
    // gap 257
    'aging_title' => ':n old open jobs',
    'aging_body' => ':n jobs open for more than :d days (all branches) — see the aging report.',
    // gap 258 — customer SMS
    'on_way_sms' => ':company: job :no — technician :tech is on the way to you.',
    'on_way_sms_eta' => ':company: job :no — technician :tech is on the way, about :eta minutes away.',
    // gap 268
    'skills_title' => ':n technicians have certificates ending',
    'skills_body' => ':n have a skill certificate ending within 30 days or just ended — see the skills matrix.',
    'equipment_remind_sms' => ':company: your :equipment is due for service on :date. Call us to book a time.',
    'day_handover' => ':n visits on :date are now yours',
    'day_plan_title' => ':n visits today, the first at :time',
    'equipment_warranty_sms' => ':company: the warranty on your :equipment ends on :date. Call us about a service contract.',
    'visit_remind_sms' => ':company: our technician will visit you tomorrow :date, :time. Call us to change the time.',
    'tool_calibration_title' => ':n tools are due for calibration', // ⭐ gap 322
    'tool_calibration_body' => ':n tools need calibration within 30 days, :late already overdue — see the tool list.',
    'equipment_down_title' => 'Machine down: :tag :name (:customer)', // ⭐ gap 342
    'low_rating_title' => 'Low visit rating :rating/5 — :job (:tech)', // ⭐ gap 347
    'recommendations_open_title' => ':n recommendations still unsold', // ⭐ gap 361
    'recommendations_open_body' => ':n recommendations open for over a week, worth about :amount.',
];

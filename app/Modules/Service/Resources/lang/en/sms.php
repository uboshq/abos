<?php

declare(strict_types=1);

// ⓘ Keep SMS short. ⭐ S5: :link = the status page that opens without a login
return [
    'received' => ':company: your :device was received. Job no :no. Expected back :date. Status: :link',
    'quote' => ':company: job :no — repairing your :device costs ৳:total. Approve or decline: :link',
    'ready' => ':company: job :no — your :device is ready. Collect it at :branch. Bring the slip or job number.',
    'uncollected' => ':company: job :no — your :device has been ready for :days days. Please collect it. :link',
    'thanks' => ':company: thank you for collecting job :no. Tell us how we did: :link',
    'visit_due' => ':company: contract :no — your device maintenance is due on :date. Call us to fix a time.',
    'stage' => ':company: job :no — your :device is now: :stage. :link',
    'review_ask' => ':company: thank you :name! A short review would mean a lot: :link',
    'whatsapp_status' => ':company: :name, your :device (:no) is now — :state. Details: :link',
    'booking_tomorrow' => ':company: :name, your repair visit is tomorrow :slot. Change or cancel: :link',
    'booking_received' => ':company: thank you :name, we got your repair request. We will call you soon. Change or cancel: :link',
    'booking_declined' => ':company: sorry :name, we cannot take your repair request: :reason',
    'batch_received' => ':company: :count devices received — jobs :first to :last. You will hear about each one.',
    'warranty_ending' => ':company: job :no — the repair warranty on your :device ends on :date. Bring it before then if anything is wrong; it is checked free. :link',
    'quote_waiting' => ':company: job :no — the repair of your :device costs ৳:total and is waiting for your answer. Approve or decline: :link',
    'ready_code' => ':company: job :no — your :device is ready. Collect it at :branch and say this code: :code (do not share it).',
    'promise_moved' => ':company: job :no — the new date for your :device is :date. Sorry for the wait. :link',
    'transferred' => ':company: job :no — your :device has moved to our :branch branch for the repair. Collect it there when ready. :link',
    'storage_notice' => ':company: job :no — :notice',
    'uncollected_fee' => ':company: job :no — your :device has been ready for :days days. Storage charge so far: ৳ :amount. Please collect it. :link',
    'quote_preapproved' => ':company: job :no — repairing your :device costs ৳:total, within the ৳:limit you agreed, so we are going ahead. Status: :link',
    'quote_options' => ':company: job :no — :count ways to repair your :device, from ৳:total. Choose one: :link',
    'preapproved_told' => 'You agreed we may repair without calling up to ৳:limit — reply or call us to change that.',
    'follow_up' => ':company: it has been :days days since we repaired your :device (job :no). Bring it by for a free check-up any time. :link',
    'preapproved_told_each' => 'You agreed we may repair each device without calling up to ৳:limit each — reply or call us to change that.',
    'parts_arrived' => ':company: Job :no — the parts for your :device have arrived; repair has started.',
    'portal_code' => ':company: your code is :code — valid 10 minutes. Do not share it.',
    'contract_ending' => ':company: your service contract :no ends on :date. Tell us to renew it.',
    'maintenance_due' => ':company: your :device is due a cleaning and checkup. Drop by when it suits you.',
    'declined_work' => ':company: the work you skipped on your :device (:no) can still be done. Ask us for a fresh price.',
    'digest' => 'Service :date — in :in, out :out, revenue :revenue, profit :profit; open :open, late :late, ready :ready, come-backs :back.',
    'running_late' => ':company: Job :no — the work on your :device is taking longer than promised, sorry. We will tell you when it is ready. Status: :link', // ⭐ gap 193
];

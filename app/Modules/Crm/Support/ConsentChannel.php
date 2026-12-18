<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

/** ⓘ যে পথে কথা দেওয়া হলো। ALL = সব পথ একসাথে (NEXUS V609-এর মতো)। */
enum ConsentChannel: string
{
    case ALL = 'all';
    case SMS = 'sms';
    case WHATSAPP = 'whatsapp';
    case EMAIL = 'email';
    case CALL = 'call';

    /** ⓘ এই পথে ফোন নম্বর লাগে, নাকি মেইল। */
    public function usesEmail(): bool
    {
        return $this === self::EMAIL;
    }
}

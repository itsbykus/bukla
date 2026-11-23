<?php

namespace App\Messaging;

/** Messages sent to a tenant's customer (spec §9). The OTP is the platform's own and is not here. */
enum MessageKind: string
{
    case Confirmation = 'confirmation';
    case Reminder = 'reminder';
    case Rescheduled = 'rescheduled';
    case Cancelled = 'cancelled';
    case Digital = 'digital';
    case PaymentLink = 'payment_link';
    case MembershipRenewal = 'membership_renewal';
    case PackageBalance = 'package_balance';

    public function template(): string
    {
        return config("whatsapp.templates.{$this->value}.name");
    }
}

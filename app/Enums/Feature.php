<?php

namespace App\Enums;

enum Feature: string
{
    case WhatsappNotifications = 'whatsapp_notifications';
    case SessionPackages = 'session_packages';
    case DigitalProducts = 'digital_products';
    case Memberships = 'memberships';
    case CustomDomain = 'custom_domain';
    case RemoveBranding = 'remove_branding';
    case OwnPaymentProvider = 'own_payment_provider';
    case AiWhatsappBooking = 'ai_whatsapp_booking';
    case PlatformWhatsappFallback = 'platform_whatsapp_fallback';
    case UnpaidBookings = 'unpaid_bookings';
}

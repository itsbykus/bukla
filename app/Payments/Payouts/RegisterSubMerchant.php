<?php

namespace App\Payments\Payouts;

use App\Enums\PayoutProfileStatus;
use App\Models\PayoutProfile;
use App\Payments\Data\SubMerchant;
use App\Payments\PaymentGateway;
use App\Payments\PaymentProviderError;

/**
 * Sends the tenant's payout details to the provider: first time as a new sub-merchant,
 * afterwards as an update. The outcome lands on the profile; provider errors are not rethrown.
 */
final class RegisterSubMerchant
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function handle(PayoutProfile $profile): PayoutProfile
    {
        $merchant = new SubMerchant(
            type: $profile->type,
            externalId: $profile->tenant_id,
            contactName: $profile->contact_name,
            contactSurname: $profile->contact_surname,
            email: $profile->email,
            gsmNumber: $profile->gsm_number,
            address: $profile->address,
            iban: $profile->iban,
            identityNumber: $profile->identity_number,
            taxOffice: $profile->tax_office,
            taxNumber: $profile->tax_number,
            legalCompanyTitle: $profile->legal_company_title,
        );

        try {
            if ($profile->provider_key === null) {
                $profile->provider_key = $this->gateway->registerSubMerchant($merchant);
            } else {
                $this->gateway->updateSubMerchant($merchant, $profile->provider_key);
            }

            $profile->forceFill(['status' => PayoutProfileStatus::Active, 'registered_at' => now(), 'rejection_reason' => null]);
        } catch (PaymentProviderError $e) {
            // An update the provider refuses leaves an already registered key usable, but we stop
            // taking payments until the details are fixed: the tenant sees why.
            $profile->forceFill(['status' => PayoutProfileStatus::Rejected, 'rejection_reason' => mb_substr($e->getMessage(), 0, 500)]);
        }

        $profile->save();

        return $profile;
    }
}

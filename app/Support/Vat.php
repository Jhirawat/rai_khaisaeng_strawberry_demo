<?php

namespace App\Support;

use App\Models\Setting;

/** VAT for new orders. Off until a super admin says the farm is registered and saves its tax ID. */
class Vat
{
    /** Percent already included in product prices, or 0 while VAT is off. */
    public static function rate(): float
    {
        if (Setting::getValue('vat_registered', '0') !== '1' || ! self::isValidTaxId((string) Setting::getValue('company_tax_id', ''))) {
            return 0;
        }

        return max(0, (float) Setting::getValue('vat_rate', '7'));
    }

    /** Thirteen digits, the last one being the Thai check digit. */
    public static function isValidTaxId(string $id): bool
    {
        return preg_match('/^\d{13}$/D', $id) === 1 && PromptPayQr::isValidId($id);
    }
}

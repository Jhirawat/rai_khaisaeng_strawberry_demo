<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Cart;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/** The account customers pay into. Empty until a super admin fills it in; never keep a real value in the repository. */
class PaymentAccount
{
    public const HISTORY_ACTION = 'settings.payment_account_updated';

    public const LABELS = [
        'payment_bank_name' => 'ธนาคาร',
        'payment_bank_account_number' => 'เลขที่บัญชี',
        'payment_bank_account_name' => 'ชื่อบัญชี',
        'payment_promptpay_id' => 'หมายเลขพร้อมเพย์',
        'payment_promptpay_name' => 'ชื่อผู้รับพร้อมเพย์',
    ];

    /** @return array<string, string> */
    public static function all(): array
    {
        $saved = Setting::whereIn('key', array_keys(self::LABELS))->pluck('value', 'key');

        return array_map('strval', array_replace(array_fill_keys(array_keys(self::LABELS), ''), $saved->all()));
    }

    /** @return list<string> Payment methods this cart can really use right now. Fresh produce is never sent cash on delivery. */
    public static function methods(?Cart $cart = null): array
    {
        $account = self::all();
        $methods = [];
        if (PromptPayQr::isValidId($account['payment_promptpay_id'])) {
            $methods[] = 'qr';
        }
        if ($account['payment_bank_name'] !== '' && $account['payment_bank_account_number'] !== '' && $account['payment_bank_account_name'] !== '') {
            $methods[] = 'bank_transfer';
        }
        if (! $cart?->hasFreshGoods()) {
            $methods[] = 'cod';
        }

        return $methods;
    }

    public static function qrFor(float $amount): ?string
    {
        $id = self::all()['payment_promptpay_id'];

        return $amount > 0 && PromptPayQr::isValidId($id) ? PromptPayQr::dataUri($id, $amount) : null;
    }

    /** Saves the account and its history together: neither can exist without the other. */
    public static function update(array $values): bool
    {
        return DB::transaction(function () use ($values): bool {
            Setting::whereIn('key', array_keys(self::LABELS))->lockForUpdate()->get();
            $changes = [];
            foreach (self::all() as $key => $old) {
                $new = (string) ($values[$key] ?? '');
                if ($new !== $old) {
                    $changes[$key] = ['old' => $old, 'new' => $new];
                    Setting::setValue($key, $new);
                }
            }
            if ($changes === []) {
                return false;
            }
            // Not ActivityLogger: it hides write errors, and this history is mandatory.
            ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => self::HISTORY_ACTION,
                'subject_label' => 'บัญชีรับเงิน',
                'properties' => $changes,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 1000),
            ]);

            return true;
        });
    }

    /** @return list<string> Readable history lines; other roles see only the last four digits. */
    public static function historyLines(array $changes, bool $full): array
    {
        $show = fn (string $value): string => $value === '' ? 'ว่าง' : ($full ? $value : preg_replace('/\d(?=\d{4})/', 'x', $value));

        return array_map(
            fn (string $key, array $change): string => (self::LABELS[$key] ?? $key).': '.$show($change['old']).' → '.$show($change['new']),
            array_keys($changes),
            $changes,
        );
    }
}

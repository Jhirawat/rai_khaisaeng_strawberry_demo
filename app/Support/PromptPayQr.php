<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use InvalidArgumentException;

/** Thai QR Payment (EMVCo merchant-presented, PromptPay credit transfer). Built on this server only. */
class PromptPayQr
{
    public static function normalizeId(?string $id): string
    {
        return preg_replace('/[\s-]+/', '', (string) $id);
    }

    /** Mobile number, national/tax ID (with its check digit) or 15-digit e-wallet ID. */
    public static function isValidId(?string $id): bool
    {
        $id = self::normalizeId($id);
        if (preg_match('/^(0\d{9}|\d{15})$/D', $id)) {
            return true;
        }
        if (! preg_match('/^\d{13}$/D', $id)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $id[$i] * (13 - $i);
        }

        return (11 - $sum % 11) % 10 === (int) $id[12];
    }

    public static function payload(string $id, float $amount): string
    {
        $id = self::normalizeId($id);
        $amount = round($amount, 2);
        if (! self::isValidId($id) || $amount <= 0) {
            throw new InvalidArgumentException('PromptPay ID or amount is not payable.');
        }

        $receiver = match (strlen($id)) {
            10 => self::field('01', '0066'.substr($id, 1)),
            13 => self::field('02', $id),
            15 => self::field('03', $id),
        };
        $data = self::field('00', '01')
            .self::field('01', '12') // single use: the amount is fixed
            .self::field('29', self::field('00', 'A000000677010111').$receiver)
            .self::field('58', 'TH')
            .self::field('53', '764')
            .self::field('54', number_format($amount, 2, '.', ''))
            .'6304';

        return $data.self::crc16($data);
    }

    public static function dataUri(string $id, float $amount): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(300, 4), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString(self::payload($id, $amount)));
    }

    private static function field(string $tag, string $value): string
    {
        return $tag.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** CRC-16/CCITT-FALSE, as the standard requires. */
    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        foreach (unpack('C*', $data) as $byte) {
            $crc ^= $byte << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000 ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}

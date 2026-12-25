<?php

namespace Tests\Unit;

use App\Support\PromptPayQr;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PromptPayQrTest extends TestCase
{
    /** Published vector of the promptpay-qr project for the dummy number 000-000-0000. */
    public function test_payload_matches_the_published_reference_vector(): void
    {
        $this->assertSame(
            '00020101021229370016A000000677010111011300660000000005802TH530376454044.226304E469',
            PromptPayQr::payload('000-000-0000', 4.22),
        );
    }

    public function test_payload_carries_a_national_id_and_an_exact_two_decimal_amount(): void
    {
        $payload = PromptPayQr::payload('1234567890121', 1350.5);

        $this->assertStringContainsString('29370016A00000067701011102131234567890121', $payload);
        $this->assertStringContainsString('54071350.50', $payload);
    }

    public function test_changing_the_amount_changes_the_checksum(): void
    {
        $this->assertNotSame(
            substr(PromptPayQr::payload('0000000000', 100), -4),
            substr(PromptPayQr::payload('0000000000', 101), -4),
        );
    }

    #[DataProvider('invalidIds')]
    public function test_invalid_ids_are_refused(string $id): void
    {
        $this->assertFalse(PromptPayQr::isValidId($id));
        $this->expectException(InvalidArgumentException::class);
        PromptPayQr::payload($id, 100);
    }

    public static function invalidIds(): array
    {
        return [
            'empty' => [''],
            'too short' => ['000000000'],
            'phone without leading zero' => ['1000000000'],
            'national id with a wrong check digit' => ['1234567890122'],
            'letters' => ['00000a0000'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_amounts_that_are_not_payable_are_refused(float $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        PromptPayQr::payload('0000000000', $amount);
    }

    public static function invalidAmounts(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'rounds to zero' => [0.001]];
    }

    public function test_image_is_a_self_contained_svg(): void
    {
        $uri = PromptPayQr::dataUri('0000000000', 100);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $this->assertStringContainsString('<svg', base64_decode(substr($uri, 26), true));
    }
}

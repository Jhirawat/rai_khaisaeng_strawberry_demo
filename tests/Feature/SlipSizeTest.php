<?php

namespace Tests\Feature;

use Tests\TestCase;

class SlipSizeTest extends TestCase
{
    public function test_the_checkout_page_states_the_size_the_server_accepts(): void
    {
        $view = file_get_contents(resource_path('views/member/_order_payment.blade.php'));
        $this->assertStringContainsString("__('Image file only, maximum 5MB')", $view);
        $this->assertStringContainsString('max:5120', file_get_contents(app_path('Http/Controllers/Member/CheckoutController.php')));
        $this->assertSame('รองรับไฟล์รูปภาพ ขนาดไม่เกิน 5MB', __('Image file only, maximum 5MB', [], 'th'));
        foreach (['th', 'en'] as $locale) {
            $this->assertStringNotContainsString('4MB', file_get_contents(lang_path($locale.'.json')));
        }
    }
}

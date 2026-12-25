<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\PromptPayQr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNT = [
        'payment_bank_name' => 'ธนาคารสมมติ',
        'payment_bank_account_number' => '000-0-00000-0',
        'payment_bank_account_name' => 'บัญชีสมมติ',
        'payment_promptpay_id' => '000-000-0000',
        'payment_promptpay_name' => 'ผู้รับสมมติ',
    ];

    public function test_a_fresh_install_has_no_payment_or_contact_details(): void
    {
        $this->assertFileDoesNotExist(public_path('promptpay_qr.jpg'));
        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'company_phone%')->count());
        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'payment_%')->count());

        $this->get('/')->assertOk()->assertDontSee('href="tel:', false);
        $this->actingAs($this->user('super_admin'))->get(route('admin.company-settings.edit'))->assertOk()
            ->assertSee('name="company_phone_1" value=""', false)
            ->assertSee('name="payment_promptpay_id" value=""', false);
    }

    public function test_rerunning_the_default_migrations_never_overwrites_saved_details(): void
    {
        $saved = ['company_phone_1' => '0000000001', 'company_phone_3' => '0000000003', 'company_phone_3_name' => 'ผู้ติดต่อสมมติ',
            'company_name' => 'ชื่อที่บันทึกไว้', 'company_map_url' => 'https://example.test/map'];
        foreach ($saved as $key => $value) {
            Setting::setValue($key, $value);
        }

        (require database_path('migrations/2026_06_09_000700_set_default_company_settings.php'))->up();
        (require database_path('migrations/2026_06_16_000300_update_v29_1_contact_map_settings.php'))->up();

        foreach ($saved as $key => $value) {
            $this->assertSame($value, Setting::getValue($key), $key);
        }
    }

    public function test_saved_contact_numbers_are_shown_and_can_be_cleared(): void
    {
        Setting::setValue('company_phone_1', '0000000001');
        $this->get('/')->assertSee('href="tel:0000000001"', false);

        $this->actingAs($this->user('super_admin'))
            ->patch(route('admin.company-settings.update'), ['company_phone_1' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('', (string) Setting::getValue('company_phone_1'));

        Setting::setValue('company_phone_1', '0000000001');
        $this->patch(route('admin.company-settings.update'), ['company_name' => 'ชื่อใหม่'])->assertSessionHasNoErrors();
        $this->assertSame('0000000001', Setting::getValue('company_phone_1'));
    }

    #[DataProvider('otherRoles')]
    public function test_only_a_super_admin_can_change_the_receiving_account(string $role): void
    {
        $this->actingAs($this->user($role))->patch(route('admin.payment-settings.update'), self::ACCOUNT);

        $this->assertNull(Setting::getValue('payment_promptpay_id'));
        $this->assertNull(Setting::getValue('payment_bank_account_number'));
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public static function otherRoles(): array
    {
        return ['admin' => ['admin'], 'staff' => ['staff'], 'member' => ['member']];
    }

    public function test_every_change_keeps_who_when_old_and_new_values(): void
    {
        $super = $this->user('super_admin');
        $this->actingAs($super)->patch(route('admin.payment-settings.update'), self::ACCOUNT)->assertSessionHas('success');
        $this->patch(route('admin.payment-settings.update'), ['payment_promptpay_id' => '1234567890121'] + self::ACCOUNT)->assertSessionHas('success');

        $logs = ActivityLog::where('action', 'settings.payment_account_updated')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame($super->id, $logs[1]->user_id);
        $this->assertSame(['payment_promptpay_id' => ['old' => '0000000000', 'new' => '1234567890121']], $logs[1]->properties);

        // Saving the same values again is not a change.
        $this->patch(route('admin.payment-settings.update'), ['payment_promptpay_id' => '1234567890121'] + self::ACCOUNT);
        $this->assertSame(2, ActivityLog::where('action', 'settings.payment_account_updated')->count());
    }

    public function test_the_account_is_not_changed_when_its_history_cannot_be_written(): void
    {
        ActivityLog::creating(fn () => throw new \RuntimeException('history unavailable'));

        $this->actingAs($this->user('super_admin'))->patch(route('admin.payment-settings.update'), self::ACCOUNT)->assertStatus(500);

        $this->assertNull(Setting::getValue('payment_promptpay_id'));
    }

    public function test_history_shows_full_numbers_to_super_admin_only(): void
    {
        $this->actingAs($this->user('super_admin'))
            ->patch(route('admin.payment-settings.update'), ['payment_promptpay_id' => '1234567890121'] + self::ACCOUNT);

        $this->get(route('admin.activity-logs.index'))->assertSee('1234567890121');
        $this->actingAs($this->user('staff'))->get(route('admin.activity-logs.index'))
            ->assertOk()->assertDontSee('1234567890121')->assertSee('0121');
    }

    #[DataProvider('invalidAccounts')]
    public function test_incomplete_or_mistyped_accounts_are_refused(array $change, string $field): void
    {
        $this->actingAs($this->user('super_admin'))
            ->patch(route('admin.payment-settings.update'), $change + self::ACCOUNT)
            ->assertSessionHasErrors($field);
        $this->assertNull(Setting::getValue('payment_bank_name'));
    }

    public static function invalidAccounts(): array
    {
        return [
            'wrong national id check digit' => [['payment_promptpay_id' => '1234567890122'], 'payment_promptpay_id'],
            'promptpay without receiver name' => [['payment_promptpay_name' => ''], 'payment_promptpay_name'],
            'bank number without account name' => [['payment_bank_account_name' => ''], 'payment_bank_account_name'],
            'bank number with letters' => [['payment_bank_account_number' => '00000abcde'], 'payment_bank_account_number'],
        ];
    }

    public function test_a_partial_request_never_clears_saved_details(): void
    {
        $this->actingAs($this->user('super_admin'))->patch(route('admin.payment-settings.update'), self::ACCOUNT);
        $this->patch(route('admin.payment-settings.update'), ['payment_bank_name' => 'อื่น'])->assertSessionHasErrors();

        $this->assertSame('0000000000', Setting::getValue('payment_promptpay_id'));
        $this->assertSame('ธนาคารสมมติ', Setting::getValue('payment_bank_name'));
    }

    public function test_methods_without_settings_are_hidden_and_refused(): void
    {
        $member = $this->memberWithCart();
        $this->actingAs($member)->get(route('member.checkout'))->assertOk()
            ->assertDontSee('value="qr"', false)
            ->assertDontSee('value="bank_transfer"', false)
            ->assertSee('value="cod"', false);

        foreach (['qr', 'bank_transfer'] as $method) {
            $this->post(route('member.checkout.store'), $this->checkout($method))->assertSessionHasErrors('payment_method');
        }
        $this->assertSame(0, Order::count());
    }

    public function test_configured_methods_are_shown_with_the_saved_account(): void
    {
        $this->saveAccount();

        $this->actingAs($this->memberWithCart())->get(route('member.checkout'))->assertOk()
            ->assertSee('value="qr"', false)
            ->assertSee('value="bank_transfer"', false)
            ->assertSee('ธนาคารสมมติ')->assertSee('0000000000')->assertSee('ผู้รับสมมติ')
            ->assertDontSee('promptpay_qr.jpg');
    }

    public function test_the_qr_carries_the_order_total_for_the_chosen_province(): void
    {
        $this->saveAccount();
        $this->actingAs($this->memberWithCart());

        $near = $this->getJson(route('member.checkout.summary', ['province' => 'เชียงใหม่']))->assertOk()->json();
        $far = $this->getJson(route('member.checkout.summary', ['province' => 'ภูเก็ต']))->assertOk()->json();

        $this->assertEquals(350, $near['grand_total']);
        $this->assertSame(PromptPayQr::dataUri('0000000000', 350), $near['promptpay_qr']);
        $this->assertSame(PromptPayQr::dataUri('0000000000', 400), $far['promptpay_qr']);
        // The amount is not final until a province is chosen.
        $this->assertNull($this->getJson(route('member.checkout.summary'))->json('promptpay_qr'));
    }

    public function test_a_qr_payment_still_needs_a_slip_and_a_person_to_check_it(): void
    {
        $this->saveAccount();
        $this->actingAs($this->memberWithCart());

        $this->post(route('member.checkout.store'), $this->checkout('qr'))->assertSessionHasErrors('slip');
        $this->assertSame(0, Order::count());
    }

    private function saveAccount(): void
    {
        foreach (self::ACCOUNT as $key => $value) {
            Setting::setValue($key, str_ends_with($key, 'name') ? $value : str_replace('-', '', $value));
        }
    }

    private function checkout(string $method): array
    {
        return ['recipient_name' => 'ลูกค้าสมมติ', 'phone' => '0000000000', 'address' => '1 ถนนสมมติ', 'province' => 'เชียงใหม่',
            'district' => 'เมืองเชียงใหม่', 'subdistrict' => 'ศรีภูมิ', 'postal_code' => '50200', 'payment_method' => $method];
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => $role.'@example.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
    }

    private function memberWithCart(): User
    {
        $member = $this->user('member');
        $category = Category::create(['name' => 'สมมติ', 'slug' => 'demo', 'status' => 'active']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'สินค้าสมมติ', 'slug' => 'demo', 'sku' => 'DEMO-1', 'price' => 150, 'status' => 'active']);
        Inventory::create(['product_id' => $product->id, 'quantity' => 10, 'low_stock_threshold' => 2]);
        $cart = Cart::create(['user_id' => $member->id]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 2, 'price' => 150]);

        return $member;
    }
}

<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\ThaiDistrict;
use App\Models\ThaiProvince;
use App\Models\ThaiSubdistrict;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VatSettingTest extends TestCase
{
    use RefreshDatabase;

    private const TAX_ID = '1234567890121';

    public function test_vat_is_off_by_default_and_never_mentioned_to_the_customer(): void
    {
        $this->actingAs($this->memberWithCart());
        $this->assertNoVat($this->get(route('member.checkout'))->assertOk()->getContent());

        $order = $this->order(['needs_tax_invoice' => 1, 'customer_tax_id' => self::TAX_ID]);
        $this->assertSame(['0.00', '350.00', null, false], [$order->vat_amount, $order->total, $order->vat_rate, (bool) $order->needs_tax_invoice]);
        $this->assertNoVat($this->get(route('member.orders.show', $order))->assertOk()->getContent());
        $this->assertNoVat($this->get(route('receipts.show', $order))->assertOk()->assertSee('ใบเสร็จรับเงิน')->getContent());
        $this->get(route('receipts.download', $order))->assertOk();
    }

    public function test_an_old_vat_rate_setting_alone_does_not_turn_vat_on(): void
    {
        Setting::setValue('vat_rate', '7');
        Setting::setValue('company_tax_id', self::TAX_ID);
        $this->actingAs($this->memberWithCart());

        $this->assertEquals(0, $this->getJson(route('member.checkout.summary', ['province' => 'เชียงใหม่']))->json('vat'));
    }

    #[DataProvider('badTaxIds')]
    public function test_vat_cannot_be_turned_on_without_a_valid_tax_id(array $input): void
    {
        $this->actingAs($this->user('super_admin'))
            ->patch(route('admin.company-settings.update'), ['vat_registered' => '1'] + $input)
            ->assertSessionHasErrors('company_tax_id');
        $this->assertNotSame('1', Setting::getValue('vat_registered'));
    }

    public static function badTaxIds(): array
    {
        return ['left out' => [[]], 'blank' => [['company_tax_id' => '']], 'short' => [['company_tax_id' => '123456789012']],
            'wrong check digit' => [['company_tax_id' => '1234567890122']], 'placeholder' => [['company_tax_id' => '111xxxxxxxxxx']]];
    }

    public function test_the_tax_id_cannot_be_broken_while_vat_is_on(): void
    {
        $this->turnVatOn();
        $this->patch(route('admin.company-settings.update'), ['company_tax_id' => '123'])->assertSessionHasErrors('company_tax_id');
        $this->assertSame(self::TAX_ID, Setting::getValue('company_tax_id'));
    }

    public function test_only_a_super_admin_can_turn_vat_on(): void
    {
        $this->actingAs($this->user('admin'))->patch(route('admin.company-settings.update'), ['vat_registered' => '1', 'company_tax_id' => self::TAX_ID])->assertForbidden();
        $this->assertNotSame('1', Setting::getValue('vat_registered'));
    }

    public function test_with_vat_on_the_price_is_the_same_and_the_receipt_is_a_tax_invoice(): void
    {
        $this->turnVatOn();
        $this->actingAs($this->memberWithCart());
        $this->get(route('member.checkout'))->assertSee('VAT 7%')->assertSee('needs_tax_invoice');

        $order = $this->order();
        $this->assertSame(['19.63', '280.37', '350.00', '7.00'], [$order->vat_amount, $order->before_vat_amount, $order->total, $order->vat_rate]);
        $this->get(route('receipts.show', $order))->assertSee('ใบกำกับภาษี')->assertSee('19.63');
    }

    public function test_old_orders_keep_what_was_recorded_when_the_setting_changes(): void
    {
        $this->turnVatOn();
        $member = $this->memberWithCart();
        $this->actingAs($member);
        $withVat = $this->order();
        Setting::setValue('vat_registered', '0');
        Setting::setValue('vat_rate', '10');

        $this->get(route('receipts.show', $withVat))->assertSee('ใบกำกับภาษี')->assertSee('19.63')->assertSee('7%')->assertDontSee('ภาษีมูลค่าเพิ่ม 10%');
        $this->get(route('member.orders.show', $withVat))->assertSee('19.63');

        CartItem::create(['cart_id' => $member->cart->id, 'product_id' => Product::sole()->id, 'quantity' => 2, 'price' => 150]);
        $without = $this->order();
        Setting::setValue('vat_registered', '1');
        $this->assertNoVat($this->get(route('receipts.show', $without))->getContent());
        $this->assertSame($withVat->total, $without->total);
    }

    public function test_the_migration_marks_existing_vat_orders_only(): void
    {
        $member = $this->user('member');
        $make = fn (string $number, float $vat) => Order::create(['user_id' => $member->id, 'order_number' => $number, 'status' => 'delivered', 'payment_status' => 'approved',
            'subtotal' => 300, 'shipping_fee' => 50, 'vat_amount' => $vat, 'before_vat_amount' => 300 - $vat, 'total' => 350]);
        $migration = require database_path('migrations/2026_12_25_000200_record_vat_rate_on_orders.php');
        $migration->down();
        $old = $make('OLD-VAT', 19.63);
        $none = $make('OLD-NONE', 0);
        $migration->up();

        $this->assertSame('7.00', $old->fresh()->vat_rate);
        $this->assertNull($none->fresh()->vat_rate);
        $this->assertSame(['19.63', '350.00'], [$old->fresh()->vat_amount, $old->fresh()->total]);
    }

    private function assertNoVat(string $html): void
    {
        foreach (['VAT', 'ใบกำกับภาษี', 'ภาษีมูลค่าเพิ่ม', 'มูลค่าที่คำนวณภาษี'] as $word) {
            $this->assertFalse(str_contains($html, $word), "found {$word}");
        }
    }

    private function turnVatOn(): void
    {
        $this->actingAs($this->user('super_admin'))
            ->patch(route('admin.company-settings.update'), ['vat_registered' => '1', 'company_tax_id' => self::TAX_ID])->assertSessionHasNoErrors();
    }

    private function order(array $extra = []): Order
    {
        $this->post(route('member.checkout.store'), $extra + ['recipient_name' => 'ลูกค้าสมมติ', 'phone' => '0000000000', 'address' => '1 ถนนสมมติ', 'province' => 'เชียงใหม่',
            'district' => 'เมืองเชียงใหม่', 'subdistrict' => 'ศรีภูมิ', 'postal_code' => '50200', 'payment_method' => 'cod'])->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $order->forceFill(['status' => 'delivered'])->save();

        return $order->fresh();
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'email' => $role.'@example.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
    }

    private function memberWithCart(): User
    {
        $province = ThaiProvince::create(['name_th' => 'เชียงใหม่', 'name_en' => 'Chiang Mai']);
        $district = ThaiDistrict::create(['province_id' => $province->id, 'name_th' => 'เมืองเชียงใหม่', 'name_en' => 'Mueang Chiang Mai']);
        ThaiSubdistrict::create(['district_id' => $district->id, 'name_th' => 'ศรีภูมิ', 'name_en' => 'Si Phum', 'zip_code' => '50200']);
        $member = $this->user('member');
        $category = Category::create(['name' => 'แยมสมมติ', 'slug' => 'demo-jam']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'สินค้าสมมติ', 'slug' => 'demo', 'sku' => 'DEMO-1', 'price' => 150, 'status' => 'active']);
        Inventory::create(['product_id' => $product->id, 'quantity' => 10, 'low_stock_threshold' => 2]);
        CartItem::create(['cart_id' => Cart::create(['user_id' => $member->id])->id, 'product_id' => $product->id, 'quantity' => 2, 'price' => 150]);

        return $member;
    }
}

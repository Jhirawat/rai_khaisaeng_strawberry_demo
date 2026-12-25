<?php

namespace Tests\Feature;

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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FreshGoodsPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'ของสดต้องโอนเงินก่อน';

    private Product $fresh;

    private Product $dry;

    protected function setUp(): void
    {
        parent::setUp();
        $province = ThaiProvince::create(['name_th' => 'เชียงใหม่', 'name_en' => 'Chiang Mai']);
        $district = ThaiDistrict::create(['province_id' => $province->id, 'name_th' => 'เมืองเชียงใหม่', 'name_en' => 'Mueang Chiang Mai']);
        ThaiSubdistrict::create(['district_id' => $district->id, 'name_th' => 'ศรีภูมิ', 'name_en' => 'Si Phum', 'zip_code' => '50200']);
        $this->fresh = $this->product('ชื่อหมวดที่ไม่บอกว่าสด', true);
        $this->dry = $this->product('สตรอว์เบอร์รีสด (ชื่อเท่านั้น)', false);
        Setting::setValue('payment_promptpay_id', '0000000000');
    }

    public function test_one_fresh_item_hides_cash_on_delivery_and_says_why(): void
    {
        $this->pick($this->dry, $this->fresh);
        $this->get(route('member.checkout'))->assertOk()->assertDontSee('value="cod"', false)->assertSee('value="qr"', false)->assertSee(self::REASON);
    }

    public function test_the_category_tick_decides_not_its_name(): void
    {
        $this->pick($this->dry);
        $this->get(route('member.checkout'))->assertSee('value="cod"', false)->assertDontSee(self::REASON);
        $this->order()->assertSessionHasNoErrors();
        $this->assertSame(1, Order::count());
    }

    public function test_the_server_refuses_cash_on_delivery_for_fresh_goods(): void
    {
        $this->pick($this->dry, $this->fresh);
        $this->order()->assertSessionHasErrors(['payment_method' => 'ของสดต้องโอนเงินก่อน จึงเก็บเงินปลายทางไม่ได้']);
        $this->assertSame([0, 10], [Order::count(), $this->fresh->inventory->fresh()->quantity]);
    }

    public function test_fresh_goods_without_a_payment_account_cannot_be_ordered_and_show_how_to_contact_the_farm(): void
    {
        Setting::setValue('payment_promptpay_id', '');
        Setting::setValue('company_phone_1', '0000000001');
        $this->pick($this->fresh);

        $this->get(route('member.checkout'))->assertOk()->assertSee('สั่งซื้อออนไลน์ไม่ได้')->assertSee('tel:0000000001', false)
            ->assertDontSee('name="payment_method"', false)->assertDontSee('name="slip"', false)->assertDontSee('js-place-order-btn"', false);
        foreach (['cod', 'qr', 'bank_transfer'] as $method) {
            $this->order($method)->assertSessionHasErrors('payment_method');
        }
        $this->assertSame(0, Order::count());
    }

    public function test_an_admin_ticks_fresh_on_a_category_and_can_untick_it(): void
    {
        $this->actingAs(User::create(['name' => 'admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'admin', 'is_active' => true]));
        $this->post(route('admin.categories.store'), ['name' => 'ผักสมมติ', 'is_fresh' => '1'])->assertSessionHasNoErrors();
        $category = Category::where('name', 'ผักสมมติ')->sole();
        $this->assertTrue($category->is_fresh);
        $this->get(route('admin.categories.index'))->assertOk()->assertSee('name="is_fresh"', false);

        $this->put(route('admin.categories.update', $category), ['name' => 'ผักสมมติ'])->assertSessionHasNoErrors();
        $this->assertTrue($category->fresh()->is_fresh, 'a form without the tick box must not change it');
        $this->put(route('admin.categories.update', $category), ['name' => 'ผักสมมติ', 'is_fresh' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($category->fresh()->is_fresh);
    }

    public function test_the_migration_marks_the_existing_fresh_strawberry_category_only(): void
    {
        $migration = require database_path('migrations/2026_12_25_000300_add_is_fresh_to_categories.php');
        $migration->down();
        foreach (['strawberry-fresh', 'fresh-strawberry', 'dried-strawberry'] as $slug) {
            DB::table('categories')->insert(['name' => $slug, 'slug' => $slug]);
        }
        $migration->up();

        $this->assertEqualsCanonicalizing(['strawberry-fresh', 'fresh-strawberry'], Category::where('is_fresh', true)->pluck('slug')->all());
    }

    private function product(string $category, bool $fresh): Product
    {
        $n = Product::count() + 1;
        $category = Category::create(['name' => $category, 'slug' => 'demo-'.$n]);
        $category->forceFill(['is_fresh' => $fresh])->save();
        $product = Product::create(['category_id' => $category->id, 'name' => 'สินค้าสมมติ '.$n, 'slug' => 'demo-'.$n, 'sku' => 'DEMO-'.$n, 'price' => 100, 'status' => 'active']);
        Inventory::create(['product_id' => $product->id, 'quantity' => 10, 'low_stock_threshold' => 2]);

        return $product;
    }

    private function pick(Product ...$products): void
    {
        foreach ($products as $product) {
            $this->post(route('member.cart.add', $product), ['quantity' => 1])->assertSessionHasNoErrors();
        }
        $this->assertSame(count($products), CartItem::count());
    }

    private function order(string $method = 'cod')
    {
        return $this->post(route('member.checkout.store'), ['recipient_name' => 'ลูกค้าสมมติ', 'phone' => '0000000000', 'address' => '1 ถนนสมมติ', 'province' => 'เชียงใหม่',
            'district' => 'เมืองเชียงใหม่', 'subdistrict' => 'ศรีภูมิ', 'postal_code' => '50200', 'payment_method' => $method]);
    }
}

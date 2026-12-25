<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\ShippingAddress;
use App\Models\ThaiDistrict;
use App\Models\ThaiProvince;
use App\Models\ThaiSubdistrict;
use App\Models\User;
use App\Support\PromptPayQr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnePageOrderTest extends TestCase
{
    use RefreshDatabase;

    private Product $jam;

    private Product $berry;

    protected function setUp(): void
    {
        parent::setUp();
        $province = ThaiProvince::create(['name_th' => 'เชียงใหม่', 'name_en' => 'Chiang Mai']);
        $district = ThaiDistrict::create(['province_id' => $province->id, 'name_th' => 'เมืองเชียงใหม่', 'name_en' => 'Mueang Chiang Mai']);
        ThaiSubdistrict::create(['district_id' => $district->id, 'name_th' => 'ศรีภูมิ', 'name_en' => 'Si Phum', 'zip_code' => '50200']);
        $this->jam = $this->product('แยมสมมติ', 100, false);
        $this->berry = $this->product('สดสมมติ', 200, true);
        Setting::setValue('payment_promptpay_id', '0000000000');
    }

    public function test_the_page_opens_with_an_empty_cart_and_offers_products_on_the_same_page(): void
    {
        $hidden = $this->product('เลิกขายสมมติ', 50, false);
        $hidden->update(['status' => 'inactive']);

        $this->get(route('member.checkout'))->assertOk()
            ->assertSee('แยมสมมติ')->assertSee('สดสมมติ')->assertDontSee('data-product="'.$hidden->id.'"', false)
            ->assertSee('data-product="'.$this->jam->id.'"', false)
            ->assertSee('name="recipient_name"', false)
            ->assertSee('เลือกสินค้าก่อน')
            ->assertDontSee('js-place-order-btn"', false);
        $this->assertSame(0, Cart::count(), 'only looking must not create a cart');
    }

    public function test_products_address_payment_and_slip_are_on_one_page(): void
    {
        $this->choose([$this->jam->id => 1]);
        $this->get(route('member.checkout'))->assertOk()
            ->assertSee('data-product="'.$this->jam->id.'"', false)->assertSee('name="province"', false)
            ->assertSee('name="payment_method"', false)->assertSee('name="slip"', false)->assertSee('js-place-order-btn', false);
    }

    public function test_changing_quantities_updates_the_real_cart_and_returns_the_server_total(): void
    {
        $answer = $this->choose([$this->jam->id => 3], 'เชียงใหม่');
        $this->assertEquals([300, 50, 350, true], [$answer['subtotal'], $answer['shipping'], $answer['grand_total'], $answer['can_order']]);
        $this->assertSame(PromptPayQr::dataUri('0000000000', 350), $answer['promptpay_qr']);
        $this->assertSame(['cod' => true], ['cod' => str_contains($answer['payment_html'], 'value="cod"')]);

        $answer = $this->choose([$this->jam->id => 1, $this->berry->id => 2], 'เชียงใหม่');
        $this->assertEquals(550, $answer['grand_total']);
        $this->assertStringNotContainsString('value="cod"', $answer['payment_html']);
        $this->get(route('member.cart'))->assertSee('แยมสมมติ')->assertSee('สดสมมติ');

        $answer = $this->choose([$this->jam->id => 0, $this->berry->id => 0], 'เชียงใหม่');
        $this->assertSame([0, false, null], [CartItem::count(), $answer['can_order'], $answer['promptpay_qr']]);
    }

    public function test_a_quantity_above_the_stock_is_cut_to_what_is_left_and_said_so(): void
    {
        $answer = $this->choose([$this->jam->id => 25]);
        $this->assertSame(10, CartItem::sole()->quantity);
        $this->assertStringContainsString('เหลือ 10', $answer['notice']);
    }

    public function test_only_products_on_sale_and_sane_quantities_are_accepted(): void
    {
        $this->jam->update(['status' => 'inactive']);
        $this->patchJson(route('member.checkout.items'), ['items' => [$this->jam->id => 1]])->assertOk();
        $this->assertSame(0, CartItem::count());
        foreach ([-1, 1000, 'x'] as $bad) {
            $this->patchJson(route('member.checkout.items'), ['items' => [$this->berry->id => $bad]])->assertStatus(422);
        }
        $this->patchJson(route('member.checkout.items'), ['items' => [999999 => 1]])->assertOk();
        $this->assertSame(0, CartItem::count());
    }

    public function test_a_member_still_chooses_a_saved_address(): void
    {
        $member = User::create(['name' => 'member', 'email' => 'member@example.test', 'password' => 'password', 'role' => 'member', 'is_active' => true]);
        ShippingAddress::create(['user_id' => $member->id, 'recipient_name' => 'ผู้รับประจำสมมติ', 'phone' => '0000000000', 'address' => '9 ถนนสมมติ', 'province' => 'เชียงใหม่',
            'district' => 'เมืองเชียงใหม่', 'subdistrict' => 'ศรีภูมิ', 'postal_code' => '50200', 'is_default' => true]);
        $this->actingAs($member)->get(route('member.checkout'))->assertOk()->assertSee('savedAddressSelect', false)->assertSee('ผู้รับประจำสมมติ');
    }

    private function product(string $name, float $price, bool $fresh): Product
    {
        $n = Product::count() + 1;
        $category = Category::create(['name' => 'หมวด '.$name, 'slug' => 'demo-'.$n, 'is_fresh' => $fresh]);
        $product = Product::create(['category_id' => $category->id, 'name' => $name, 'slug' => 'demo-'.$n, 'sku' => 'DEMO-'.$n, 'price' => $price, 'status' => 'active']);
        Inventory::create(['product_id' => $product->id, 'quantity' => 10, 'low_stock_threshold' => 2]);

        return $product;
    }

    private function choose(array $items, ?string $province = null): array
    {
        return $this->patchJson(route('member.checkout.items'), ['items' => $items, 'province' => $province])->assertOk()->json();
    }

    private function form(array $extra = []): array
    {
        return $extra + ['recipient_name' => 'ลูกค้าสมมติ', 'phone' => '0000000000', 'address' => '1 ถนนสมมติ', 'province' => 'เชียงใหม่',
            'district' => 'เมืองเชียงใหม่', 'subdistrict' => 'ศรีภูมิ', 'postal_code' => '50200', 'payment_method' => 'cod'];
    }
}

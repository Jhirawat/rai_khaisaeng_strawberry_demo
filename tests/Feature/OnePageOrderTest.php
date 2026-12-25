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

    public function test_a_price_changed_after_the_page_was_shown_must_be_confirmed_first(): void
    {
        $seen = $this->choose([$this->jam->id => 2], 'เชียงใหม่');
        $this->jam->update(['price' => 130]);

        $answer = $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $seen['cart_key']]))->assertStatus(409)->json();
        $this->assertStringContainsString('310.00', $answer['message']);
        $this->assertEquals(310, $answer['grand_total']);
        $this->assertSame([0, 10], [Order::count(), $this->jam->inventory->fresh()->quantity]);

        $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $answer['cart_key']]))->assertOk()->assertJsonStructure(['redirect']);
        $this->assertEquals([310, 130], [Order::sole()->total, Order::sole()->items->sole()->price]);
    }

    public function test_an_order_from_a_page_without_the_key_is_also_asked_when_the_price_changed(): void
    {
        $this->choose([$this->jam->id => 2]);
        $this->jam->update(['price' => 130]);

        $this->from(route('member.checkout'))->post(route('member.checkout.store'), $this->form())
            ->assertRedirect(route('member.checkout'))->assertSessionHasErrors('total')->assertSessionHasInput('address', '1 ถนนสมมติ');
        $this->assertSame(0, Order::count());
        $this->post(route('member.checkout.store'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame('310.00', Order::sole()->total);
    }

    public function test_items_changed_in_another_tab_must_be_confirmed_even_at_the_same_total(): void
    {
        $twin = $this->product('แยมอีกแบบสมมติ', 100, false);
        $seen = $this->choose([$this->jam->id => 1], 'เชียงใหม่');
        $this->choose([$this->jam->id => 0, $twin->id => 1], 'เชียงใหม่');

        $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $seen['cart_key']]))->assertStatus(409);
        $this->assertSame(0, Order::count());
    }

    public function test_stock_that_ran_low_is_explained_before_ordering(): void
    {
        $seen = $this->choose([$this->jam->id => 5], 'เชียงใหม่');
        $this->jam->inventory->update(['quantity' => 3]);

        $answer = $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $seen['cart_key']]))->assertStatus(409)->json();
        $this->assertFalse($answer['can_order']);
        $this->assertNull($answer['promptpay_qr']);
        $this->assertStringContainsString('เหลือ 3', $answer['message']);
        $this->assertSame(0, Order::count());
    }

    public function test_the_client_can_never_set_the_amount(): void
    {
        $seen = $this->choose([$this->jam->id => 1], 'เชียงใหม่');
        $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $seen['cart_key'], 'grand_total' => 1, 'price' => 1]))->assertOk();
        $this->assertSame('150.00', Order::sole()->total);
    }

    public function test_pressing_order_twice_gives_one_order(): void
    {
        $seen = $this->choose([$this->jam->id => 1], 'เชียงใหม่');
        $first = $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $seen['cart_key']]))->assertOk()->json('redirect');
        $second = $this->postJson(route('member.checkout.store'), $this->form(['cart_key' => $seen['cart_key']]))->assertOk()->json('redirect');
        $this->assertSame([$first, 1, 9], [$second, Order::count(), $this->jam->inventory->fresh()->quantity]);
    }

    public function test_every_wrong_field_is_answered_with_its_reason_and_nothing_is_ordered(): void
    {
        $seen = $this->choose([$this->jam->id => 1], 'เชียงใหม่');
        $errors = $this->postJson(route('member.checkout.store'), ['cart_key' => $seen['cart_key'], 'recipient_name' => '', 'phone' => '12', 'province' => 'เชียงใหม่', 'payment_method' => 'qr'])
            ->assertStatus(422)->json('errors');
        foreach (['recipient_name', 'phone', 'address', 'district', 'subdistrict', 'postal_code', 'slip'] as $field) {
            $this->assertNotEmpty($errors[$field][0] ?? null, $field);
        }
        $this->assertSame([0, 1], [Order::count(), CartItem::sole()->quantity]);
    }

    public function test_without_scripts_the_page_comes_back_with_the_answers_and_the_reasons(): void
    {
        $this->choose([$this->jam->id => 1]);
        $this->from(route('member.checkout'))->followingRedirects()
            ->post(route('member.checkout.store'), $this->form(['phone' => '12', 'address' => '77 ถนนที่กรอกไว้', 'payment_method' => 'qr']))
            ->assertOk()->assertSee('77 ถนนที่กรอกไว้')->assertSee('data-value="ศรีภูมิ"', false)
            ->assertSee('เบอร์โทรต้องเป็นตัวเลขเท่านั้น 9-10 หลัก')->assertSee('data-errors=', false);
    }

    public function test_pressing_too_often_is_answered_without_leaving_the_page(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('member.checkout.store'), []);
        }
        $this->postJson(route('member.checkout.store'), [])->assertStatus(429)->assertJsonPath('message', 'กดบ่อยเกินไป กรุณารอ 1 นาทีแล้วลองใหม่');
    }

    public function test_every_field_has_its_own_label_and_the_page_one_main_heading(): void
    {
        Setting::setValue('payment_bank_name', 'ธนาคารสมมติ');
        Setting::setValue('payment_bank_account_number', '0000000000');
        Setting::setValue('payment_bank_account_name', 'บัญชีสมมติ');
        $this->choose([$this->jam->id => 1]);
        $page = new \DOMDocument;
        @$page->loadHTML('<?xml encoding="utf-8">'.$this->get(route('member.checkout'))->getContent());
        $xpath = new \DOMXPath($page);

        $this->assertSame(1, $xpath->query('//h1')->length);
        foreach ($xpath->query('//form[@id="orderForm"]//*[self::input or self::select or self::textarea][not(@type="hidden")]') as $field) {
            $id = $field->getAttribute('id');
            $labelled = $field->getAttribute('aria-label') !== '' || ($id !== '' && $xpath->query("//label[@for='{$id}']")->length === 1) || $xpath->query('ancestor::label', $field)->length === 1;
            $this->assertTrue($labelled, 'no label: '.$field->getAttribute('name'));
        }
    }

    public function test_the_total_is_not_promised_before_the_shipping_fee_is_known(): void
    {
        $this->assertStringNotContainsString('order-total', $this->choose([$this->jam->id => 1])['summary_html']);
        $this->assertStringContainsString('order-total', $this->choose([$this->jam->id => 1], 'เชียงใหม่')['summary_html']);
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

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
use App\Services\OrderWorkflowService;
use App\Services\SlipOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestOrderTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '0000000001';

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $province = ThaiProvince::create(['name_th' => 'เชียงใหม่', 'name_en' => 'Chiang Mai']);
        $district = ThaiDistrict::create(['province_id' => $province->id, 'name_th' => 'เมืองเชียงใหม่', 'name_en' => 'Mueang Chiang Mai']);
        ThaiSubdistrict::create(['district_id' => $district->id, 'name_th' => 'ศรีภูมิ', 'name_en' => 'Si Phum', 'zip_code' => '50200']);
        $category = Category::create(['name' => 'สมมติ', 'slug' => 'demo', 'status' => 'active']);
        $this->product = Product::create(['category_id' => $category->id, 'name' => 'กล่องสมมติ', 'slug' => 'demo', 'sku' => 'DEMO-1', 'price' => 150, 'status' => 'active']);
        Inventory::create(['product_id' => $this->product->id, 'quantity' => 100, 'low_stock_threshold' => 2]);
    }

    public function test_a_visitor_can_browse_fill_a_cart_and_reach_checkout_without_an_account(): void
    {
        $this->get(route('member.cart'))->assertOk();
        $this->assertSame(0, Cart::count(), 'looking at an empty cart must not write to the database');

        $this->get(route('shop.product', $this->product))->assertOk()->assertSee(route('member.cart.add', $this->product));
        $this->addToCart(2);
        $this->get(route('member.cart'))->assertOk()->assertSee('กล่องสมมติ');
        $this->get(route('member.checkout'))->assertOk()->assertSee('name="recipient_name"', false);
        $this->getJson(route('member.checkout.summary', ['province' => 'เชียงใหม่']))->assertOk()->assertJson(['grand_total' => 350]);
    }

    public function test_a_guest_order_uses_the_normal_stock_and_order_records(): void
    {
        $order = $this->placeOrder();

        $this->assertNull($order->user_id);
        $this->assertSame('confirmed', $order->status);
        $this->assertSame('350.00', $order->total);
        $this->assertSame(98, $this->stock());
        $this->assertDatabaseHas('inventory_logs', ['type' => 'order_deduct', 'quantity' => 2, 'user_id' => null]);
        $this->get(route('guest.orders.show', $order->order_number))->assertOk()->assertSee($order->order_number)->assertSee('ลูกค้าสมมติ');
    }

    public function test_pressing_the_button_again_returns_the_same_order(): void
    {
        $order = $this->placeOrder();
        $this->checkout()->assertRedirect(route('guest.orders.show', $order->order_number));

        // Two simultaneous requests: the second one loaded its session before the first had saved it.
        session()->forget('guest_orders');
        $this->checkout()->assertRedirect(route('guest.orders.show', $order->order_number));
        $this->get(route('guest.orders.show', $order->order_number))->assertOk();

        $this->assertSame(1, Order::count());
        $this->assertSame(98, $this->stock());
    }

    public function test_an_unpaid_guest_transfer_expires_through_the_order_workflow_and_returns_stock_once(): void
    {
        Storage::fake('local');
        Setting::setValue('payment_promptpay_id', '0000000000');
        $this->app->instance(SlipOcrService::class, new class extends SlipOcrService
        {
            public function analyze(string $absolutePath, ?float $expectedAmount = null): array
            {
                return ['status' => 'needs_review', 'score' => 0, 'text' => '', 'note' => 'test'];
            }
        });
        $this->addToCart(2);
        $this->checkout(['payment_method' => 'qr', 'slip' => UploadedFile::fake()->image('slip.png')])->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertSame('pending_payment', $order->status);
        Storage::disk('local')->assertExists($order->payment->slip_path);
        $this->travel(25)->hours();
        $this->assertTrue(app(OrderWorkflowService::class)->expire($order));
        $this->assertFalse(app(OrderWorkflowService::class)->expire($order));
        $this->assertSame(100, $this->stock());
    }

    public function test_tracking_needs_the_number_and_the_phone(): void
    {
        $order = $this->placeOrder();
        $this->becomeSomeoneElse();

        $this->track(strtolower($order->order_number), '000-000-0001')->assertRedirect(route('guest.orders.show', $order->order_number));
        $this->get(route('guest.orders.show', $order->order_number))->assertOk()->assertSee($order->order_number);
    }

    public function test_a_wrong_number_a_wrong_phone_and_a_members_order_look_exactly_the_same(): void
    {
        $guest = $this->placeOrder();
        $member = $this->memberOrder();
        $answers = [];
        foreach ([['MYH00000000000000XXXXXX', self::PHONE], [$guest->order_number, '0000000009'], [$member->order_number, self::PHONE]] as [$number, $phone]) {
            $this->becomeSomeoneElse();
            $response = $this->track($number, $phone);
            $answers[] = [$response->getStatusCode(), $response->headers->get('Location'), session('errors')->getBag('default')->toArray()];
            $this->assertNull(session('guest_orders'));
        }

        $this->assertSame($answers[0], $answers[1]);
        $this->assertSame($answers[0], $answers[2]);
    }

    public function test_tracking_guesses_are_limited_per_visitor(): void
    {
        $order = $this->placeOrder();
        $this->becomeSomeoneElse();
        for ($i = 0; $i < config('guest_orders.track_attempts_per_ip'); $i++) {
            $this->track("MYH-NOT-REAL-{$i}", self::PHONE);
        }

        $this->track($order->order_number, self::PHONE);
        $this->assertNull(session('guest_orders'));
    }

    public function test_phone_guesses_on_one_order_are_limited_across_visitors_whether_or_not_it_exists(): void
    {
        $order = $this->placeOrder();
        $answers = [];
        foreach ([$order->order_number, 'MYH00000000000000XXXXXX'] as $n => $number) {
            for ($i = 0; $i <= config('guest_orders.track_attempts_per_order'); $i++) {
                $this->becomeSomeoneElse("198.51.{$n}.{$i}");
                $this->track($number, '0000000009');
            }
            $answers[] = session('errors')->getBag('default')->toArray();
        }
        $this->assertSame($answers[0], $answers[1]);

        $this->becomeSomeoneElse('203.0.113.200');
        $this->track($order->order_number, self::PHONE);
        $this->assertNull(session('guest_orders'));
    }

    public function test_visitors_behind_the_hosting_proxy_are_counted_separately(): void
    {
        $seen = [];
        Route::middleware('web')->get('/_ip', fn () => request()->ip());
        foreach (['203.0.113.5', '203.0.113.6'] as $ip) {
            $seen[] = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->get('/_ip', ['X-Forwarded-For' => "1.1.1.1, {$ip}"])->getContent();
        }

        $this->assertSame(['203.0.113.5', '203.0.113.6'], $seen);
    }

    #[DataProvider('strangers')]
    public function test_nobody_else_can_open_a_guest_order_receipt_or_slip(string $who): void
    {
        $order = $this->placeOrder();
        $order->forceFill(['status' => 'delivered'])->save();
        $this->becomeSomeoneElse();
        if ($who === 'member') {
            $this->actingAs($this->user('member'));
        }

        foreach (['guest.orders.show', 'guest.orders.receipt', 'guest.orders.receipt.download'] as $route) {
            $real = $this->get(route($route, $order->order_number));
            $missing = $this->get(route($route, 'MYH00000000000000XXXXXX'));
            $real->assertRedirect(route('guest.orders.track'));
            $missing->assertRedirect(route('guest.orders.track'));
        }
        foreach ([route('receipts.show', $order), route('receipts.download', $order), route('member.orders.show', $order), route('admin.payments.slip', $order->payment)] as $url) {
            $response = $this->get($url);
            $who === 'member' ? $response->assertForbidden() : $response->assertRedirect(route('login'));
        }
    }

    public static function strangers(): array
    {
        return ['another visitor' => ['visitor'], 'a signed-in member' => ['member']];
    }

    public function test_a_guest_cannot_open_member_orders(): void
    {
        $member = $this->memberOrder();
        $this->becomeSomeoneElse();
        session(['guest_orders' => [$member->id]]);

        $this->get(route('guest.orders.show', $member->order_number))->assertRedirect(route('guest.orders.track'));
    }

    public function test_the_guest_can_open_their_own_receipt_once_it_can_be_issued(): void
    {
        $order = $this->placeOrder();
        $this->get(route('guest.orders.receipt', $order->order_number))->assertForbidden();
        $order->forceFill(['status' => 'delivered'])->save();

        $this->get(route('guest.orders.receipt', $order->order_number))->assertOk()->assertSee('ลูกค้าสมมติ')
            ->assertSee(route('guest.orders.show', $order->order_number));
        $this->get(route('guest.orders.receipt.download', $order->order_number))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $this->get(route('guest.orders.show', $order->order_number))->headers->get('Cache-Control'));
    }

    public function test_a_visitor_cannot_touch_another_visitors_cart(): void
    {
        $this->addToCart(2);
        $item = CartItem::sole();
        $this->becomeSomeoneElse();

        $this->patch(route('member.cart.update', $item), ['quantity' => 9])->assertForbidden();
        $this->delete(route('member.cart.destroy', $item))->assertForbidden();
        $this->addToCart(1);
        $this->patch(route('member.cart.update', $item), ['quantity' => 9])->assertForbidden();
        $this->actingAs($this->user('member'))->patch(route('member.cart.update', $item), ['quantity' => 9])->assertForbidden();
        $this->assertSame(2, $item->fresh()->quantity);
    }

    public function test_orders_per_phone_are_limited_without_touching_stock(): void
    {
        for ($i = 0; $i < config('guest_orders.orders_per_phone_per_day'); $i++) {
            $this->becomeSomeoneElse("198.51.100.{$i}");
            $this->placeOrder();
        }
        $before = $this->stock();
        $this->becomeSomeoneElse('198.51.100.99');
        $this->addToCart(2);

        $this->checkout()->assertSessionHasErrors('phone');
        $this->assertSame($before, $this->stock());
        $this->assertSame(config('guest_orders.orders_per_phone_per_day'), Order::count());

        $this->travel(25)->hours();
        $this->checkout()->assertSessionHasNoErrors();
    }

    public function test_orders_per_device_are_limited_even_with_new_phones(): void
    {
        for ($i = 0; $i < config('guest_orders.orders_per_device_per_day'); $i++) {
            $this->placeOrder(['phone' => '000000010'.$i]);
        }
        $this->addToCart(2);

        $this->checkout(['phone' => '0000000200'])->assertSessionHasErrors('phone');
        $this->assertSame(config('guest_orders.orders_per_device_per_day'), Order::count());
    }

    public function test_members_are_not_affected_by_guest_limits(): void
    {
        config(['guest_orders.orders_per_phone_per_day' => 0, 'guest_orders.orders_per_device_per_day' => 0]);

        $order = $this->memberOrder();

        $this->assertNotNull($order->user_id);
        $this->get(route('member.orders.show', $order))->assertOk();
    }

    public function test_the_cart_follows_the_visitor_when_they_sign_in(): void
    {
        $member = $this->user('member');
        $cart = Cart::create(['user_id' => $member->id]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $this->product->id, 'quantity' => 1, 'price' => 150]);
        $this->addToCart(2);

        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertSessionHasNoErrors();

        $this->assertSame(3, $cart->items()->sole()->quantity);
        $this->assertSame(1, Cart::count());
    }

    public function test_back_office_shows_who_the_guest_is(): void
    {
        $order = $this->placeOrder(['recipient_name' => '=ชื่อสมมติ']);
        $this->actingAs($this->user('admin'));

        $this->get(route('admin.orders.index', ['search' => 'ชื่อสมมติ']))->assertOk()->assertSee('=ชื่อสมมติ');
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('=ชื่อสมมติ');
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('=ชื่อสมมติ');
        // A name typed by a stranger must not run as a spreadsheet formula.
        $this->assertStringContainsString("'=ชื่อสมมติ", $this->get(route('admin.exports.orders'))->streamedContent());
    }

    private function addToCart(int $quantity): void
    {
        $this->post(route('member.cart.add', $this->product), ['quantity' => $quantity])->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    private function checkout(array $change = []): TestResponse
    {
        return $this->post(route('member.checkout.store'), $change + [
            'recipient_name' => 'ลูกค้าสมมติ', 'phone' => self::PHONE, 'address' => '1 ถนนสมมติ', 'province' => 'เชียงใหม่',
            'district' => 'เมืองเชียงใหม่', 'subdistrict' => 'ศรีภูมิ', 'postal_code' => '50200', 'payment_method' => 'cod',
        ]);
    }

    private function placeOrder(array $change = []): Order
    {
        $this->addToCart(2);
        $this->checkout($change)->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    private function memberOrder(): Order
    {
        $this->becomeSomeoneElse();
        $this->actingAs($this->user('member'));
        $order = $this->placeOrder();

        return $order;
    }

    private function track(string $number, string $phone): TestResponse
    {
        return $this->from(route('guest.orders.track'))->post(route('guest.orders.find'), ['order_number' => $number, 'phone' => $phone]);
    }

    private function becomeSomeoneElse(string $ip = '203.0.113.1'): void
    {
        auth()->logout();
        $this->flushSession();
        $this->defaultCookies = [];
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function user(string $role): User
    {
        return User::create(['name' => "สมมติ {$role}", 'email' => uniqid($role).'@example.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
    }

    private function stock(): int
    {
        return (int) Inventory::where('product_id', $this->product->id)->value('quantity');
    }
}

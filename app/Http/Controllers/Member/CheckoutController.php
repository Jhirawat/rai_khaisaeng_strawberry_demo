<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Inventory;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\SlipOcrService;
use App\Support\GuestOrders;
use App\Support\PaymentAccount;
use App\Support\ValidatesThaiAddress;
use App\Support\Vat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    use ValidatesThaiAddress;

    public function form()
    {
        $cart = (Cart::current() ?? new Cart)->load('items.product.inventory', 'items.product.images');
        $addresses = auth()->check() ? ShippingAddress::where('user_id', auth()->id())->orderByDesc('is_default')->latest()->get() : collect();
        $defaultAddress = $addresses->firstWhere('is_default', true) ?: $addresses->first();
        $chosen = $cart->items->pluck('product_id');
        $products = Product::with('category', 'images', 'inventory')
            ->where('status', 'active')->whereRelation('inventory', 'quantity', '>', 0)->whereNotIn('id', $chosen)
            ->orderBy('category_id')->orderBy('id')->get();

        return view('member.checkout', $this->pageState($cart, old('province', $defaultAddress?->province), old('payment_method'))
            + compact('addresses', 'defaultAddress', 'products'));
    }

    public function summary(Request $request)
    {
        $data = $request->validate(['province' => 'nullable|string|max:100', 'payment_method' => 'nullable|string|max:20']);

        return $this->stateResponse($data);
    }

    /** Sets quantities in the visitor's own cart; the order itself is still placed only by store(). */
    public function updateItems(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|max:100',
            'items.*' => 'required|integer|min:0|max:999',
            'province' => 'nullable|string|max:100',
            'payment_method' => 'nullable|string|max:20',
        ]);
        $products = Product::with('inventory')->whereIn('id', array_keys($data['items']))->get()->keyBy('id');
        $cart = Cart::current();
        $notice = [];
        foreach ($data['items'] as $productId => $quantity) {
            $product = $products->get($productId);
            $available = $product?->status === 'active' ? (int) $product->inventory?->quantity : 0;
            if ($product && $quantity > $available) {
                $notice[] = __(':product: only :count left', ['product' => $product->display_name, 'count' => $available]);
                $quantity = $available;
            }
            if (! $product || $quantity < 1) {
                $cart?->items()->where('product_id', $productId)->delete();

                continue;
            }
            $cart ??= Cart::currentOrCreate();
            $cart->items()->updateOrCreate(['product_id' => $productId], ['quantity' => $quantity, 'price' => $product->price]);
        }

        return $this->stateResponse($data, implode(' · ', $notice));
    }

    private function stateResponse(array $data, string $notice = '', int $status = 200): JsonResponse
    {
        $cart = (Cart::current() ?? new Cart)->load('items.product.inventory');
        $state = $this->pageState($cart, $data['province'] ?? null, $data['payment_method'] ?? null);

        return response()->json($state['summary'] + [
            'promptpay_qr' => $state['qr'],
            'can_order' => $state['canOrder'],
            'notice' => $notice,
            'message' => $notice,
            'cart_key' => $state['cartKey'],
            'items' => $cart->items->map(fn (CartItem $item) => ['product_id' => $item->product_id, 'quantity' => $item->quantity, 'available' => $item->available(), 'price_text' => '฿'.number_format($item->price, 2).' · '.__(':count left', ['count' => $item->available()])])->values(),
            'summary_html' => view('member._order_summary', $state)->render(),
            'payment_html' => view('member._order_payment', $state)->render(),
        ], $status);
    }

    /** Everything on the order page that depends on the cart, the province or the shop settings. */
    private function pageState(Cart $cart, ?string $province, ?string $method): array
    {
        $cart->useCurrentPrices();
        $summary = $this->orderSummary($cart, $province);
        $methods = PaymentAccount::methods($cart);
        $canOrder = $cart->items->isNotEmpty() && $methods !== [] && $cart->items->every(fn (CartItem $item) => $item->available() >= $item->quantity);

        return [
            'cart' => $cart,
            'province' => $province,
            'summary' => $summary,
            'account' => PaymentAccount::all(),
            'methods' => $methods,
            'chosenMethod' => in_array($method, $methods, true) ? $method : ($methods[0] ?? null),
            'hasFreshGoods' => $cart->hasFreshGoods(),
            'canOrder' => $canOrder,
            'cartKey' => $this->cartKey($cart, $summary),
            // No QR until the shipping fee is known: its amount must be the order total.
            'qr' => $province && $canOrder ? PaymentAccount::qrFor($summary['grand_total']) : null,
        ];
    }

    public function store(Request $r)
    {
        $response = $this->placeOrder($r);

        return $r->expectsJson() && $response instanceof RedirectResponse
            ? response()->json(['redirect' => $response->getTargetUrl()])
            : $response;
    }

    private function placeOrder(Request $r)
    {
        if (Vat::rate() <= 0) {
            // No tax invoice without VAT registration, even from a page opened before VAT was turned off.
            foreach (['needs_tax_invoice', 'customer_tax_id', 'customer_tax_name', 'customer_tax_address'] as $field) {
                $r->offsetUnset($field);
            }
        }

        $cart = Cart::current();
        $methodRefused = $this->methodRefused($cart, $r->input('payment_method'));
        $d = $r->validate([
            'recipient_name' => 'required|string|max:255',
            'phone' => ['required', 'regex:/^[0-9]{9,10}$/'],
            'address' => 'required|string|max:1000',
            'province' => 'required|string|max:100',
            'district' => 'required|string|max:100',
            'subdistrict' => 'required|string|max:100',
            'postal_code' => ['required', 'regex:/^[0-9]{5}$/'],
            'payment_method' => ['required', Rule::in(PaymentAccount::methods($cart))],
            'slip' => 'required_if:payment_method,bank_transfer,qr|nullable|image|mimes:jpg,jpeg,png|max:5120',
            'needs_tax_invoice' => 'nullable|boolean',
            'customer_tax_id' => ['required_if:needs_tax_invoice,1', 'nullable', 'digits:13'],
            'customer_tax_name' => 'nullable|string|max:255',
            'customer_tax_address' => 'nullable|string|max:1000',
        ], [
            'recipient_name.required' => 'กรุณากรอกชื่อผู้รับ',
            'phone.required' => 'กรุณากรอกเบอร์โทร',
            'phone.regex' => 'เบอร์โทรต้องเป็นตัวเลขเท่านั้น 9-10 หลัก',
            'address.required' => 'กรุณากรอกที่อยู่',
            'province.required' => 'กรุณาเลือกจังหวัด',
            'district.required' => 'กรุณาเลือกอำเภอ/เขต',
            'subdistrict.required' => 'กรุณาเลือกตำบล/แขวง',
            'postal_code.required' => 'กรุณาเลือกรหัสไปรษณีย์',
            'postal_code.regex' => 'รหัสไปรษณีย์ต้องเป็นตัวเลข 5 หลัก',
            'payment_method.required' => 'กรุณาเลือกวิธีชำระเงิน',
            'payment_method.in' => $methodRefused,
            'slip.required_if' => 'กรุณาอัปโหลดสลิปเมื่อเลือก QR Code หรือโอนผ่านธนาคาร',
            'slip.image' => 'สลิปต้องเป็นไฟล์รูปภาพเท่านั้น',
            'slip.mimes' => 'สลิปต้องเป็นไฟล์ jpg, jpeg หรือ png เท่านั้น',
            'slip.uploaded' => 'อัปโหลดสลิปไม่สำเร็จ กรุณาลองใหม่ ไฟล์ต้องไม่เกิน 5MB',
            'slip.max' => 'สลิปต้องมีขนาดไม่เกิน 5MB',
            'customer_tax_id.required_if' => 'กรุณากรอกเลขประจำตัวผู้เสียภาษี',
            'customer_tax_id.digits' => 'เลขประจำตัวผู้เสียภาษีต้องเป็นตัวเลข 13 หลัก',
        ]);

        $d = $this->validateThaiAddressOrFail($d, true);

        $slipAnalysis = null;
        if ($r->hasFile('slip')) {
            $slipAnalysis = app(SlipOcrService::class)->analyze($r->file('slip')->getRealPath());
            if (($slipAnalysis['status'] ?? null) === 'invalid') {
                throw ValidationException::withMessages([
                    'slip' => 'รูปที่อัปโหลดไม่พบข้อมูลที่คล้ายสลิปโอนเงิน กรุณาอัปโหลดสลิปจากธนาคารหรือ PromptPay ใหม่',
                ]);
            }
        }

        $cart = Cart::current()?->load('items.product.inventory');
        if (! $cart || $cart->items->isEmpty()) {
            if (auth()->guest() && $placed = GuestOrders::justPlaced()) {
                return $this->toGuestOrder($placed);
            }

            return redirect()->route('member.cart')->with('error', __('Your cart is empty. Please choose products before checkout.'));
        }

        foreach ($cart->items as $item) {
            $available = $item->available();
            if ($available < $item->quantity) {
                return $this->notEnoughStock($r, $item, $available);
            }
        }

        $userId = auth()->id();
        $cartId = $cart->id;

        $place = fn () => DB::transaction(function () use ($d, $r, $slipAnalysis, $userId, $cartId) {
            $lockedUser = $userId ? User::withTrashed()->lockForUpdate()->find($userId) : null;
            if ($userId && (! $lockedUser || $lockedUser->trashed() || ! $lockedUser->is_active)) {
                return redirect()->route('login')->with('error', 'ไม่สามารถสร้างคำสั่งซื้อได้ เนื่องจากบัญชีไม่ได้เปิดใช้งาน');
            }

            // Edge case: lock ตะกร้าใน Transaction ป้องกัน double submit / กด Checkout ซ้ำพร้อมกัน
            $cart = Cart::whereKey($cartId)->lockForUpdate()->first();
            if (! $cart) {
                return redirect()->route('member.cart')->with('error', __('Your cart is empty. Please choose products before checkout.'));
            }
            $cart->load('items.product.inventory');
            if ($cart->items->isEmpty()) {
                if (! $userId) {
                    $placed = GuestOrders::justPlaced();

                    return $placed ? $this->toGuestOrder($placed) : redirect()->route('member.cart');
                }

                return redirect()->route('member.orders')->with('success', 'คำสั่งซื้อล่าสุดถูกสร้างแล้ว หรือไม่มีสินค้าในตะกร้า');
            }

            if (! $userId) {
                GuestOrders::enforceLimits($d['phone']);
            }

            // Asked again under the lock: the cart or the category may have changed since the page was checked.
            if (! in_array($d['payment_method'], PaymentAccount::methods($cart), true)) {
                throw ValidationException::withMessages(['payment_method' => $this->methodRefused($cart, $d['payment_method'])]);
            }

            foreach ($cart->items as $item) {
                $inventory = Inventory::where('product_id', $item->product_id)->lockForUpdate()->first();
                $available = (int) optional($inventory)->quantity;
                if (! $item->product || $item->product->status !== 'active') {
                    $available = 0;
                }
                if ($item->quantity < 1 || $item->quantity > 999 || $available < $item->quantity) {
                    return $this->notEnoughStock($r, $item, $available);
                }
            }

            $repriced = $cart->useCurrentPrices();
            $summary = $this->orderSummary($cart, $d['province'] ?? null);
            $seen = $r->input('cart_key');
            if ($seen === null ? $repriced : $seen !== $this->cartKey($cart, $summary)) {
                // Returned, not thrown: the current prices stay saved for the customer to look at.
                return $this->askAgain($r, 'total', __('Your items or total changed. The new total is ฿:total. Please check it and place the order again.', ['total' => number_format($summary['grand_total'], 2)])
                    .($r->hasFile('slip') ? ' '.__('If you have already transferred, contact the farm before paying more.') : ''));
            }
            $isCashOnDelivery = $d['payment_method'] === 'cod';

            $order = Order::create([
                'user_id' => $userId,
                'guest_token' => $userId ? null : $cart->guest_token,
                'guest_name' => $userId ? null : $d['recipient_name'],
                'guest_phone' => $userId ? null : $d['phone'],
                'order_number' => Order::generateOrderNumber(),
                'status' => $isCashOnDelivery ? 'confirmed' : 'pending_payment',
                'payment_status' => 'pending',
                'subtotal' => $summary['subtotal'],
                'shipping_fee' => $summary['shipping'],
                'vat_amount' => $summary['vat'],
                'vat_rate' => $summary['vat_rate'] > 0 ? $summary['vat_rate'] : null,
                'before_vat_amount' => $summary['before_vat'],
                'withholding_tax_amount' => $summary['withholding'],
                'shipping_rule_note' => $summary['shipping_note'],
                'total' => $summary['grand_total'],
                'shipping_address_snapshot' => json_encode($d, JSON_UNESCAPED_UNICODE),
                'needs_tax_invoice' => (bool) ($d['needs_tax_invoice'] ?? false),
                'customer_tax_id' => $d['customer_tax_id'] ?? null,
                'customer_tax_name' => $d['customer_tax_name'] ?? null,
                'customer_tax_address' => ($d['customer_tax_address'] ?? null) ?: null,
                'ordered_at' => now(),
                'expires_at' => $isCashOnDelivery ? null : now()->addDay(),
            ]);

            foreach ($cart->items as $i) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $i->product_id,
                    'product_name' => $i->product->display_name,
                    'quantity' => $i->quantity,
                    'price' => $i->price,
                    'total' => $i->price * $i->quantity,
                ]);

                $inv = Inventory::where('product_id', $i->product_id)->lockForUpdate()->first();
                $inv->decrement('quantity', $i->quantity);
                InventoryLog::create([
                    'inventory_id' => $inv->id,
                    'type' => 'order_deduct',
                    'quantity' => $i->quantity,
                    'note' => 'ตัดสต๊อกจากคำสั่งซื้อ '.$order->order_number,
                    'user_id' => $userId,
                ]);
            }

            $slip = $r->file('slip') ? $r->file('slip')->store('payment_slips', 'local') : null;
            Payment::create([
                'order_id' => $order->id,
                'method' => $d['payment_method'],
                'amount' => $order->total,
                'slip_path' => $slip,
                'slip_disk' => $slip ? 'local' : null,
                'status' => 'pending',
                'slip_review_status' => $slipAnalysis['status'] ?? ($slip ? 'needs_review' : 'not_required'),
                'slip_ocr_score' => $slipAnalysis['score'] ?? 0,
                'slip_ocr_text' => $slipAnalysis['text'] ?? null,
                'slip_ocr_note' => $slipAnalysis['note'] ?? null,
            ]);
            Shipment::create(['order_id' => $order->id]);
            $cart->items()->delete();
            if (! $userId) {
                GuestOrders::countOrder();

                return $this->toGuestOrder($order);
            }

            return redirect()->route('member.orders.show', $order)->with('success', __('Order created successfully').' · '.$order->order_number.' · '.__('Please keep your order number for tracking.'));
        });

        return $userId ? $place() : GuestOrders::onePerPhone($d['phone'], $place);
    }

    /** Nothing was ordered: show the current items and total, and let the customer decide. */
    private function askAgain(Request $r, string $field, string $message)
    {
        return $r->expectsJson()
            ? $this->stateResponse($r->only('province', 'payment_method'), $message, 409)
            : redirect()->route('member.checkout')->withInput($r->except('slip', 'cart_key'))->withErrors([$field => $message]);
    }

    private function notEnoughStock(Request $r, CartItem $item, int $available)
    {
        return $r->expectsJson()
            ? $this->askAgain($r, 'items', __(':product: only :count left', ['product' => $item->product?->display_name ?? __('Product no longer sold'), 'count' => $available]))
            : response()->view('member.stock_error', ['item' => $item, 'product' => $item->product, 'available' => $available, 'requested' => $item->quantity]);
    }

    /** Stands for exactly the items, prices and total a customer was shown. */
    private function cartKey(Cart $cart, array $summary): string
    {
        $lines = $cart->items->sortBy('product_id')->map(fn (CartItem $item) => $item->product_id.'x'.$item->quantity.'@'.number_format($item->price, 2, '.', ''));

        return sha1($lines->implode('|').'='.number_format($summary['grand_total'], 2, '.', ''));
    }

    private function methodRefused(?Cart $cart, mixed $method): string
    {
        return $method === 'cod' && $cart?->hasFreshGoods()
            ? __('Fresh produce must be paid by transfer first, so cash on delivery is not available')
            : __('This payment method is not open yet. Please choose another one or contact the farm.');
    }

    private function toGuestOrder(Order $order): RedirectResponse
    {
        GuestOrders::allow($order);

        return redirect()->route('guest.orders.show', $order->order_number)->with('success', __('Order created successfully').' · '.$order->order_number);
    }

    private function orderSummary(Cart $cart, ?string $province = null): array
    {
        $subtotal = (float) $cart->items->sum(fn ($i) => $i->price * $i->quantity);
        $qty = (int) $cart->items->sum('quantity');
        $shipping = $this->shippingFee($province, $qty);
        // ราคาสินค้าเป็นราคาที่รวม VAT แล้ว ส่วนค่าจัดส่งบวกแยกทีหลัง
        $grand = $subtotal + $shipping;
        $vatRate = Vat::rate();
        $withholdingRate = (float) Setting::getValue('withholding_tax_rate', '0');
        $beforeVat = $vatRate > 0 ? round($subtotal / (1 + ($vatRate / 100)), 2) : $subtotal;
        $vat = round($subtotal - $beforeVat, 2);
        $withholding = $withholdingRate > 0 ? round($beforeVat * ($withholdingRate / 100), 2) : 0;

        return [
            'subtotal' => $subtotal,
            'quantity' => $qty,
            'shipping' => $shipping,
            'grand_total' => $grand,
            'before_vat' => $beforeVat,
            'vat' => $vat,
            'withholding' => $withholding,
            'vat_rate' => $vatRate,
            'withholding_rate' => $withholdingRate,
            'shipping_note' => $this->shippingNote($province, $qty),
        ];
    }

    private function shippingFee(?string $province, int $qty): float
    {
        $isChiangMai = in_array(trim((string) $province), ['เชียงใหม่', 'Chiang Mai', 'chiang mai'], true);
        $fee = $isChiangMai ? 50 : 100;
        if ($qty > 10) {
            $fee += 50;
        }

        return $fee;
    }

    private function shippingNote(?string $province, int $qty): string
    {
        $isChiangMai = in_array(trim((string) $province), ['เชียงใหม่', 'Chiang Mai', 'chiang mai'], true);
        $note = $isChiangMai ? 'เชียงใหม่เริ่มต้น 50 บาท' : 'ต่างจังหวัด 100 บาท';
        if ($qty > 10) {
            $note .= ' + สินค้ามากกว่า 10 ชิ้น เพิ่ม 50 บาท';
        }

        return $note;
    }
}

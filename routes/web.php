<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CompanySettingsController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ShippingController;
use App\Http\Controllers\Admin\SocialLoginStatusController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\GuestOrderController;
use App\Http\Controllers\Member\CartController;
use App\Http\Controllers\Member\CheckoutController;
use App\Http\Controllers\Member\OrderController as MemberOrderController;
use App\Http\Controllers\Member\ProfileController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

Route::get('/language/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['th', 'en'], true), 404);
    session(['locale' => $locale]);

    return back();
})->name('language.switch');

Route::get('/api/address/provinces', [AddressController::class, 'provinces'])->name('api.address.provinces');
Route::get('/api/address/provinces/{province}/districts', [AddressController::class, 'districts'])->name('api.address.districts');
Route::get('/api/address/districts/{district}/subdistricts', [AddressController::class, 'subdistricts'])->name('api.address.subdistricts');

Route::get('/', [ShopController::class, 'home'])->name('shop.home');
Route::get('/products', [ShopController::class, 'products'])->name('shop.products');
Route::get('/products/{product}', [ShopController::class, 'show'])->name('shop.product');

Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/auth/{provider}/redirect', [AuthController::class, 'redirectToProvider'])->name('social.redirect');
Route::get('/auth/{provider}/callback', [AuthController::class, 'handleProviderCallback'])->name('social.callback');

Route::middleware(['auth'])->get('/receipts/{order}', [ReceiptController::class, 'show'])->name('receipts.show');
Route::middleware(['auth'])->get('/receipts/{order}/download', [ReceiptController::class, 'download'])->name('receipts.download');

// ตะกร้าและสั่งซื้อใช้ได้ทั้งสมาชิกและคนที่ไม่มีบัญชี
Route::prefix('member')->name('member.')->group(function () {
    Route::get('/cart', [CartController::class, 'index'])->name('cart');
    Route::post('/cart/add/{product}', [CartController::class, 'add'])->name('cart.add');
    Route::patch('/cart/item/{item}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/cart/item/{item}', [CartController::class, 'destroy'])->name('cart.destroy');
    Route::get('/checkout', [CheckoutController::class, 'form'])->name('checkout');
    Route::get('/checkout/summary', [CheckoutController::class, 'summary'])->name('checkout.summary');
    Route::patch('/checkout/items', [CheckoutController::class, 'updateItems'])->name('checkout.items');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:guest-checkout')->name('checkout.store');
});

// ออเดอร์ที่ไม่มีบัญชี: เปิดได้เฉพาะเครื่องที่สั่ง หรือคนที่กรอกเลขออเดอร์และเบอร์ตรงกัน
Route::name('guest.orders.')->group(function () {
    Route::get('/track-order', [GuestOrderController::class, 'track'])->name('track');
    Route::post('/track-order', [GuestOrderController::class, 'find'])->name('find');
    Route::get('/orders/{number}', [GuestOrderController::class, 'show'])->name('show');
    Route::get('/orders/{number}/receipt', [ReceiptController::class, 'guestShow'])->name('receipt');
    Route::get('/orders/{number}/receipt/download', [ReceiptController::class, 'guestDownload'])->name('receipt.download');
});

Route::middleware(['auth'])->prefix('member')->name('member.')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/addresses', [ProfileController::class, 'storeAddress'])->name('addresses.store');
    Route::patch('/addresses/{address}', [ProfileController::class, 'updateAddress'])->name('addresses.update');
    Route::delete('/addresses/{address}', [ProfileController::class, 'destroyAddress'])->name('addresses.destroy');
    Route::get('/orders', [MemberOrderController::class, 'index'])->name('orders');
    Route::get('/orders/{order}', [MemberOrderController::class, 'show'])->name('orders.show');
});

// หลังบ้าน: staff/admin/super_admin เข้าฟังก์ชันปฏิบัติงานประจำวันได้
Route::middleware(['auth', 'role:staff,admin,super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::post('products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
    Route::patch('products/{product}/quick-update', [ProductController::class, 'quickUpdate'])->name('products.quickUpdate');
    Route::delete('product-images/{image}', [ProductController::class, 'destroyImage'])->name('productImages.destroy');
    Route::patch('product-images/{image}/primary', [ProductController::class, 'setPrimaryImage'])->name('productImages.primary');
    Route::resource('products', ProductController::class)->except(['show']);
    Route::resource('categories', CategoryController::class)->except(['create', 'edit', 'show']);
    Route::resource('promotions', PromotionController::class)->except(['show']);
    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('exports', [ExportController::class, 'index'])->name('exports.index');
    Route::get('exports/products', [ExportController::class, 'products'])->name('exports.products');
    Route::get('exports/orders', [ExportController::class, 'orders'])->name('exports.orders');
    Route::get('exports/users', [ExportController::class, 'users'])->name('exports.users');
    Route::get('exports/inventory', [ExportController::class, 'inventory'])->name('exports.inventory');
    Route::get('social-login-status', [SocialLoginStatusController::class, 'index'])->name('social-login-status.index');

    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::patch('orders/bulk-update', [OrderController::class, 'bulkUpdate'])->name('orders.bulkUpdate');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::patch('orders/{order}', [OrderController::class, 'update'])->name('orders.update');

    Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/{payment}/slip', [PaymentController::class, 'slip'])->name('payments.slip');
    Route::post('payments/{payment}/approve', [PaymentController::class, 'approve'])->name('payments.approve');
    Route::post('payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');

    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::patch('inventory/bulk-update', [InventoryController::class, 'bulkUpdate'])->name('inventory.bulkUpdate');
    Route::patch('inventory/{inventory}', [InventoryController::class, 'update'])->name('inventory.update');
    Route::patch('shipping/{shipment}', [ShippingController::class, 'update'])->name('shipping.update');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
});

// Super Admin เท่านั้น: ตั้งค่าระบบ, ธีม, ข้อมูลร้านค้า, ผู้ใช้งาน/สิทธิ์
Route::middleware(['auth', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('company-settings', [CompanySettingsController::class, 'edit'])->name('company-settings.edit');
    Route::patch('company-settings', [CompanySettingsController::class, 'update'])->name('company-settings.update');
    Route::patch('payment-settings', [CompanySettingsController::class, 'updatePayment'])->name('payment-settings.update');
    Route::get('theme', [ThemeController::class, 'edit'])->name('theme.edit');
    Route::patch('theme', [ThemeController::class, 'update'])->name('theme.update');
    Route::post('theme/preset/{preset}', [ThemeController::class, 'preset'])->name('theme.preset');
    Route::post('theme/reset', [ThemeController::class, 'reset'])->name('theme.reset');

    Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggleStatus');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.resetPassword');
    Route::resource('users', UserController::class);
});

<?php

use App\Http\Controllers\AuthorController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\Campaigns\BlackFridayController;
use App\Http\Controllers\Campaigns\YaldaController;
use App\Http\Controllers\CartAddController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\Plans\CreditPlanIndexController;
use App\Http\Controllers\Plans\DarikWalletPlanController;
use App\Http\Controllers\Plans\DigipayLeasingController;
use App\Http\Controllers\Plans\HowToBuyController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentResultController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Representative\PaymentReceiptPdfController;
use App\Http\Controllers\Representative\ProformaPdfController;
use App\Http\Controllers\Representative\RepresentativeBranchRegisterController;
use App\Http\Controllers\Representative\RepresentativePaymentResultController;
use App\Http\Controllers\ShopMegaMenuController;
use App\Http\Controllers\ShopSearchSuggestController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Ops\DeployBuildController;
use App\Http\Controllers\Ops\DeployWebhookController;
use App\Http\Controllers\ThumbnailController;
use App\Support\PublicDiskFileMime;
use App\Support\StatelessPublicAsset;
use App\Livewire\Account\AccountDashboard;
use App\Livewire\Account\AddressManager;
use App\Livewire\Account\OrderList;
use App\Livewire\Account\OrderShow;
use App\Livewire\Account\PaymentList;
use App\Livewire\Account\ProfilePage;
use App\Livewire\Account\WishlistPage;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Cart\CartPage;
use App\Livewire\Checkout\CheckoutPage;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/up/build', DeployBuildController::class)->name('ops.deploy.build');

Route::post('/internal/deploy/webhook', DeployWebhookController::class)
    ->middleware('throttle:10,1')
    ->name('ops.deploy.webhook');

Route::get('/thumb/{section}/{path}', ThumbnailController::class)
    ->where('path', '.*')
    ->withoutMiddleware(StatelessPublicAsset::withoutMiddleware())
    ->name('shop.thumbnail');

Route::get('/data/{path}', function (string $path) {
    $path = ltrim($path, '/');

    if ($path === '' || str_contains($path, '..')) {
        abort(404);
    }

    $disk = Storage::disk('public');

    if (! $disk->exists($path)) {
        abort(404);
    }

    $absolute = $disk->path($path);
    $headers = StatelessPublicAsset::cacheHeaders();
    $mime = PublicDiskFileMime::forPath($path);

    if ($mime !== null) {
        $headers['Content-Type'] = $mime;
    }

    return response()->file($absolute, $headers);
})->where('path', '.*')
    ->withoutMiddleware(StatelessPublicAsset::withoutMiddleware())
    ->name('filesystem.public');

Route::get('/session/ping', fn () => response()->noContent()->header('Cache-Control', 'no-store'))
    ->middleware('throttle:30,1')
    ->name('session.ping');

Route::get('/catalog', function () {
    $path = public_path('catalog/index.html');

    if (! is_file($path)) {
        abort(404);
    }

    return response()->file($path, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'public, max-age=120',
    ]);
})->name('catalog.flipbook');

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::redirect('/blackfriday', '/blackfriday/', 301);
Route::get('/blackfriday/', BlackFridayController::class)->name('campaigns.blackfriday');

Route::get('/yalda', YaldaController::class)->name('campaigns.yalda');

Route::get('/shop/search/suggest', ShopSearchSuggestController::class)->name('shop.search.suggest');
Route::get('/shop/mega-menu', ShopMegaMenuController::class)->name('shop.mega-menu');

Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('/categories/{category}', [CategoryController::class, 'show'])
    ->where('category', '.+')
    ->name('categories.show');
Route::get('/brands/{brand:slug}', [BrandController::class, 'show'])->name('brands.show');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{post:slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/authors/{author:slug}', [AuthorController::class, 'show'])->name('authors.show');

Route::get('/product/{slug}', fn (string $slug) => redirect("/products/{$slug}", 301));

Route::get('/pages/{page:slug}', [PageController::class, 'show'])->name('pages.show');

Route::get('/plans', CreditPlanIndexController::class)->name('plans.index');

Route::redirect('/how-to-buy', '/how-to-buy/', 301);
Route::get('/how-to-buy/', HowToBuyController::class)->name('plans.how-to-buy');

Route::redirect('/plans/digipay-leasing', '/plans/digipay-leasing/', 301);
Route::get('/plans/digipay-leasing/', DigipayLeasingController::class)->name('plans.digipay-leasing');

Route::redirect('/plans/darik', '/plans/darik/', 301);
Route::get('/plans/darik/', DarikWalletPlanController::class)->name('plans.darik');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', function () {
    $lines = [
        'User-agent: *',
        'Disallow: /admin',
        'Disallow: /account',
        'Disallow: /checkout',
        'Disallow: /cart',
        'Disallow: /payment/',
        'Disallow: /login',
        'Disallow: /register',
        '',
        'Sitemap: '.url('/sitemap.xml'),
    ];

    return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->name('robots');

Route::post('/cart/add', CartAddController::class)->name('cart.add');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
});

Route::get('/cart', CartPage::class)->name('cart');
Route::get('/checkout', CheckoutPage::class)->name('checkout');
Route::match(['get', 'post'], '/payment/callback', [PaymentController::class, 'callback'])->name('payment.callback');
Route::match(['get', 'post'], '/payment/callback/tara', [PaymentController::class, 'taraCallback'])->name('payment.callback.tara');
Route::match(['get', 'post'], '/payment/callback/bajet', [PaymentController::class, 'bajetCallback'])->name('payment.callback.bajet');
Route::match(['get', 'post'], '/payment/callback/digipay', [PaymentController::class, 'digipayCallback'])->name('payment.callback.digipay');
Route::match(['get', 'post'], '/payment/callback/snapppay', [PaymentController::class, 'snapppayCallback'])->name('payment.callback.snapppay');
Route::match(['get', 'post'], '/payment/callback/parsian', [PaymentController::class, 'parsianCallback'])->name('payment.callback.parsian');
Route::match(['get', 'post'], '/payment/callback/pec', [PaymentController::class, 'parsianCallback'])->name('payment.callback.pec');
Route::match(['get', 'post'], '/payment/callback/sadad', [PaymentController::class, 'sadadCallback'])->name('payment.callback.sadad');
/** Alias برای پنل بانک ملی / سداد وقتی ReturnUrl به‌صورت `/payment/callback/bmi` ثبت شده */
Route::match(['get', 'post'], '/payment/callback/bmi', [PaymentController::class, 'sadadCallback'])->name('payment.callback.bmi');
Route::match(['get', 'post'], '/payment/callback/nopay', [PaymentController::class, 'nopayCallback'])->name('payment.callback.nopay');
Route::match(['get', 'post'], '/payment/callback/toopi', [PaymentController::class, 'nopayCallback'])->name('payment.callback.toopi');
Route::get('/payment/tara/{tracking}', [PaymentController::class, 'taraRedirect'])->name('payment.tara.redirect');
Route::middleware('auth')->group(function () {
    Route::get('/payment/darik/{tracking}', [PaymentController::class, 'darikOtp'])->name('payment.darik.otp');
    Route::post('/payment/darik/{tracking}/confirm', [PaymentController::class, 'darikConfirm'])->name('payment.darik.confirm');
    Route::post('/payment/darik/{tracking}/resend', [PaymentController::class, 'darikResendOtp'])->name('payment.darik.resend');
    Route::post('/payment/darik/{tracking}/cancel', [PaymentController::class, 'darikCancel'])->name('payment.darik.cancel');
    Route::get('/payment/beta/{tracking}', [PaymentController::class, 'betaOtp'])->name('payment.beta.otp');
    Route::post('/payment/beta/{tracking}/request-otp', [PaymentController::class, 'betaRequestOtp'])->name('payment.beta.request_otp');
    Route::post('/payment/beta/{tracking}/confirm', [PaymentController::class, 'betaConfirm'])->name('payment.beta.confirm');
    Route::post('/payment/beta/{tracking}/cancel', [PaymentController::class, 'betaCancel'])->name('payment.beta.cancel');
});
Route::get('/payment/result/{payment:tracking_code}', [PaymentResultController::class, 'show'])
    ->middleware('signed')
    ->name('payment.result');

Route::redirect('/client/branch/register', '/representative/branch/register/', 301);
Route::redirect('/client/branch/register/', '/representative/branch/register/', 301);
Route::redirect('/representative/branch/register', '/representative/branch/register/', 301);
Route::get('/representative/branch/register/', RepresentativeBranchRegisterController::class)
    ->name('representative.branch.register');

Route::get('/representative/payment/result/{payment:tracking_code}', [RepresentativePaymentResultController::class, 'show'])
    ->middleware('signed')
    ->name('representative.payment.result');

Route::get('/representative/payment/{payment:tracking_code}/receipt.pdf', PaymentReceiptPdfController::class)
    ->middleware('signed')
    ->name('representative.payment.receipt.pdf');

Route::middleware('auth')->get('/representative/proforma/{order}/pdf', ProformaPdfController::class)
    ->name('representative.proforma.pdf');

Route::middleware(['auth', 'signed', 'throttle:20,1'])
    ->get('/staff/impersonation/start/{user}', \App\Http\Controllers\Admin\StartAdminImpersonationController::class)
    ->name('admin.impersonation.start');

Route::middleware(['auth', 'throttle:20,1'])->post('/staff/impersonation/stop', \App\Http\Controllers\Admin\StopAdminImpersonationController::class)
    ->name('admin.impersonation.stop');

Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::get('/', AccountDashboard::class)->name('dashboard');
    Route::get('/orders', OrderList::class)->name('orders');
    Route::get('/orders/{order}', OrderShow::class)->name('orders.show');
    Route::get('/payments', PaymentList::class)->name('payments');
    Route::get('/profile', ProfilePage::class)->name('profile');
    Route::get('/addresses', AddressManager::class)->name('addresses');
    Route::get('/wishlist', WishlistPage::class)->name('wishlist');
});

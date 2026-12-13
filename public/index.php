<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Controllers\ApiController;
use App\Repositories\InvoiceRepository;
use App\Repositories\LocalProductRepository;
use App\Repositories\ProductRepository;
use App\Services\InvoiceService;

require dirname(__DIR__) . '/app/Core/Env.php';
Env::load(dirname(__DIR__) . '/.env');
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require $file;
});
$config = require dirname(__DIR__) . '/config/database.php';
$app = require dirname(__DIR__) . '/config/app.php';
date_default_timezone_set($app['timezone']);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = $app['base_path'];
if ($base !== '' && str_starts_with($uri, $base)) $uri = substr($uri, strlen($base));
$uri = '/' . trim($uri, '/');
if ($uri === '//') $uri = '/';

try {
    if (str_starts_with($uri, '/api/')) {
        $appDb = Database::connect($config['app']);
        $sourceDb = $uri === '/api/products' ? Database::connect($config['rahkaran']) : null;
        $controller = new ApiController(
            new ProductRepository($sourceDb ?? $appDb),
            new LocalProductRepository($appDb),
            new InvoiceRepository($appDb),
            new InvoiceService()
        );
        $controller->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $uri);
    }
} catch (Throwable $e) {
    http_response_code(500);
    if ($app['debug']) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $e;
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'خطا در اتصال یا پردازش درخواست. تنظیمات و گزارش سرور را بررسی کنید.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#102a43">
  <title>پیش‌فاکتور | PishFactor</title>
  <link rel="stylesheet" href="assets/vendor/izi-datepicker/izi-datepicker.css">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<header class="topbar">
  <div class="brand"><span class="brand-mark">PF</span><span><strong>پیش‌فاکتور</strong><small>مدیریت و صدور پیش‌فاکتور</small></span></div>
  <div class="topbar-actions"><span class="connection-state"><i></i> فضای کاری</span><button id="localProductButton" class="button button-quiet" type="button">ثبت کالای جدید</button><button id="settingsButton" class="button button-quiet" type="button"><span class="button-icon">⚙</span> تنظیمات فروشنده</button></div>
</header>
<main class="page-shell">
  <section class="page-intro"><div><p class="eyebrow">SALES WORKSPACE</p><h1>ساخت پیش‌فاکتور جدید</h1><p class="intro-copy">اطلاعات مشتری و اقلام را وارد کنید؛ پیش‌نمایش سند هم‌زمان به‌روزرسانی می‌شود.</p></div><div class="document-chip"><span class="chip-dot"></span> پیش‌نویس جدید</div></section>
  <section class="section-card invoice-search-card">
    <div class="section-heading"><div class="section-title-wrap"><span class="step-number">⌕</span><div><h2>جستجوی پیش‌فاکتورهای ثبت‌شده</h2><p>جستجو با شماره پیش‌فاکتور، نام مشتری یا تلفن</p></div></div></div>
    <div class="search-box"><span class="search-symbol">⌕</span><input id="invoiceSearch" type="search" placeholder="شماره پیش‌فاکتور، نام مشتری یا تلفن..." autocomplete="off"><span id="invoiceSearchStatus" class="search-status"></span></div>
    <div id="invoiceSearchResults" class="results" aria-live="polite"></div>
    <button type="button" id="newInvoice" class="button button-outline new-invoice-button">ایجاد پیش‌فاکتور جدید</button>
  </section>
  <div class="workspace">
    <div class="editor-column">
      <section class="section-card">
        <div class="section-heading"><div class="section-title-wrap"><span class="step-number">۱</span><div><h2>اطلاعات مشتری</h2><p>مشخصات گیرنده پیش‌فاکتور</p></div></div></div>
        <div class="form-grid">
          <label class="field"><span>نام مشتری</span><input id="customerName" type="text" placeholder="نام شخص یا شرکت"></label>
          <label class="field"><span>شناسه ملی / اقتصادی</span><input id="customerNationalId" type="text" placeholder="شناسه مشتری"></label>
          <label class="field"><span>تلفن تماس</span><input id="customerPhone" type="tel" placeholder="شماره تماس"></label>
          <label class="field date-field"><span>تاریخ پیش‌فاکتور <b>شمسی</b></span><input id="invoiceDate" type="text" inputmode="none" autocomplete="off" placeholder="انتخاب تاریخ شمسی" aria-label="تاریخ پیش‌فاکتور شمسی"></label>
          <label class="field field-wide"><span>نشانی</span><textarea id="customerAddress" rows="2" placeholder="نشانی کامل مشتری"></textarea></label>
        </div>
      </section>
      <section class="section-card">
        <div class="section-heading"><div class="section-title-wrap"><span class="step-number">۲</span><div><h2>افزودن کالا</h2><p>جستجو در کالاهای ثبت‌شده و اطلاعات راهکاران</p></div></div><span class="source-tag">راهکاران + محلی</span></div>
        <div class="search-box"><span class="search-symbol">⌕</span><input id="productSearch" type="search" placeholder="جستجو با نام یا کد کالا..." autocomplete="off"><span id="searchStatus" class="search-status"></span></div>
        <div id="searchResults" class="results" aria-live="polite"></div>
      </section>
      <section class="section-card items-card">
        <div class="section-heading"><div class="section-title-wrap"><span class="step-number">۳</span><div><h2>اقلام پیش‌فاکتور</h2><p>تعداد و قیمت هر قلم را بررسی یا اصلاح کنید</p></div></div><span id="itemCount" class="count-tag">۰ قلم</span></div>
        <div class="table-wrap"><table class="items-table"><thead><tr><th>کد کالا</th><th>شرح کالا</th><th>موجودی</th><th>تعداد</th><th>واحد</th><th>قیمت واحد</th><th>جمع</th><th></th></tr></thead><tbody id="invoiceItems"><tr><td colspan="8" class="empty-row">هنوز کالایی اضافه نشده است.</td></tr></tbody></table></div>
        <div class="calculation-grid">
          <label class="field compact-field"><span>تخفیف (ریال)</span><input id="discountAmount" type="number" min="0" step="0.01" value="0"></label>
          <label class="field compact-field"><span>مالیات و ارزش افزوده (%)</span><input id="taxRate" type="number" min="0" max="100" step="0.01" value="0"></label>
          <div class="mini-total"><span>جمع کالاها</span><strong id="subtotal">۰</strong></div><div class="mini-total"><span>مالیات</span><strong id="taxAmount">۰</strong></div><div class="mini-total final-mini-total"><span>مبلغ نهایی</span><strong id="totalAmount">۰</strong></div>
        </div>
        <label class="field notes-field"><span>توضیحات تکمیلی</span><textarea id="notes" rows="2" placeholder="شرایط فروش، زمان تحویل یا توضیحات دیگر..."></textarea></label>
        <div class="form-actions"><button id="saveInvoice" class="button button-primary" type="button"><span>✓</span> ثبت پیش‌فاکتور</button><button id="printInvoice" class="button button-outline" type="button"><span>⎙</span> چاپ پیش‌نمایش</button><p id="message" role="status" aria-live="polite"></p></div>
      </section>
    </div>
    <aside class="preview-column">
      <div class="preview-heading"><div><span class="preview-kicker">LIVE PREVIEW</span><h2>پیش‌نمایش سند</h2></div><span class="live-indicator"><i></i> زنده</span></div>
      <article id="invoicePreview" class="invoice-paper">
        <div class="paper-topline"></div>
        <header class="paper-header"><div class="paper-brand"><div class="paper-logo" id="previewLogo">PF</div><div><strong id="previewCompanyName">نام شرکت شما</strong><span id="previewCompanyMeta">مشخصات فروشنده</span><span id="previewCompanyAddress"></span></div></div><div class="paper-title"><span>SALES DOCUMENT</span><h2>پیش‌فاکتور</h2><small>PROFORMA INVOICE</small></div></header>
        <div class="paper-rule"></div>
        <div class="paper-meta"><div><span>تاریخ صدور</span><strong id="previewDate">—</strong></div><div><span>شماره سند</span><strong id="previewInvoiceNumber">پیش‌نویس</strong></div></div>
        <section class="paper-customer"><div class="paper-section-label">مشخصات خریدار</div><h3 id="previewCustomerName">نام مشتری</h3><div class="customer-meta"><span id="previewCustomerNationalId">شناسه: —</span><span id="previewCustomerPhone">تلفن: —</span></div><p id="previewCustomerAddress">نشانی مشتری در این قسمت نمایش داده می‌شود.</p></section>
        <div class="paper-items-wrap"><table class="paper-items-table"><thead><tr><th>#</th><th>شرح کالا</th><th>تعداد</th><th>قیمت واحد</th><th>مبلغ کل</th></tr></thead><tbody id="previewItems"><tr><td colspan="5" class="paper-empty">اقلام انتخاب‌شده در این قسمت نمایش داده می‌شوند.</td></tr></tbody></table></div>
        <section class="paper-totals"><div><span>جمع کالاها</span><strong id="previewSubtotal">۰</strong></div><div><span>تخفیف</span><strong id="previewDiscount">۰</strong></div><div><span>مالیات و ارزش افزوده</span><strong id="previewTax">۰</strong></div><div class="paper-grand-total"><span>مبلغ قابل پرداخت</span><strong id="previewTotal">۰ <small>ریال</small></strong></div></section>
        <section class="paper-notes" id="previewNotesWrap" hidden><span>توضیحات</span><p id="previewNotes">—</p></section>
        <footer class="paper-footer"><div><strong id="previewFooterCompany">نام شرکت شما</strong><span id="previewFooterPhone">تلفن: —</span></div><small>این سند پیش‌فاکتور بوده و فاکتور فروش محسوب نمی‌شود.</small></footer>
      </article>
      <p class="preview-hint">نمایش سند برای بررسی قبل از ثبت و چاپ است.</p>
    </aside>
  </div>
</main>
<dialog id="settingsDialog" class="settings-dialog">
  <form method="dialog" id="settingsForm">
    <div class="dialog-heading"><div><span class="preview-kicker">COMPANY PROFILE</span><h2>تنظیمات فروشنده</h2></div><button type="button" id="closeSettings" class="dialog-close" aria-label="بستن">×</button></div>
    <label class="field"><span>نام شرکت</span><input name="company_name" placeholder="نام کامل شرکت"></label>
    <div class="form-grid"><label class="field"><span>کد اقتصادی</span><input name="economic_code"></label><label class="field"><span>شناسه ملی</span><input name="national_id"></label><label class="field"><span>شماره ثبت</span><input name="registration_number"></label><label class="field"><span>تلفن</span><input name="phone"></label></div>
    <label class="field"><span>نشانی</span><textarea name="address" rows="2"></textarea></label>
    <label class="field"><span>مسیر لوگو (اختیاری)</span><input name="logo_path" placeholder="assets/images/logo.png"></label>
    <p id="settingsMessage" role="status" aria-live="polite"></p>
    <div class="dialog-actions"><button type="button" id="saveSettings" class="button button-primary">ذخیره تنظیمات</button><button type="button" id="cancelSettings" class="button button-outline">انصراف</button></div>
  </form>
</dialog>
<dialog id="localProductDialog" class="settings-dialog">
  <form method="dialog" id="localProductForm">
    <div class="dialog-heading"><div><span class="preview-kicker">LOCAL PRODUCT</span><h2>ثبت کالای جدید</h2></div><button type="button" id="closeLocalProduct" class="dialog-close" aria-label="بستن">×</button></div>
    <label class="field"><span>جستجوی کالای ثبت‌شده برای اصلاح قیمت</span><input id="localProductSearch" type="search" autocomplete="off" placeholder="کد یا نام کالا..."></label>
    <div id="localProductSearchResults" class="results" aria-live="polite"></div>
    <label class="field"><span>کد کالا</span><input name="product_code" required maxlength="80"></label>
    <label class="field"><span>نام کالا</span><input name="product_name" required maxlength="300"></label>
    <label class="field"><span>قیمت واحد (ریال)</span><input name="unit_price" type="number" min="0" step="0.01" required></label>
    <label class="field date-field"><span>تاریخ ثبت <b>شمسی</b></span><input id="localProductRegistrationDate" name="registration_date" type="text" inputmode="none" autocomplete="off" placeholder="انتخاب تاریخ شمسی" aria-label="تاریخ ثبت شمسی" required></label>
    <div class="dialog-actions"><button type="button" id="saveLocalProduct" class="button button-primary">ذخیره کالا</button><button type="button" id="cancelLocalProduct" class="button button-outline">انصراف</button></div>
    <p id="localProductMessage" role="status" aria-live="polite"></p>
  </form>
</dialog>
<script>window.APP_BASE_PATH = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="assets/vendor/izi-datepicker/izi-datepicker.min.js" defer></script>
<script src="assets/js/app.js" defer></script>
</body></html>

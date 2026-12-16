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
        if ($uri === '/api/products') {
            $sourceDb = Database::connect($config['rahkaran']);
            $appDb = null;
            try {
                $appDb = Database::connect($config['app']);
            } catch (Throwable $e) {
                error_log('PishFactor local product database unavailable: ' . $e->getMessage());
            }
            $controller = new ApiController(
                new ProductRepository($sourceDb),
                $appDb ? new LocalProductRepository($appDb) : null,
                null,
                new InvoiceService()
            );
        } else {
            $appDb = Database::connect($config['app']);
            $controller = new ApiController(
                new ProductRepository($appDb),
                new LocalProductRepository($appDb),
                new InvoiceRepository($appDb),
                new InvoiceService()
            );
        }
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
  <title>سامانه پیش‌فاکتور</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<header class="topbar"><h1>سامانه پیش‌فاکتور</h1><div class="topbar-actions"><button id="invoiceSearchButton" class="secondary" type="button">جستجوی پیش‌فاکتور</button><button id="localProductButton" class="secondary" type="button">ثبت کالای جدید</button><button id="settingsButton" class="secondary" type="button">تنظیمات فروشنده</button></div></header>
<main class="container">
  <div class="workspace">
    <div class="editor-column">
      <section class="panel form-panel">
        <div class="section-heading"><span class="step-number">۱</span><div><h2>اطلاعات مشتری</h2><p>مشخصات گیرنده پیش‌فاکتور</p></div></div>
        <div class="grid">
          <label>نام مشتری<input id="customerName" type="text" autocomplete="organization" placeholder="نام شخص یا شرکت"></label>
          <label>شناسه ملی / اقتصادی<input id="customerNationalId" type="text" inputmode="numeric" placeholder="شناسه مشتری"></label>
          <label>تلفن<input id="customerPhone" type="tel" autocomplete="tel" placeholder="شماره تماس"></label>
          <label>تاریخ پیش‌فاکتور<div class="jalali-date"><input id="invoiceDateDisplay" data-calendar="invoiceDate" type="text" readonly placeholder="انتخاب تاریخ شمسی"><input id="invoiceDate" type="hidden"><button type="button" class="calendar-trigger" data-calendar="invoiceDate" aria-label="انتخاب تاریخ پیش‌فاکتور">تقویم</button></div></label>
          <label class="wide">نشانی<textarea id="customerAddress" rows="2" placeholder="نشانی کامل مشتری"></textarea></label>
        </div>
      </section>
      <section class="panel form-panel">
        <div class="section-heading"><span class="step-number">۲</span><div><h2>افزودن کالا</h2><p>جستجو در کالاهای ثبت‌شده و اطلاعات راهکاران</p></div></div>
        <div class="searchline"><input id="productSearch" type="search" placeholder="جستجو بر اساس کد یا نام کالا (حداقل ۲ حرف)" autocomplete="off"><span id="searchStatus" aria-live="polite"></span></div>
        <div id="searchResults" class="results"></div>
      </section>
      <section class="panel form-panel">
        <div class="section-heading"><span class="step-number">۳</span><div><h2>اقلام پیش‌فاکتور</h2><p>تعداد و قیمت هر ردیف را ویرایش کنید</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>کد</th><th>شرح کالا</th><th>موجودی</th><th>تعداد</th><th>واحد</th><th>قیمت واحد</th><th>جمع</th><th></th></tr></thead><tbody id="invoiceItems"><tr><td colspan="8" class="muted">هنوز کالایی اضافه نشده است.</td></tr></tbody></table></div>
        <div class="totals">
          <label>تخفیف (ریال)<input id="discountAmount" type="number" min="0" step="0.01" value="0"></label>
          <label>مالیات و ارزش افزوده (%)<input id="taxRate" type="number" min="0" max="100" step="0.01" value="0"></label>
          <label>کرایه حمل (ریال)<input id="freightAmount" type="number" min="0" step="0.01" value="0"></label>
          <div class="total-chip">جمع کالاها<strong id="subtotal">۰</strong></div>
          <div class="total-chip">مالیات<strong id="taxAmount">۰</strong></div>
          <div class="total-chip">کرایه حمل<strong id="freightDisplay">۰</strong></div>
          <div class="total-chip grand-total">مبلغ نهایی<strong id="totalAmount">۰</strong></div>
        </div>
        <label class="notes">توضیحات<textarea id="notes" rows="2" placeholder="شرایط پرداخت، اعتبار پیش‌فاکتور و توضیحات تکمیلی"></textarea></label>
        <div class="actions"><button id="saveInvoice" type="button">ثبت پیش‌فاکتور</button><button id="printInvoice" class="secondary" type="button">چاپ پیش‌فاکتور</button></div>
        <p id="message" role="status" aria-live="polite"></p>
      </section>
    </div>
    <aside class="preview-column">
      <section class="preview-panel">
        <div class="preview-toolbar"><div><span class="live-indicator"></span><strong>پیش‌نمایش زنده</strong><small>تغییرات فرم بلافاصله نمایش داده می‌شود</small></div><span class="preview-tag">A4</span></div>
        <article id="invoicePreview" class="invoice-paper" aria-label="پیش‌نمایش پیش‌فاکتور">
          <header class="paper-header"><div><h2>پیش‌فاکتور</h2><p>PROFORMA INVOICE</p></div><div class="paper-brand"><img id="previewSellerLogo" class="seller-logo" alt="لوگوی فروشنده" hidden><strong id="previewSellerName">نام فروشنده</strong><span>شماره: <b id="previewInvoiceNumber">ـــــــ</b></span><span id="previewDate">تاریخ: ــــــــ</span></div></header>
          <div id="previewSellerDetails" class="paper-seller"></div>
          <section class="paper-customer"><h3>مشخصات خریدار</h3><div class="paper-customer-grid"><span>نام مشتری</span><strong id="previewCustomerName">—</strong><span>شناسه ملی / اقتصادی</span><strong id="previewCustomerId">—</strong><span>تلفن</span><strong id="previewCustomerPhone">—</strong><span>نشانی</span><strong id="previewCustomerAddress">—</strong></div></section>
          <table class="paper-table"><thead><tr><th>ردیف</th><th>شرح کالا</th><th>تعداد</th><th>واحد</th><th>قیمت واحد</th><th>مبلغ کل</th></tr></thead><tbody id="previewItems"><tr><td colspan="6" class="paper-empty">اقلام پیش‌فاکتور پس از افزودن کالا نمایش داده می‌شوند.</td></tr></tbody></table>
          <div class="paper-bottom"><div class="paper-notes"><strong>توضیحات</strong><p id="previewNotes">—</p></div><div class="paper-totals"><div><span>جمع کالاها</span><strong id="previewSubtotal">۰</strong></div><div><span>تخفیف</span><strong id="previewDiscount">۰</strong></div><div><span>مالیات</span><strong id="previewTax">۰</strong></div><div><span>کرایه حمل</span><strong id="previewFreight">۰</strong></div><div class="paper-grand-total"><span>مبلغ نهایی</span><strong id="previewTotal">۰</strong></div></div></div>
          <footer class="paper-footer"><span>این سند پیش‌فاکتور است و فاکتور فروش محسوب نمی‌شود.</span><span>مهر و امضای فروشنده</span></footer>
        </article>
      </section>
    </aside>
  </div>
</main>
<dialog id="settingsDialog">
  <form method="dialog" id="settingsForm">
    <h2>تنظیمات فروشنده</h2>
    <label>نام شرکت<input name="company_name"></label>
    <label>کد اقتصادی<input name="economic_code"></label>
    <label>شناسه ملی<input name="national_id"></label>
    <label>شماره ثبت<input name="registration_number"></label>
    <label>تلفن<input name="phone"></label>
    <label>نشانی<textarea name="address"></textarea></label>
    <label>مسیر لوگو (اختیاری)<input name="logo_path" placeholder="assets/images/logo.png"></label>
    <label class="checkbox-label"><input type="checkbox" name="show_seller_details" checked> نمایش مشخصات فروشنده در پیش‌فاکتور</label>
    <div class="actions"><button type="button" id="saveSettings">ذخیره تنظیمات</button><button value="cancel" class="secondary">بستن</button></div>
  </form>
</dialog>
<dialog id="localProductDialog">
  <form method="dialog" id="localProductForm">
    <h2>ثبت کالای جدید</h2>
    <label>جستجوی کالای ثبت‌شده برای اصلاح قیمت<input id="localProductSearch" type="search" autocomplete="off" placeholder="کد یا نام کالا"></label>
    <div id="localProductSearchResults" class="results" aria-live="polite"></div>
    <label>کد کالا<input name="product_code" required maxlength="80"></label>
    <label>نام کالا<input name="product_name" required maxlength="300"></label>
    <label>قیمت واحد (ریال)<input name="unit_price" type="number" min="0" step="0.01" required></label>
    <label>تاریخ ثبت قیمت<div class="jalali-date"><input id="registrationDateDisplay" data-calendar="registration_date" type="text" readonly placeholder="انتخاب تاریخ شمسی"><input name="registration_date" id="registration_date" type="hidden" required><button type="button" class="calendar-trigger" data-calendar="registration_date" aria-label="انتخاب تاریخ ثبت قیمت">تقویم</button></div></label>
    <div class="actions"><button type="button" id="saveLocalProduct">ذخیره کالا</button><button type="button" id="cancelLocalProduct" class="secondary">انصراف</button></div>
    <p id="localProductMessage" role="status"></p>
  </form>
</dialog>
<dialog id="invoiceSearchDialog">
  <form method="dialog" id="invoiceSearchForm">
    <h2>جستجوی پیش‌فاکتورهای ثبت‌شده</h2>
    <label>شماره، نام مشتری یا تلفن<input id="invoiceLookupSearch" type="search" autocomplete="off" placeholder="عبارت جستجو را وارد کنید"></label>
    <div id="invoiceSearchResults" class="results" aria-live="polite"></div>
    <div class="actions"><button type="button" class="secondary" id="closeInvoiceSearch">بستن</button></div>
  </form>
</dialog>
<div id="jalaliCalendar" class="jalali-calendar" hidden role="dialog" aria-label="تقویم شمسی">
  <div class="calendar-header"><button type="button" data-calendar-nav="-1" aria-label="ماه قبل">‹</button><strong id="calendarMonthLabel"></strong><button type="button" data-calendar-nav="1" aria-label="ماه بعد">›</button></div>
  <div class="calendar-weekdays"><span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span>ج</span></div>
  <div id="calendarDays" class="calendar-days"></div>
</div>
<script>window.APP_BASE_PATH = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="assets/js/app.js" defer></script>
</body></html>

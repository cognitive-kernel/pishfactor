<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\InvoiceRepository;
use App\Repositories\LocalProductRepository;
use App\Repositories\ProductRepository;
use App\Services\InvoiceService;
use InvalidArgumentException;
use JsonException;
use Throwable;

final class ApiController
{
    public function __construct(
        private ProductRepository $products,
        private ?LocalProductRepository $localProducts,
        private ?InvoiceRepository $invoices,
        private InvoiceService $service
    ) {}

    public function dispatch(string $method, string $path): never
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            if ($method === 'GET' && $path === '/api/products') {
                $term = trim((string)($_GET['q'] ?? ''));
                if (mb_strlen($term) < 2) $this->respond(['items' => []]);
                $rahkaranItems = $this->products->search($term);
                foreach ($rahkaranItems as &$item) $item['Source'] = 'Rahkaran';
                unset($item);
                $localItems = $this->localProducts?->search($term) ?? [];
                $latestByCode = [];
                foreach (array_merge($localItems, $rahkaranItems) as $item) {
                    $code = trim((string)($item['ProductCode'] ?? ''));
                    if ($code === '') continue;
                    $key = mb_strtolower($code);
                    $current = $latestByCode[$key] ?? null;
                    $candidateDate = (string)($item['SortDate'] ?? '');
                    $currentDate = (string)($current['SortDate'] ?? '');
                    if ($current === null || strcmp($candidateDate, $currentDate) > 0) $latestByCode[$key] = $item;
                }
                $items = array_values($latestByCode);
                foreach ($items as &$item) unset($item['SortDate']);
                unset($item);
                $this->respond(['items' => $items]);
            }
            if ($method === 'GET' && $path === '/api/local-products') {
                $term = trim((string)($_GET['q'] ?? ''));
                if ($term === '') $this->respond(['items' => []]);
                if ($this->localProducts === null) throw new \\RuntimeException('اتصال دیتابیس کالاهای محلی برقرار نیست.');
                $this->respond(['items' => $this->localProducts->search($term)]);
            }
            if ($method === 'POST' && $path === '/api/local-products') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                if ($this->localProducts === null) throw new \\RuntimeException('اتصال دیتابیس کالاهای محلی برقرار نیست.');
                $id = $this->localProducts->create(is_array($input) ? $input : []);
                $this->respond(['success' => true, 'product_id' => $id], 201);
            }
            if ($method === 'GET' && $path === '/api/invoices') {
                $term = trim((string)($_GET['q'] ?? ''));
                $items = ($this->invoices ?? throw new \RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->search($term);
                $this->respond(['items' => $items]);
            }
            if ($method === 'GET' && preg_match('#^/api/invoices/(\\d+)$#', $path, $match)) {
                $invoice = ($this->invoices ?? throw new \RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->find((int)$match[1]);
                if ($invoice === null) $this->respond(['error' => 'پیش‌فاکتور پیدا نشد.'], 404);
                if (($invoice['InvoiceDate'] ?? null) instanceof \DateTimeInterface) {
                    $invoice['InvoiceDate'] = $invoice['InvoiceDate']->format('Y-m-d');
                }
                $this->respond(['invoice' => $invoice]);
            }
            if ($method === 'POST' && $path === '/api/invoices') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                [$invoice, $items] = $this->service->validateAndCalculate($input);
                $id = ($this->invoices ?? throw new \RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->create($invoice, $items);
                $this->respond(['success' => true, 'invoice_id' => $id, 'invoice_number' => 'PF-' . str_pad((string)$id, 8, '0', STR_PAD_LEFT)], 201);
            }
            if ($method === 'GET' && $path === '/api/settings') {
                $this->respond(['settings' => ($this->invoices ?? throw new \RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->getSettings()]);
            }
            if ($method === 'POST' && $path === '/api/settings') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                ($this->invoices ?? throw new \RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->saveSettings([
                    'company_name' => trim((string)($input['company_name'] ?? '')),
                    'economic_code' => trim((string)($input['economic_code'] ?? '')),
                    'national_id' => trim((string)($input['national_id'] ?? '')),
                    'registration_number' => trim((string)($input['registration_number'] ?? '')),
                    'phone' => trim((string)($input['phone'] ?? '')),
                    'address' => trim((string)($input['address'] ?? '')),
                    'logo_path' => trim((string)($input['logo_path'] ?? '')),
                    'show_seller_details' => !empty($input['show_seller_details']) ? 1 : 0,
                ]);
                $this->respond(['success' => true]);
            }
            $this->respond(['error' => 'مسیر درخواست پیدا نشد.'], 404);
        } catch (JsonException $e) {
            $this->respond(['error' => 'ساختار اطلاعات ارسالی معتبر نیست.'], 400);
        } catch (InvalidArgumentException $e) {
            $this->respond(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log((string)$e);
            $this->respond(['error' => 'خطای داخلی سرور رخ داد. جزئیات در گزارش سرور ثبت شده است.'], 500);
        }
    }

    private function respond(array $data, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

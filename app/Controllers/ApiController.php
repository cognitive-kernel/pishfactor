<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\InvoiceRepository;
use App\Repositories\LocalProductRepository;
use App\Repositories\ProductRepository;
use App\Services\InvoiceService;
use RuntimeException;
use DateTimeInterface;
use Throwable;

final class ApiController
{
    public function __construct(
        private ProductRepository $products,
        private LocalProductRepository $localProducts,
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
                $localItems = $this->localProducts->search($term);
                $latestByCode = [];
                foreach (array_merge($localItems, $rahkaranItems) as $item) {
                    $code = trim((string)($item['ProductCode'] ?? ''));
                    if ($code === '') continue;
                    $key = mb_strtolower($code);
                    $current = $latestByCode[$key] ?? null;
                    $candidateDate = (string)($item['SortDate'] ?? '');
                    $currentDate = (string)($current['SortDate'] ?? '');
                    if ($current === null || strcmp($candidateDate, $currentDate) > 0) {
                        $latestByCode[$key] = $item;
                    }
                }
                $items = array_values($latestByCode);
                foreach ($items as &$item) unset($item['SortDate']);
                unset($item);
                $this->respond(['items' => $items]);
            }

            if ($method === 'GET' && $path === '/api/local-products') {
                $term = trim((string)($_GET['q'] ?? ''));
                if (mb_strlen($term) < 1) $this->respond(['items' => []]);
                $this->respond(['items' => $this->localProducts->search($term)]);
            }

            if ($method === 'POST' && $path === '/api/local-products') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                $id = $this->localProducts->create(is_array($input) ? $input : []);
                $this->respond(['success' => true, 'product_id' => $id], 201);
            }

            $repository = $this->invoices ?? null;
            if ($method === 'POST' && $path === '/api/invoices') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                [$invoice, $items] = $this->service->validateAndCalculate($input);
                $repository ?? throw new RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.');
                $seller = $repository->getSettings() ?? [];
                $invoice += [
                    'seller_company_name' => (string)($seller['CompanyName'] ?? ''),
                    'seller_economic_code' => (string)($seller['EconomicCode'] ?? ''),
                    'seller_national_id' => (string)($seller['NationalId'] ?? ''),
                    'seller_registration_number' => (string)($seller['RegistrationNumber'] ?? ''),
                    'seller_phone' => (string)($seller['Phone'] ?? ''),
                    'seller_address' => (string)($seller['Address'] ?? ''),
                    'seller_logo_path' => (string)($seller['LogoPath'] ?? ''),
                ];
                $id = $repository->create($invoice, $items);
                $this->respond(['success' => true, 'invoice_id' => $id, 'invoice_number' => 'PF-' . str_pad((string)$id, 8, '0', STR_PAD_LEFT)], 201);
            }

            if ($method === 'GET' && $path === '/api/invoices') {
                $term = trim((string)($_GET['q'] ?? ''));
                if ($term === '') $this->respond(['items' => []]);
                $repository ?? throw new RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.');
                $this->respond(['items' => $repository->search($term)]);
            }

            if ($method === 'GET' && preg_match('#^/api/invoices/(\d+)$#', $path, $matches)) {
                $repository ?? throw new RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.');
                $invoice = $repository->find((int)$matches[1]);
                if (!$invoice) $this->respond(['error' => 'پیش‌فاکتور پیدا نشد.'], 404);
                if (($invoice['InvoiceDate'] ?? null) instanceof DateTimeInterface) {
                    $invoice['InvoiceDate'] = $invoice['InvoiceDate']->format('Y-m-d');
                }
                $this->respond(['invoice' => $invoice]);
            }

            if ($method === 'GET' && $path === '/api/settings') {
                $repository ?? throw new RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.');
                $settings = $repository->getSettings() ?? [];
                $this->respond(['settings' => [
                    'company_name' => $settings['CompanyName'] ?? '',
                    'economic_code' => $settings['EconomicCode'] ?? '',
                    'national_id' => $settings['NationalId'] ?? '',
                    'registration_number' => $settings['RegistrationNumber'] ?? '',
                    'phone' => $settings['Phone'] ?? '',
                    'address' => $settings['Address'] ?? '',
                    'logo_path' => $settings['LogoPath'] ?? '',
                ]]);
            }

            if ($method === 'POST' && $path === '/api/settings') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                $repository ?? throw new RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.');
                $repository->saveSettings([
                    'company_name' => trim((string)($input['company_name'] ?? '')),
                    'economic_code' => trim((string)($input['economic_code'] ?? '')),
                    'national_id' => trim((string)($input['national_id'] ?? '')),
                    'registration_number' => trim((string)($input['registration_number'] ?? '')),
                    'phone' => trim((string)($input['phone'] ?? '')),
                    'address' => trim((string)($input['address'] ?? '')),
                    'logo_path' => trim((string)($input['logo_path'] ?? '')),
                ]);
                $this->respond(['success' => true]);
            }

            $this->respond(['error' => 'مسیر درخواست پیدا نشد.'], 404);
        } catch (Throwable $e) {
            http_response_code(400);
            $this->respond(['error' => $e->getMessage()]);
        }
    }

    private function respond(array $data, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

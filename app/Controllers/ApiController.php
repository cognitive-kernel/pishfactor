<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\InvoiceRepository;
use App\Repositories\ProductRepository;
use App\Services\InvoiceService;
use Throwable;

final class ApiController
{
    public function __construct(
        private ProductRepository $products,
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
                $this->respond(['items' => $this->products->search($term)]);
            }
            if ($method === 'POST' && $path === '/api/invoices') {
                $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
                [$invoice, $items] = $this->service->validateAndCalculate($input);
                $id = ($this->invoices ?? throw new \RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->create($invoice, $items);
                $this->respond(['success' => true, 'invoice_id' => $id], 201);
            }
            if ($method === 'GET' && $path === '/api/invoices') {
                $term = trim((string)($_GET['q'] ?? ''));
                if ($term === '') $this->respond(['items' => []]);
                $this->respond(['items' => ($this->invoices ?? throw new \\RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->search($term)]);
            }
            if ($method === 'GET' && preg_match('#^/api/invoices/(\\d+)$#', $path, $matches)) {
                $invoice = ($this->invoices ?? throw new \\RuntimeException('اتصال دیتابیس پیش‌فاکتور برقرار نیست.'))->find((int)$matches[1]);
                if (!$invoice) $this->respond(['error' => 'پیش‌فاکتور پیدا نشد.'], 404);
                if (($invoice['InvoiceDate'] ?? null) instanceof \\DateTimeInterface) {
                    $invoice['InvoiceDate'] = $invoice['InvoiceDate']->format('Y-m-d');
                }
                $this->respond(['invoice' => $invoice]);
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

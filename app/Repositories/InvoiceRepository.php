<?php
declare(strict_types=1);

namespace App\Repositories;

use RuntimeException;
use Throwable;

final class InvoiceRepository
{
    /** @param resource $db */
    public function __construct(private $db) {}

    public function create(array $invoice, array $items): int
    {
        if (!sqlsrv_begin_transaction($this->db)) {
            throw new RuntimeException($this->sqlsrvError('شروع تراکنش ثبت پیش‌فاکتور ناموفق بود.'));
        }

        try {
            $sql = 'INSERT INTO dbo.Invoices (InvoiceNumber, InvoiceDate, CustomerName, CustomerNationalId, CustomerPhone, CustomerAddress, Notes, Subtotal, DiscountAmount, TaxRate, TaxAmount, TotalAmount, CreatedAt) OUTPUT INSERTED.InvoiceId VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, SYSDATETIME())';
            $params = [
                $invoice['invoice_number'], $invoice['invoice_date'], $invoice['customer_name'],
                $invoice['customer_national_id'], $invoice['customer_phone'], $invoice['customer_address'],
                $invoice['notes'], $invoice['subtotal'], $invoice['discount_amount'],
                $invoice['tax_rate'], $invoice['tax_amount'], $invoice['total_amount'],
            ];
            $stmt = sqlsrv_query($this->db, $sql, $params);
            if ($stmt === false) {
                throw new RuntimeException($this->sqlsrvError('ثبت سربرگ پیش‌فاکتور ناموفق بود.'));
            }

            $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
            sqlsrv_free_stmt($stmt);
            $id = (int)($row['InvoiceId'] ?? 0);
            if ($id <= 0) {
                throw new RuntimeException('شناسه پیش‌فاکتور از دیتابیس دریافت نشد.');
            }

            $itemSql = 'INSERT INTO dbo.InvoiceItems (InvoiceId, ProductCode, ProductName, Unit, Quantity, UnitPrice, LineTotal) VALUES (?, ?, ?, ?, ?, ?, ?)';
            foreach ($items as $item) {
                $itemParams = [
                    $id, $item['product_code'], $item['product_name'], $item['unit'],
                    $item['quantity'], $item['unit_price'], $item['line_total'],
                ];
                $itemStmt = sqlsrv_query($this->db, $itemSql, $itemParams);
                if ($itemStmt === false) {
                    throw new RuntimeException($this->sqlsrvError('ثبت یکی از اقلام پیش‌فاکتور ناموفق بود.'));
                }
                sqlsrv_free_stmt($itemStmt);
            }

            if (!sqlsrv_commit($this->db)) {
                throw new RuntimeException($this->sqlsrvError('تأیید تراکنش ثبت پیش‌فاکتور ناموفق بود.'));
            }

            return $id;
        } catch (Throwable $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    public function find(int $id): ?array
    {
        $stmt = sqlsrv_query($this->db, 'SELECT * FROM dbo.Invoices WHERE InvoiceId = ?', [$id]);
        if ($stmt === false) {
            throw new RuntimeException($this->sqlsrvError('دریافت پیش‌فاکتور ناموفق بود.'));
        }
        $invoice = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) ?: null;
        sqlsrv_free_stmt($stmt);
        if (!$invoice) {
            return null;
        }

        $items = sqlsrv_query($this->db, 'SELECT * FROM dbo.InvoiceItems WHERE InvoiceId = ? ORDER BY InvoiceItemId', [$id]);
        if ($items === false) {
            throw new RuntimeException($this->sqlsrvError('دریافت اقلام پیش‌فاکتور ناموفق بود.'));
        }
        $invoice['items'] = [];
        while ($item = sqlsrv_fetch_array($items, SQLSRV_FETCH_ASSOC)) {
            $invoice['items'][] = $item;
        }
        sqlsrv_free_stmt($items);

        return $invoice;
    }

    public function getSettings(): ?array
    {
        $stmt = sqlsrv_query($this->db, 'SELECT TOP (1) * FROM dbo.CompanySettings ORDER BY CompanySettingId');
        if ($stmt === false) {
            throw new RuntimeException($this->sqlsrvError('دریافت تنظیمات فروشنده ناموفق بود.'));
        }
        $settings = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) ?: null;
        sqlsrv_free_stmt($stmt);
        return $settings;
    }

    public function saveSettings(array $data): void
    {
        $sql = 'MERGE dbo.CompanySettings AS target
        USING (SELECT CAST(1 AS int) AS CompanySettingId) AS source
        ON target.CompanySettingId = source.CompanySettingId
        WHEN MATCHED THEN UPDATE SET CompanyName=?, EconomicCode=?, NationalId=?, RegistrationNumber=?, Phone=?, Address=?, LogoPath=?, UpdatedAt=SYSDATETIME()
        WHEN NOT MATCHED THEN INSERT (CompanySettingId, CompanyName, EconomicCode, NationalId, RegistrationNumber, Phone, Address, LogoPath, UpdatedAt)
        VALUES (1, ?, ?, ?, ?, ?, ?, ?, SYSDATETIME());';

        $values = [
            $data['company_name'], $data['economic_code'], $data['national_id'],
            $data['registration_number'], $data['phone'], $data['address'], $data['logo_path'],
        ];
        $stmt = sqlsrv_query($this->db, $sql, array_merge($values, $values));
        if ($stmt === false) {
            throw new RuntimeException($this->sqlsrvError('ذخیره تنظیمات فروشنده ناموفق بود.'));
        }
        sqlsrv_free_stmt($stmt);
    }

    private function sqlsrvError(string $fallback): string
    {
        $errors = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
        $messages = array_map(
            static fn(array $error): string => trim((string)($error['message'] ?? '')),
            $errors
        );
        return $fallback . ($messages ? ' ' . implode(' | ', $messages) : '');
    }
}

<?php
declare(strict_types=1);

namespace App\\Repositories;

use DateTimeInterface;
use RuntimeException;

final class LocalProductRepository
{
    /** @param resource $db */
    public function __construct(private $db) {}

    public function search(string $term, int $limit = 30): array
    {
        $like = '%' . trim($term) . '%';
        $stmt = sqlsrv_query(
            $this->db,
            'SELECT TOP (?) ProductCode, ProductName, UnitPrice, RegistrationDate
             FROM dbo.LocalProducts
             WHERE ProductCode LIKE ? OR ProductName LIKE ?
             ORDER BY RegistrationDate DESC, LocalProductId DESC',
            [max(1, min($limit, 100)), $like, $like]
        );
        if ($stmt === false) {
            throw new RuntimeException($this->sqlsrvError('جستجوی کالاهای ثبت‌شده ناموفق بود.'));
        }

        $rows = [];
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $date = $row['RegistrationDate'] ?? null;
            $rows[] = [
                'ProductCode' => (string)$row['ProductCode'],
                'ProductName' => (string)$row['ProductName'],
                'UnitPrice' => (float)$row['UnitPrice'],
                'PriceDate' => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : (string)$date,
                'Unit' => '',
                'Source' => 'local',
            ];
        }
        sqlsrv_free_stmt($stmt);
        return $rows;
    }

    public function create(array $data): int
    {
        $stmt = sqlsrv_query(
            $this->db,
            'INSERT INTO dbo.LocalProducts (ProductCode, ProductName, UnitPrice, RegistrationDate)
             OUTPUT INSERTED.LocalProductId
             VALUES (?, ?, ?, ?)',
            [$data['product_code'], $data['product_name'], $data['unit_price'], $data['registration_date']]
        );
        if ($stmt === false) {
            $errors = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
            foreach ($errors as $error) {
                if ((int)($error['code'] ?? 0) === 2601 || (int)($error['code'] ?? 0) === 2627) {
                    throw new RuntimeException('این کد کالا قبلاً ثبت شده است.');
                }
            }
            throw new RuntimeException($this->sqlsrvError('ثبت کالای جدید ناموفق بود.'));
        }
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        return (int)($row['LocalProductId'] ?? 0);
    }

    private function sqlsrvError(string $fallback): string
    {
        $errors = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
        $messages = array_map(static fn(array $error): string => trim((string)($error['message'] ?? '')), $errors);
        return $fallback . ($messages ? ' ' . implode(' | ', $messages) : '');
    }
}

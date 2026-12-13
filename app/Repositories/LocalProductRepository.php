<?php
declare(strict_types=1);

namespace App\Repositories;

use DateTimeInterface;
use DateTimeImmutable;
use InvalidArgumentException;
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
            'SELECT TOP (?) p.ProductCode, p.ProductName,
                    COALESCE(h.UnitPrice, p.UnitPrice) AS UnitPrice,
                    COALESCE(h.RegistrationDate, p.RegistrationDate) AS RegistrationDate
             FROM dbo.LocalProducts p
             OUTER APPLY (
                 SELECT TOP (1) ph.UnitPrice, ph.RegistrationDate
                 FROM dbo.LocalProductPriceHistory ph
                 WHERE ph.LocalProductId = p.LocalProductId
                 ORDER BY ph.RegistrationDate DESC, ph.LocalProductPriceHistoryId DESC
             ) h
             WHERE p.ProductCode LIKE ? OR p.ProductName LIKE ?
             ORDER BY COALESCE(h.RegistrationDate, p.RegistrationDate) DESC, p.LocalProductId DESC',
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
                'SortDate' => $date instanceof DateTimeInterface ? $date->format('Y-m-d') : (string)$date,
                'Unit' => '',
                'Source' => 'local',
            ];
        }
        sqlsrv_free_stmt($stmt);
        return $rows;
    }

    public function create(array $data): int
    {
        $code = trim((string)($data['product_code'] ?? ''));
        $name = trim((string)($data['product_name'] ?? ''));
        $price = filter_var($data['unit_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $date = trim((string)($data['registration_date'] ?? ''));
        if ($code === '' || $name === '' || mb_strlen($code) > 80 || mb_strlen($name) > 300) {
            throw new InvalidArgumentException('کد و نام کالا الزامی است و طول آن‌ها باید معتبر باشد.');
        }
        if ($price === false || !is_finite((float)$price) || $price < 0) {
            throw new InvalidArgumentException('قیمت باید عددی معتبر و برحسب ریال باشد.');
        }
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('تاریخ ثبت قیمت معتبر نیست.');
        }

        if (!sqlsrv_begin_transaction($this->db)) {
            throw new RuntimeException($this->sqlsrvError('شروع تراکنش ثبت قیمت ناموفق بود.'));
        }

        try {
            $find = sqlsrv_query(
                $this->db,
                'SELECT LocalProductId FROM dbo.LocalProducts WITH (UPDLOCK, HOLDLOCK) WHERE ProductCode = ?',
                [$code]
            );
            if ($find === false) throw new RuntimeException($this->sqlsrvError('بررسی کالای ثبت‌شده ناموفق بود.'));
            $existing = sqlsrv_fetch_array($find, SQLSRV_FETCH_ASSOC);
            sqlsrv_free_stmt($find);

            if ($existing) {
                $id = (int)$existing['LocalProductId'];
                $stmt = sqlsrv_query(
                    $this->db,
                    'UPDATE dbo.LocalProducts SET ProductName = ?, UnitPrice = ?, RegistrationDate = ? WHERE LocalProductId = ?',
                    [$name, $price, $date, $id]
                );
            } else {
                $stmt = sqlsrv_query(
                    $this->db,
                    'INSERT INTO dbo.LocalProducts (ProductCode, ProductName, UnitPrice, RegistrationDate)
                     OUTPUT INSERTED.LocalProductId VALUES (?, ?, ?, ?)',
                    [$code, $name, $price, $date]
                );
                if ($stmt !== false) {
                    $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
                    $id = (int)($row['LocalProductId'] ?? 0);
                }
            }
            if ($stmt === false) throw new RuntimeException($this->sqlsrvError('ذخیره اطلاعات کالا ناموفق بود.'));
            sqlsrv_free_stmt($stmt);

            $history = sqlsrv_query(
                $this->db,
                'INSERT INTO dbo.LocalProductPriceHistory (LocalProductId, UnitPrice, RegistrationDate) VALUES (?, ?, ?)',
                [$id, $price, $date]
            );
            if ($history === false) throw new RuntimeException($this->sqlsrvError('ثبت سابقه قیمت ناموفق بود.'));
            sqlsrv_free_stmt($history);

            if (!sqlsrv_commit($this->db)) throw new RuntimeException($this->sqlsrvError('ثبت قیمت نهایی نشد.'));
            return $id;
        } catch (\Throwable $e) {
            sqlsrv_rollback($this->db);
            throw $e;
        }
    }

    private function sqlsrvError(string $fallback): string
    {
        $errors = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
        $messages = array_map(static fn(array $error): string => trim((string)($error['message'] ?? '')), $errors);
        return $fallback . ($messages ? ' ' . implode(' | ', $messages) : '');
    }
}

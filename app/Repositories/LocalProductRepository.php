<?php
declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class LocalProductRepository
{
    public function __construct(private PDO $db) {}

    public function search(string $term, int $limit = 30): array
    {
        $like = '%' . trim($term) . '%';
        $sql = <<<'SQL'
SELECT TOP (?)
    p.ProductCode,
    p.ProductName,
    COALESCE(h.UnitPrice, p.UnitPrice) AS UnitPrice,
    CONVERT(char(10), COALESCE(h.RegistrationDate, p.RegistrationDate), 23) AS PriceDate,
    CONVERT(char(10), COALESCE(h.RegistrationDate, p.RegistrationDate), 23) AS SortDate,
    CAST('local' AS varchar(10)) AS Source
FROM dbo.LocalProducts AS p
OUTER APPLY (
    SELECT TOP (1) ph.UnitPrice, ph.RegistrationDate
    FROM dbo.LocalProductPriceHistory AS ph
    WHERE ph.LocalProductId = p.LocalProductId
    ORDER BY ph.RegistrationDate DESC, ph.LocalProductPriceHistoryId DESC
) AS h
WHERE p.ProductCode LIKE ? OR p.ProductName LIKE ?
ORDER BY COALESCE(h.RegistrationDate, p.RegistrationDate) DESC, p.LocalProductId DESC
SQL;
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(1, max(1, min($limit, 100)), PDO::PARAM_INT);
        $stmt->bindValue(2, $like, PDO::PARAM_STR);
        $stmt->bindValue(3, $like, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll();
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

        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare(
                'SELECT LocalProductId FROM dbo.LocalProducts WITH (UPDLOCK, HOLDLOCK) WHERE ProductCode = ?'
            );
            $find->execute([$code]);
            $existingId = $find->fetchColumn();

            if ($existingId !== false) {
                $id = (int)$existingId;
                $update = $this->db->prepare(
                    'UPDATE dbo.LocalProducts SET ProductName = ?, UnitPrice = ?, RegistrationDate = ? WHERE LocalProductId = ?'
                );
                $update->execute([$name, $price, $date, $id]);
            } else {
                $insert = $this->db->prepare(
                    'INSERT INTO dbo.LocalProducts (ProductCode, ProductName, UnitPrice, RegistrationDate)
                     OUTPUT INSERTED.LocalProductId VALUES (?, ?, ?, ?)'
                );
                $insert->execute([$code, $name, $price, $date]);
                $id = (int)$insert->fetchColumn();
            }

            $history = $this->db->prepare(
                'INSERT INTO dbo.LocalProductPriceHistory (LocalProductId, UnitPrice, RegistrationDate) VALUES (?, ?, ?)'
            );
            $history->execute([$id, $price, $date]);
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}

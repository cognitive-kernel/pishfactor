<?php
declare(strict_types=1);

namespace App\Repositories;

use RuntimeException;

final class ProductRepository
{
    /** @param resource $db */
    public function __construct(private $db) {}

    public function search(string $term, int $limit = 30): array
    {
        $sql = <<<'SQL'
WITH LatestPrice AS (
    SELECT
        ROW_NUMBER() OVER (PARTITION BY pli.ProductRef ORDER BY pl.StartDate DESC, pl.PriceListID DESC) AS RowNum,
        pli.ProductRef,
        pli.Fee,
        pl.StartDate
    FROM SLS3.PriceListItem AS pli
    INNER JOIN SLS3.PriceList AS pl ON pl.PriceListID = pli.PriceListRef
    INNER JOIN SLS3.PriceListResultRow AS plr ON plr.PriceListRef = pl.PriceListID
    WHERE plr.PaymentAgreementRef = 20
)
SELECT TOP (?)
    p.Number AS ProductCode,
    p.Name AS ProductName,
    lp.Fee AS UnitPrice,
    SYS3.fn_DateToShamsiDate(lp.StartDate) AS PriceDate,
    CONVERT(char(10), lp.StartDate, 23) AS SortDate
FROM SLS3.Product AS p
INNER JOIN LatestPrice AS lp ON lp.ProductRef = p.ProductID AND lp.RowNum = 1
WHERE p.Number LIKE ? OR p.Name LIKE ?
ORDER BY p.Number
SQL;

        $like = '%' . $term . '%';
        $stmt = sqlsrv_query($this->db, $sql, [max(1, min($limit, 100)), $like, $like]);
        if ($stmt === false) {
            throw new RuntimeException($this->sqlsrvError('جستجوی کالا در راهکاران انجام نشد.'));
        }

        $rows = [];
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $rows[] = $row;
        }
        sqlsrv_free_stmt($stmt);

        return $rows;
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

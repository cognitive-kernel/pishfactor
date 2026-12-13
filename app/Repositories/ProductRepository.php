<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ProductRepository
{
    public function __construct(private PDO $db) {}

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
        $stmt = $this->db->prepare($sql);
        $like = '%' . $term . '%';
        $stmt->bindValue(1, max(1, min($limit, 100)), PDO::PARAM_INT);
        $stmt->bindValue(2, $like);
        $stmt->bindValue(3, $like);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}

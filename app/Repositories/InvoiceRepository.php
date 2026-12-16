<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class InvoiceRepository
{
    public function __construct(private PDO $db) {}

    public function create(array $invoice, array $items): int
    {
        $this->db->beginTransaction();
        try {
            $seller = $this->getSettings() ?? [];
            $sql = 'INSERT INTO dbo.Invoices (InvoiceNumber, InvoiceDate, CustomerName, CustomerNationalId, CustomerPhone, CustomerAddress, Notes, Subtotal, DiscountAmount, FreightAmount, TaxRate, TaxAmount, TotalAmount, SellerCompanyName, SellerEconomicCode, SellerNationalId, SellerRegistrationNumber, SellerPhone, SellerAddress, SellerLogoPath, CreatedAt) OUTPUT INSERTED.InvoiceId VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, SYSDATETIME())';
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                $invoice['invoice_date'], $invoice['customer_name'],
                $invoice['customer_national_id'], $invoice['customer_phone'], $invoice['customer_address'],
                $invoice['notes'], $invoice['subtotal'], $invoice['discount_amount'], $invoice['freight_amount'],
                $invoice['tax_rate'], $invoice['tax_amount'], $invoice['total_amount'],
                $seller['CompanyName'] ?? null, $seller['EconomicCode'] ?? null, $seller['NationalId'] ?? null,
                $seller['RegistrationNumber'] ?? null, $seller['Phone'] ?? null, $seller['Address'] ?? null,
                $seller['LogoPath'] ?? null,
            ]);
            $id = (int)$stmt->fetchColumn();
            $number = 'PF-' . str_pad((string)$id, 8, '0', STR_PAD_LEFT);
            $numberStmt = $this->db->prepare('UPDATE dbo.Invoices SET InvoiceNumber = ? WHERE InvoiceId = ?');
            $numberStmt->execute([$number, $id]);
            $itemSql = 'INSERT INTO dbo.InvoiceItems (InvoiceId, ProductCode, ProductName, Unit, Quantity, UnitPrice, LineTotal) VALUES (?, ?, ?, ?, ?, ?, ?)';
            $itemStmt = $this->db->prepare($itemSql);
            foreach ($items as $item) {
                $itemStmt->execute([$id, $item['product_code'], $item['product_name'], $item['unit'], $item['quantity'], $item['unit_price'], $item['line_total']]);
            }
            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function search(string $term): array
    {
        $term = trim($term);
        if ($term === '') return [];
        $like = '%' . $term . '%';
        $sql = "SELECT TOP (50) InvoiceId, InvoiceNumber, InvoiceDate, CustomerName, CustomerPhone, TotalAmount, CreatedAt
                FROM dbo.Invoices
                WHERE CONVERT(NVARCHAR(30), InvoiceId) LIKE ?
                   OR ISNULL(InvoiceNumber, N'') LIKE ?
                   OR ISNULL(CustomerName, N'') LIKE ?
                   OR ISNULL(CustomerPhone, N'') LIKE ?
                ORDER BY CreatedAt DESC, InvoiceId DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$like, $like, $like, $like]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            foreach (['InvoiceDate', 'CreatedAt'] as $field) {
                if (($row[$field] ?? null) instanceof \DateTimeInterface) {
                    $row[$field] = $row[$field]->format($field === 'InvoiceDate' ? 'Y-m-d' : 'Y-m-d H:i:s');
                }
            }
        }
        unset($row);
        return $rows;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM dbo.Invoices WHERE InvoiceId = ?');
        $stmt->execute([$id]);
        $invoice = $stmt->fetch();
        if (!$invoice) return null;
        $items = $this->db->prepare('SELECT * FROM dbo.InvoiceItems WHERE InvoiceId = ? ORDER BY InvoiceItemId');
        $items->execute([$id]);
        $invoice['items'] = $items->fetchAll();
        return $invoice;
    }

    public function getSettings(): ?array
    {
        return $this->db->query('SELECT TOP (1) * FROM dbo.CompanySettings ORDER BY CompanySettingId')->fetch() ?: null;
    }

    public function saveSettings(array $data): void
    {
        $sql = 'MERGE dbo.CompanySettings AS target
        USING (SELECT CAST(1 AS int) AS CompanySettingId) AS source
        ON target.CompanySettingId = source.CompanySettingId
        WHEN MATCHED THEN UPDATE SET CompanyName=?, EconomicCode=?, NationalId=?, RegistrationNumber=?, Phone=?, Address=?, LogoPath=?, ShowSellerDetails=?, UpdatedAt=SYSDATETIME()
        WHEN NOT MATCHED THEN INSERT (CompanySettingId, CompanyName, EconomicCode, NationalId, RegistrationNumber, Phone, Address, LogoPath, ShowSellerDetails, UpdatedAt)
        VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, SYSDATETIME());';
        $stmt = $this->db->prepare($sql);
        $values = [$data['company_name'], $data['economic_code'], $data['national_id'], $data['registration_number'], $data['phone'], $data['address'], $data['logo_path'], $data['show_seller_details']];
        $stmt->execute(array_merge($values, $values));
    }
}

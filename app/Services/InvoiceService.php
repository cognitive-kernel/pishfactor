<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class InvoiceService
{
    public function validateAndCalculate(array $input): array
    {
        $items = $input['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            throw new InvalidArgumentException('حداقل یک کالا به پیش‌فاکتور اضافه کنید.');
        }
        $cleanItems = [];
        $subtotal = 0.0;
        foreach ($items as $item) {
            $code = trim((string)($item['product_code'] ?? ''));
            $name = trim((string)($item['product_name'] ?? ''));
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            $price = filter_var($item['unit_price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($code === '' || $name === '' || $qty === false || $qty <= 0 || $price === false || $price < 0) {
                throw new InvalidArgumentException('اطلاعات یکی از اقلام معتبر نیست.');
            }
            $line = round($qty * $price, 2);
            $subtotal += $line;
            $cleanItems[] = [
                'product_code' => $code, 'product_name' => $name,
                'unit' => trim((string)($item['unit'] ?? '')),
                'quantity' => $qty, 'unit_price' => $price, 'line_total' => $line,
            ];
        }
        $discount = max(0, (float)($input['discount_amount'] ?? 0));
        $discount = min($discount, $subtotal);
        $taxRate = max(0, min(100, (float)($input['tax_rate'] ?? 0)));
        $taxBase = $subtotal - $discount;
        $tax = round($taxBase * $taxRate / 100, 2);
        $freight = max(0, (float)($input['freight_amount'] ?? 0));
        $invoiceDate = trim((string)($input['invoice_date'] ?? date('Y-m-d')));
        $date = \DateTime::createFromFormat('Y-m-d', $invoiceDate);
        if (!$date || $date->format('Y-m-d') !== $invoiceDate) {
            throw new InvalidArgumentException('تاریخ پیش‌فاکتور معتبر نیست.');
        }
        return [[
            'invoice_number' => trim((string)($input['invoice_number'] ?? '')),
            'invoice_date' => $invoiceDate,
            'customer_name' => trim((string)($input['customer_name'] ?? '')),
            'customer_national_id' => trim((string)($input['customer_national_id'] ?? '')),
            'customer_phone' => trim((string)($input['customer_phone'] ?? '')),
            'customer_address' => trim((string)($input['customer_address'] ?? '')),
            'notes' => trim((string)($input['notes'] ?? '')),
            'subtotal' => $subtotal, 'discount_amount' => $discount,
            'tax_rate' => $taxRate, 'tax_amount' => $tax,
            'freight_amount' => $freight,
            'total_amount' => $taxBase + $tax + $freight,
        ], $cleanItems];
    }
}

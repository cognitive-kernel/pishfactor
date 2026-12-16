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
        if (count($items) > 100) {
            throw new InvalidArgumentException('حداکثر ۱۰۰ قلم کالا در هر پیش‌فاکتور مجاز است.');
        }
        $cleanItems = [];
        $subtotal = 0.0;
        foreach ($items as $item) {
            $code = trim((string)($item['product_code'] ?? ''));
            $name = trim((string)($item['product_name'] ?? ''));
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_FLOAT);
            $price = filter_var($item['unit_price'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($code === '' || mb_strlen($code) > 80 || $name === '' || mb_strlen($name) > 300 ||
                $qty === false || !is_finite((float)$qty) || $qty <= 0 ||
                $price === false || !is_finite((float)$price) || $price < 0) {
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
        $discount = filter_var($input['discount_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($discount === false || !is_finite((float)$discount)) {
            throw new InvalidArgumentException('مبلغ تخفیف معتبر نیست.');
        }
        $discount = max(0, (float)$discount);
        $discount = min($discount, $subtotal);
        $taxRate = filter_var($input['tax_rate'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($taxRate === false || !is_finite((float)$taxRate)) {
            throw new InvalidArgumentException('نرخ مالیات معتبر نیست.');
        }
        $taxRate = max(0, min(100, (float)$taxRate));
        $taxBase = $subtotal - $discount;
        $tax = round($taxBase * $taxRate / 100, 2);
        $freight = filter_var($input['freight_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($freight === false || !is_finite((float)$freight)) {
            throw new InvalidArgumentException('مبلغ کرایه حمل معتبر نیست.');
        }
        $freight = max(0, (float)$freight);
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

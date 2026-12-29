<?php
declare(strict_types=1);

/**
 * Shared monetary calculation for quotations and invoices.
 * All persisted monetary values are rounded to the currency's 2-decimal minor unit.
 *
 * taxComponent:
 * NONE       no tax
 * CGST_SGST  manually entered combined GST rate, split equally for display
 * IGST       manually entered integrated GST rate
 * VAT        manually entered VAT rate
 * OTHER      manually entered other tax rate
 */
function billingCalculateLine(
    float $quantity,
    float $unitPrice,
    float $discountPercent,
    float $taxRate,
    bool $taxInclusive,
    string $taxComponent
): array {
    if (!in_array($taxComponent, ['NONE','CGST_SGST','IGST','VAT','OTHER'], true)) {
        throw new InvalidArgumentException('Unsupported tax component.');
    }
    if (!is_finite($quantity) || $quantity <= 0 || !is_finite($unitPrice) || $unitPrice < 0 ||
        !is_finite($discountPercent) || $discountPercent < 0 || $discountPercent > 100 ||
        !is_finite($taxRate) || $taxRate < 0 || $taxRate > 100) {
        throw new InvalidArgumentException('Invalid quantity, price, discount or tax rate.');
    }
    if ($taxComponent === 'NONE') {
        $taxRate = 0.0;
    }

    $gross = round($quantity * $unitPrice, 2);
    $discount = round($gross * $discountPercent / 100, 2);
    $afterDiscount = max(0.0, round($gross - $discount, 2));

    if ($taxInclusive && $taxRate > 0) {
        $taxable = round($afterDiscount / (1 + $taxRate / 100), 2);
        $tax = round($afterDiscount - $taxable, 2);
        $lineTotal = $afterDiscount;
    } else {
        $taxable = $afterDiscount;
        $tax = round($taxable * $taxRate / 100, 2);
        $lineTotal = round($taxable + $tax, 2);
    }

    $cgst = $taxComponent === 'CGST_SGST' ? round($tax / 2, 2) : 0.0;
    $sgst = $taxComponent === 'CGST_SGST' ? round($tax - $cgst, 2) : 0.0;
    $igst = $taxComponent === 'IGST' ? $tax : 0.0;
    $vat = $taxComponent === 'VAT' ? $tax : 0.0;
    $other = $taxComponent === 'OTHER' ? $tax : 0.0;

    return [
        'gross_amount' => $gross,
        'discount_amount' => $discount,
        'taxable_amount' => $taxable,
        'tax_rate' => round($taxRate, 4),
        'tax_component' => $taxComponent,
        'tax_amount' => $tax,
        'cgst_amount' => $cgst,
        'sgst_amount' => $sgst,
        'igst_amount' => $igst,
        'vat_amount' => $vat,
        'other_tax_amount' => $other,
        'line_total' => $lineTotal,
    ];
}

/** Aggregate calculated lines without changing their individual rounded values. */
function billingSummarizeLines(array $lines): array {
    $summary = [
        'subtotal' => 0.0,
        'discount_total' => 0.0,
        'taxable_total' => 0.0,
        'tax_total' => 0.0,
        'cgst_total' => 0.0,
        'sgst_total' => 0.0,
        'igst_total' => 0.0,
        'vat_total' => 0.0,
        'other_tax_total' => 0.0,
        'grand_total' => 0.0,
    ];
    foreach ($lines as $line) {
        $summary['subtotal'] += $line['gross_amount'];
        $summary['discount_total'] += $line['discount_amount'];
        $summary['taxable_total'] += $line['taxable_amount'];
        $summary['tax_total'] += $line['tax_amount'];
        $summary['cgst_total'] += $line['cgst_amount'];
        $summary['sgst_total'] += $line['sgst_amount'];
        $summary['igst_total'] += $line['igst_amount'];
        $summary['vat_total'] += $line['vat_amount'];
        $summary['other_tax_total'] += $line['other_tax_amount'];
        $summary['grand_total'] += $line['line_total'];
    }
    foreach ($summary as $key => $value) {
        $summary[$key] = round($value, 2);
    }
    return $summary;
}

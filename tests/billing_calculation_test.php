<?php
declare(strict_types=1);
require __DIR__ . '/../includes/billing.php';

$tests = 0;
function checkSame(string $label, float $expected, float $actual): void {
    global $tests;
    $tests++;
    if (abs($expected - $actual) > 0.001) {
        fwrite(STDERR, "FAIL: {$label}; expected {$expected}, got {$actual}\n");
        exit(1);
    }
}
function checkTrue(string $label, bool $condition): void {
    global $tests;
    $tests++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

$inclusive = billingCalculateLine(1, 10000, 0, 18, true, 'CGST_SGST');
checkSame('inclusive taxable value', 8474.58, $inclusive['taxable_amount']);
checkSame('inclusive GST extracted', 1525.42, $inclusive['tax_amount']);
checkSame('inclusive final total', 10000.00, $inclusive['line_total']);
checkSame('inclusive CGST', 762.71, $inclusive['cgst_amount']);
checkSame('inclusive SGST', 762.71, $inclusive['sgst_amount']);

$exclusive = billingCalculateLine(1, 10000, 0, 18, false, 'IGST');
checkSame('exclusive taxable value', 10000.00, $exclusive['taxable_amount']);
checkSame('exclusive IGST', 1800.00, $exclusive['igst_amount']);
checkSame('exclusive final total', 11800.00, $exclusive['line_total']);

$discounted = billingCalculateLine(2, 100, 10, 18, true, 'IGST');
checkSame('discount before tax extraction', 180.00, $discounted['line_total']);
checkSame('discounted taxable value', 152.54, $discounted['taxable_amount']);
checkSame('discounted tax', 27.46, $discounted['tax_amount']);

$noTax = billingCalculateLine(1, 1000, 0, 18, false, 'NONE');
checkSame('no-tax rate forced to zero', 0.00, $noTax['tax_rate']);
checkSame('no-tax total', 1000.00, $noTax['line_total']);

$summary = billingSummarizeLines([$inclusive, $exclusive]);
checkSame('summary subtotal', 20000.00, $summary['subtotal']);
checkSame('summary tax total', 3325.42, $summary['tax_total']);
checkSame('summary grand total', 21800.00, $summary['grand_total']);

checkTrue('CGST and SGST add back to total GST', abs(($inclusive['cgst_amount'] + $inclusive['sgst_amount']) - $inclusive['tax_amount']) < 0.001);

echo "PASS: {$tests} billing calculation checks.\n";

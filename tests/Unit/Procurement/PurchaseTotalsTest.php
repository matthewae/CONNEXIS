<?php

namespace Tests\Unit\Procurement;

use App\Modules\Procurement\Contracts\PurchaseTotals;
use App\Modules\Procurement\Contracts\TaxMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PurchaseTotalsTest extends TestCase
{
    /**
     * @param  list<array{quantity: string, unit_price: string, discount_rate: string}>  $lines
     * @param  array{list<string>, string, string, string, string, string}  $expected  line totals, subtotal, discount, tax base, tax, grand total
     */
    #[DataProvider('purchases')]
    public function test_the_amounts_of_a_purchase(array $lines, string $discount, TaxMode $mode, string $portion, array $expected): void
    {
        $totals = PurchaseTotals::calculate($lines, $discount, $mode, '12', $portion);

        $this->assertSame($expected, [
            $totals->lineTotals, $totals->subtotal, $totals->discountTotal, $totals->taxBase, $totals->taxTotal, $totals->grandTotal,
        ]);
    }

    /**
     * @return array<string, array{list<array{quantity: string, unit_price: string, discount_rate: string}>, string, TaxMode, string, array{list<string>, string, string, string, string, string}}>
     */
    public static function purchases(): array
    {
        $cement = ['quantity' => '100', 'unit_price' => '65000', 'discount_rate' => '0'];
        $sand = ['quantity' => '7.5', 'unit_price' => '250000', 'discount_rate' => '2.5'];

        return [
            'without tax' => [[$cement], '0', TaxMode::None, '11/12', [['6500000.00'], '6500000.00', '0.00', '0.00', '0.00', '6500000.00']],
            'line and total discounts' => [[$cement, $sand], '28125', TaxMode::None, '11/12', [['6500000.00', '1828125.00'], '8375000.00', '75000.00', '0.00', '0.00', '8300000.00']],
            '12% of 11/12 is 11%' => [[$cement], '0', TaxMode::Exclusive, '11/12', [['6500000.00'], '6500000.00', '0.00', '5958333.00', '715000.00', '7215000.00']],
            'tax on the whole price' => [[$cement], '0', TaxMode::Exclusive, '1/1', [['6500000.00'], '6500000.00', '0.00', '6500000.00', '780000.00', '7280000.00']],
            'tax already in the price' => [[['quantity' => '1', 'unit_price' => '7215000', 'discount_rate' => '0']], '0', TaxMode::Inclusive, '11/12', [['7215000.00'], '7215000.00', '0.00', '5958333.00', '715000.00', '7215000.00']],
            'amounts beyond what a float can hold' => [[['quantity' => '9999999', 'unit_price' => '99999.99', 'discount_rate' => '0']], '0', TaxMode::None, '1/1', [['999999800000.01'], '999999800000.01', '0.00', '0.00', '0.00', '999999800000.01']],
        ];
    }
}

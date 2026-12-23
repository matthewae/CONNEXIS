<?php

namespace Tests\Unit\Core\Support;

use App\Core\Support\IndonesianNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IndonesianNumberTest extends TestCase
{
    #[DataProvider('texts')]
    public function test_it_reads_numbers_the_way_people_write_them(string $text, ?string $expected): void
    {
        $this->assertSame($expected, IndonesianNumber::parse($text));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function texts(): array
    {
        return [
            'plain' => ['1250000', '1250000'],
            'grouped' => ['1.250.000', '1250000'],
            'with decimals' => ['1.250.000,50', '1250000.50'],
            'rupiah' => ['Rp 75.000', '75000'],
            'small decimal' => ['0,25', '0.25'],
            'english decimal' => ['12.5', null],
            'broken groups' => ['1.25.000', null],
            'negative' => ['-5', null],
            'empty' => ['', null],
            'exponent' => ['1e9', null],
        ];
    }

    public function test_it_writes_numbers_without_losing_rupiah(): void
    {
        $this->assertSame('Rp9.999.999.999.999,99', IndonesianNumber::rupiah('9999999999999.99'));
        $this->assertSame('Rp75.000', IndonesianNumber::rupiah('75000.00'));
        $this->assertSame('-Rp75.000,50', IndonesianNumber::rupiah('-75000.5'));
        $this->assertSame('Rp0', IndonesianNumber::rupiah('-0.001'));
        $this->assertSame('12,5', IndonesianNumber::format('12.5000'));
        $this->assertSame('0', IndonesianNumber::format(0));
        $this->assertSame('100', IndonesianNumber::format('100'));
        $this->assertSame('-1.500', IndonesianNumber::format('-1500'));
    }

    public function test_it_writes_file_sizes(): void
    {
        $this->assertSame('1 KB', IndonesianNumber::fileSize(12));
        $this->assertSame('680 KB', IndonesianNumber::fileSize(680 * 1024));
        $this->assertSame('2 MB', IndonesianNumber::fileSize(2 * 1024 * 1024));
        $this->assertSame('1,5 MB', IndonesianNumber::fileSize(1536 * 1024));
    }
}

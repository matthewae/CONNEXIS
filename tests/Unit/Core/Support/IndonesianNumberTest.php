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

    #[DataProvider('amounts')]
    public function test_it_writes_amounts_in_words(string $amount, string $words): void
    {
        $this->assertSame($words, IndonesianNumber::rupiahInWords($amount));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function amounts(): array
    {
        return [
            'nothing' => ['0', 'nol rupiah'],
            'units' => ['7', 'tujuh rupiah'],
            'ten' => ['10', 'sepuluh rupiah'],
            'eleven' => ['11', 'sebelas rupiah'],
            'teens' => ['19', 'sembilan belas rupiah'],
            'tens' => ['20', 'dua puluh rupiah'],
            'one hundred' => ['100', 'seratus rupiah'],
            'one hundred and eleven' => ['111', 'seratus sebelas rupiah'],
            'one thousand' => ['1000', 'seribu rupiah'],
            'one thousand and one' => ['1001', 'seribu satu rupiah'],
            'eleven thousand' => ['11000', 'sebelas ribu rupiah'],
            'twenty-one thousand' => ['21000', 'dua puluh satu ribu rupiah'],
            'one hundred and one thousand' => ['101000', 'seratus satu ribu rupiah'],
            'one million' => ['1000000', 'satu juta rupiah'],
            'everything' => ['2345678', 'dua juta tiga ratus empat puluh lima ribu enam ratus tujuh puluh delapan rupiah'],
            'one million one hundred and one thousand one hundred' => ['1101100', 'satu juta seratus satu ribu seratus rupiah'],
            'billions' => ['1000000001', 'satu miliar satu rupiah'],
            'the most a column holds' => ['9999999999999.99', 'sepuluh triliun rupiah'],
            'cents' => ['1999.50', 'dua ribu rupiah'],
            'less than nothing' => ['-1500', 'minus seribu lima ratus rupiah'],
        ];
    }

    public function test_it_writes_file_sizes(): void
    {
        $this->assertSame('1 KB', IndonesianNumber::fileSize(12));
        $this->assertSame('680 KB', IndonesianNumber::fileSize(680 * 1024));
        $this->assertSame('2 MB', IndonesianNumber::fileSize(2 * 1024 * 1024));
        $this->assertSame('1,5 MB', IndonesianNumber::fileSize(1536 * 1024));
    }
}

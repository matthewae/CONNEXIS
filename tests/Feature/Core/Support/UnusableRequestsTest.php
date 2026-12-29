<?php

namespace Tests\Feature\Core\Support;

use App\Core\Access\DefaultRole;
use App\Core\Projects\Models\Project;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Links that were cut, pasted badly, or typed by hand. They may show less, but never a server error.
 */
class UnusableRequestsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function brokenQueries(): array
    {
        return [
            'bytes that are not text, in a list' => ['/vendor?cari=%ff%fe'],
            'bytes that are not text, in a report' => ['/proyek/RM-01/laporan?laporan=%ff&dari=%ff'],
            'a year with five digits' => ['/proyek/RM-01/laporan?laporan=rekap-biaya&dari=99999-01-01&sampai=2026-12-31'],
            'a day that does not exist' => ['/proyek/RM-01/laporan?laporan=rekap-biaya&dari=2026-02-40&sampai=2026-12-31'],
            'a list instead of the name of a report' => ['/proyek/RM-01/laporan?laporan[]=rekap-biaya'],
            'lists instead of a place and a request' => ['/alat/serah-terima/baru/pindah?ke[]=1&permintaan[a]=1'],
            'a page that is not a number' => ['/riwayat?page=abc'],
        ];
    }

    #[DataProvider('brokenQueries')]
    public function test_a_broken_link_still_opens_its_page(string $address): void
    {
        Project::factory()->create(['code' => 'RM-01']);

        $this->actingAs($this->userWithRole(DefaultRole::SuperAdministrator))->get($address)->assertOk();
    }

    #[TestWith([405, 'Permintaan ini tidak bisa diproses'])]
    #[TestWith([413, 'Kiriman terlalu besar'])]
    #[TestWith([419, 'Halaman sudah kedaluwarsa'])]
    #[TestWith([500, 'Ada gangguan di server'])]
    #[TestWith([503, 'Aplikasi sedang diperbarui'])]
    public function test_every_failure_has_a_page_in_indonesian_without_technical_details(int $status, string $title): void
    {
        config(['app.debug' => false]);
        Route::get('/gagal', fn () => abort($status, 'SQLSTATE[HY000] at /home/connexis/app'));

        $this->get('/gagal')->assertStatus($status)->assertSee($title)->assertDontSee('SQLSTATE')->assertDontSee('/home/connexis');
    }
}

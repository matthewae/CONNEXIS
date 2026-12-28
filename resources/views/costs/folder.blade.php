@php
    use App\Core\Costing\ProjectCostReport;
    use App\Core\Support\IndonesianNumber;

    $rupiah = IndonesianNumber::rupiah(...);
    $gaps = array_filter($recap->lines ?? [], fn ($line) => $line->gaps !== []);
@endphp

<div>
    <x-page-head title="Rekap biaya" :back="route('projects.index')" back-label="Semua proyek">
        <x-slot:intro>{{ $folder->name }}. Rekap ini hanya untuk internal. PDF untuk klien diterbitkan per proyek.</x-slot:intro>
        @if ($recap !== null && $recap->modules !== [])
            <x-slot:actions>
                <a href="{{ route('folders.costs.pdf', [$folder, ...$filter->toQuery()]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Buka PDF</a>
                @if ($fitsInSheet)
                    <a href="{{ route('folders.costs.sheet', [$folder, ...$filter->toQuery()]) }}" class="btn">Unduh Excel</a>
                @endif
            </x-slot:actions>
        @endif
    </x-page-head>

    @if ($gaps !== [])
        <div class="mb-5 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
            <p class="flag" style="font-weight: 600">Belum masuk di rekap ini</p>
            <ul class="mt-1 grid gap-1">
                @foreach ($gaps as $line)
                    <li>{{ $line->project->name }}: {{ implode(' ', $line->gaps) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-panel>
        <form novalidate wire:submit="show" class="grid grid-cols-2 items-start gap-x-3 gap-y-4 border-b border-line-soft px-[18px] py-3.5 desk:flex desk:flex-wrap">
            <x-date-input label="Dari tanggal" name="from" wire:model="from" field-class="desk:w-[148px]" />
            <x-date-input label="Sampai tanggal" name="until" wire:model="until" field-class="desk:w-[148px]" />
            <button type="submit" class="btn max-desk:col-span-2 desk:mt-[23px]" wire:loading.attr="disabled" wire:target="show">Tampilkan</button>
        </form>

        @if ($recap === null)
            <x-empty title="Periode belum lengkap">Isi kedua tanggal, lalu tekan Tampilkan.</x-empty>
        @elseif ($recap->modules === [])
            <x-empty title="Belum ada biaya pada periode ini">Biaya muncul setelah barang dipakai, upah disetujui, atau pemakaian alat dicatat.</x-empty>
        @else
            <div class="desk:overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Proyek</th>
                            @foreach ($recap->modules as $name)
                                <th class="text-right!">{{ $name }}</th>
                            @endforeach
                            <th class="text-right!">Jumlah biaya</th>
                            <th class="text-right!">Harga klien</th>
                            <th class="text-right!">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recap->lines as $line)
                            <tr wire:key="project-{{ $line->project->id }}">
                                <td>
                                    <a href="{{ route('projects.reports.index', [$line->project, 'laporan' => ProjectCostReport::KEY, ...$filter->toQuery()]) }}" class="link">{{ $line->project->name }}</a>
                                    <span class="block text-sm text-muted">{{ $line->project->code }}</span>
                                </td>
                                @foreach ($line->perModule as $module => $totals)
                                    <td data-label="{{ $recap->modules[$module] }}" class="desk:text-right desk:whitespace-nowrap">{{ $rupiah($totals->cost()) }}</td>
                                @endforeach
                                <td data-label="Jumlah biaya" class="desk:text-right desk:whitespace-nowrap" style="font-weight: 640">{{ $rupiah($line->totals->cost()) }}</td>
                                <td data-label="Harga klien" class="desk:text-right desk:whitespace-nowrap">{{ $rupiah($line->totals->price) }}</td>
                                <td data-label="Selisih" class="desk:text-right desk:whitespace-nowrap">{{ $line->totals->difference() === null ? 'Belum lengkap' : $rupiah($line->totals->difference()) }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-petrol-100" style="font-weight: 680">
                            <td>Jumlah</td>
                            @foreach ($recap->perModule as $module => $totals)
                                <td data-label="{{ $recap->modules[$module] }}" class="desk:text-right desk:whitespace-nowrap">{{ $rupiah($totals->cost()) }}</td>
                            @endforeach
                            <td data-label="Jumlah biaya" class="desk:text-right desk:whitespace-nowrap">{{ $rupiah($recap->totals->cost()) }}</td>
                            <td data-label="Harga klien" class="desk:text-right desk:whitespace-nowrap">{{ $rupiah($recap->totals->price) }}</td>
                            <td data-label="Selisih" class="desk:text-right desk:whitespace-nowrap">{{ $recap->totals->difference() === null ? 'Belum lengkap' : $rupiah($recap->totals->difference()) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </x-panel>

    @if ($recap !== null && $recap->modules !== [])
        <div class="mt-4 grid max-w-[78ch] gap-1 text-sm text-muted">
            <p>Selisih adalah harga klien dikurangi seluruh biaya, termasuk yang ditanggung perusahaan.</p>
            @if ($recap->totals->unpriced > 0)
                <p>{{ $recap->totals->unpriced }} biaya belum punya harga klien, jadi selisihnya belum bisa dihitung. Buka proyeknya untuk menghitung harga.</p>
            @endif
            @if ($recap->timings !== [])
                <p>{{ implode(' ', $recap->timings) }}</p>
            @endif
            @if ($isLimited)
                <p>Hanya proyek yang boleh Anda buka yang tampil di sini.</p>
            @endif
            @unless ($fitsInSheet)
                <p>Terlalu banyak catatan untuk satu berkas Excel. Perpendek periodenya.</p>
            @endunless
        </div>
    @endif
</div>

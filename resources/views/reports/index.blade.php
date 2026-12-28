@php
    use App\Core\Reporting\ReportVersion;

    $pdf = fn (ReportVersion $version): string => route('projects.reports.pdf', [$project, $current->key(), $version, ...$filter->toQuery()]);
@endphp

<div>
    <x-page-head title="Laporan" :back="route('projects.show', $project)" :back-label="$project->name">
        <x-slot:intro>{{ $canIssue ? 'Laporan untuk klien ada dalam dua versi dengan volume, tanggal, dan jam yang sama. Yang berbeda hanya harga dan keterangan rahasia.' : 'Pilih laporan dan periodenya, lalu cetak PDF atau unduh Excel.' }}</x-slot:intro>
    </x-page-head>

    <x-panel class="mb-5">
        <form novalidate wire:submit="prepare" x-data="{ byCategory: @js($byCategory), bySearch: @js($bySearch) }" class="grid grid-cols-2 items-start gap-x-3 gap-y-4 p-[18px] desk:flex desk:flex-wrap">
            <x-select label="Laporan" name="report" wire:model="report" field-class="max-desk:col-span-2 desk:flex-[1.6_1_220px]">
                <option value="">Pilih laporan</option>
                @foreach ($reports as $key => $option)
                    <option value="{{ $key }}">{{ $option->title() }}</option>
                @endforeach
            </x-select>
            <x-date-input label="Dari tanggal" name="from" wire:model="from" field-class="desk:w-[148px]" />
            <x-date-input label="Sampai tanggal" name="until" wire:model="until" field-class="desk:w-[148px]" />
            <div class="max-desk:col-span-2 desk:flex-[1_1_130px]" x-show="byCategory.includes($wire.report)" @style(['display: none' => ! in_array($report, $byCategory, true)])>
                <x-select label="Kategori" name="category" wire:model="category">
                    <option value="">Semua</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="max-desk:col-span-2 desk:flex-[1.2_1_140px]" x-show="$wire.report === '' || bySearch.includes($wire.report)" @style(['display: none' => $report !== '' && ! in_array($report, $bySearch, true)])>
                <x-input label="Nama atau kode" name="search" type="search" wire:model="search" maxlength="100" placeholder="Semua" />
            </div>
            <button type="submit" class="btn btn-main max-desk:col-span-2 desk:mt-[23px]" wire:loading.attr="disabled" wire:target="prepare">Siapkan laporan</button>
        </form>
    </x-panel>

    @if ($filter !== null)
        <section aria-labelledby="prepared-title" class="mb-8">
            <h2 id="prepared-title" class="text-lg">{{ $current->title() }}, {{ $filter->period() }}</h2>
            <p class="mb-4 text-muted">{{ $current->description() }}</p>

            @if ($revised)
                <p class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-panel bg-petrol-100 px-[18px] py-3">
                    <span>PDF eksternal yang diterbitkan sekarang menjadi <b style="font-weight: 640">pengganti {{ $revised->number }}</b>.</span>
                    <a href="{{ route('projects.reports.index', [$project, 'laporan' => $current->key(), ...$filter->toQuery()]) }}" class="link">Bukan pengganti</a>
                </p>
            @endif

            @if ($showsPrices && $unpriced > 0)
                <div class="mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-3 rounded-panel bg-safety-wash px-[18px] py-3 text-safety-ink">
                    <p><span class="flag" style="font-weight: 600">{{ $unpriced }} biaya belum punya harga klien</span><br>Harga dihitung dari margin {{ implode(', ', $unpricedModules) }} yang berlaku pada tanggal biayanya.</p>
                    <div class="flex flex-wrap gap-2 max-desk:w-full max-desk:*:flex-1">
                        <a href="{{ route('projects.margins', $project) }}" class="btn">{{ $canPrice ? 'Atur margin' : 'Lihat margin' }}</a>
                        @if ($canPrice)
                            <button type="button" class="btn" wire:click="calculateMissing" wire:loading.attr="disabled" wire:target="calculateMissing">Hitung harga</button>
                        @endif
                    </div>
                </div>
            @endif

            <div class="grid items-start gap-5 desk:grid-cols-2">
                @foreach ($obstacles as $value => $obstacle)
                    @php($version = ReportVersion::from($value))
                    <x-panel :title="'Versi '.Str::lower($version->label())" wire:key="version-{{ $value }}">
                        <x-slot:aside>
                            <x-tag :tone="$version === ReportVersion::Internal ? 'bad' : 'good'">{{ $version === ReportVersion::Internal ? 'Tidak untuk diedarkan' : 'Untuk klien' }}</x-tag>
                        </x-slot:aside>
                        <div class="p-[18px]">
                            <p>{{ $current->summary($version) }}.</p>
                            @if ($obstacle !== null)
                                <p class="mt-3 text-muted">{{ $obstacle }}</p>
                            @endif
                            @if ($version === ReportVersion::Internal && $offersSheet)
                                <div class="mt-4 flex flex-wrap gap-2 max-desk:*:flex-1">
                                    @if ($obstacle === null)
                                        <a href="{{ $pdf($version) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Buka PDF</a>
                                    @endif
                                    <a href="{{ route('projects.reports.sheet', [$project, $current->key(), ...$filter->toQuery()]) }}" class="btn">Unduh Excel</a>
                                </div>
                            @elseif ($version === ReportVersion::External && $obstacle === null)
                                <div class="mt-4 flex flex-wrap gap-2 max-desk:*:flex-1">
                                    <a href="{{ $pdf($version) }}" target="_blank" rel="noopener" class="btn">Lihat pratinjau</a>
                                    <button type="button" class="btn btn-main" x-data wire:loading.attr="disabled" wire:target="issue" x-on:click="$dispatch('confirm', {
                                        title: 'Terbitkan PDF untuk klien?',
                                        message: 'PDF mendapat nomor dan disimpan persis seperti sekarang. Isinya tidak bisa diubah lagi, hanya bisa diganti dengan revisi. Periksa pratinjaunya dulu.',
                                        action: 'Terbitkan',
                                        tone: 'main',
                                        run: () => $wire.issue(),
                                    })">
                                        <span wire:loading.remove wire:target="issue">Terbitkan PDF</span>
                                        <span wire:loading wire:target="issue">Membuat PDF</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </x-panel>
                @endforeach
            </div>

            @unless (in_array(ReportVersion::External, $current->versions(), true))
                <p class="mt-4 text-muted">{{ $current->title() }} hanya untuk internal dan tidak punya versi untuk klien.</p>
            @endunless

            @if ($showsPrices && $canPrice && $unpriced === 0 && in_array(null, $obstacles, true))
                <p class="mt-4 text-muted">
                    Margin berubah setelah biayanya dicatat?
                    <button type="button" class="link" x-data x-on:click="$dispatch('confirm', {
                        title: 'Hitung ulang harga klien?',
                        message: 'Semua harga klien di laporan ini dihitung lagi dengan margin yang sekarang tersimpan untuk tanggal biayanya. PDF yang sudah terbit tidak berubah.',
                        action: 'Hitung ulang',
                        tone: 'main',
                        run: () => $wire.calculateAgain(),
                    })">Hitung ulang harga klien</button>
                </p>
            @endif
        </section>
    @endif

    @if ($canIssue)
        <x-panel title="PDF yang sudah diterbitkan untuk klien">
            @if ($issued->isEmpty())
                <x-empty title="Belum ada PDF yang diterbitkan">Siapkan laporan, periksa pratinjau versi eksternal, lalu terbitkan. Berkasnya tersimpan di sini.</x-empty>
            @else
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Periode</th>
                            <th>Diterbitkan</th>
                            <th><span class="sr-only">Tindakan</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($issued as $entry)
                            <tr wire:key="issued-{{ $entry->id }}">
                                <td>
                                    <a href="{{ route('projects.documents.file', [$project, $entry->document_id, 1]) }}" target="_blank" rel="noopener" class="link">{{ $entry->number }}</a>
                                    <span class="block text-sm text-muted">{{ $reports[$entry->report]->title() }}{{ $entry->category ? ", {$entry->category->name}" : '' }}{{ $entry->search ? ", \"{$entry->search}\"" : '' }}</span>
                                </td>
                                <td data-label="Periode">{{ $entry->filter()->period() }}</td>
                                <td data-label="Diterbitkan">
                                    <span>{{ $entry->issued_at->translatedFormat('j M Y H.i') }}<span class="block text-sm text-muted">{{ $entry->issuer->name }}</span></span>
                                </td>
                                <td data-label="Revisi" class="desk:text-right">
                                    @if ($entry->replacedBy)
                                        <span class="text-sm text-muted">Diganti {{ $entry->replacedBy->number }}</span>
                                    @else
                                        <a href="{{ route('projects.reports.index', [$project, 'laporan' => $entry->report, ...$entry->filter()->toQuery(), 'revisi' => $entry->id]) }}" class="btn btn-small">Buat revisi</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $issued->links() }}
            @endif
        </x-panel>
    @endif
</div>

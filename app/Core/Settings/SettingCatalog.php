<?php

namespace App\Core\Settings;

use App\Core\Documents\UploadLimit;
use App\Core\ModuleRegistry\ModuleRegistry;
use App\Core\Numbering\NumberFormat;
use App\Core\Support\IndonesianNumber;
use InvalidArgumentException;

/**
 * Every setting the application knows: those of Core plus those declared by installed modules.
 */
final class SettingCatalog
{
    /** @var array<string, SettingDefinition>|null */
    private ?array $settings = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return list<SettingDefinition>
     */
    private function coreSettings(): array
    {
        return [
            new SettingDefinition(
                key: 'numbering.format',
                group: 'Dokumen',
                label: 'Format nomor dokumen',
                type: SettingType::Text,
                default: '{URUT}/{JENIS}/{PROYEK}/{BULAN}/{TAHUN}',
                hint: 'Bagian yang tersedia: {URUT}, {JENIS}, {PROYEK}, {BULAN} (angka romawi), dan {TAHUN}. Nomor urut mulai dari 001 setiap tahun, terpisah per jenis dan per proyek.',
                rules: [new NumberFormat],
            ),
            new SettingDefinition(
                key: 'documents.max_size',
                group: 'Dokumen',
                label: 'Ukuran berkas terbesar',
                type: SettingType::WholeNumber,
                default: 10,
                hint: 'Foto diperkecil dengan sendirinya sebelum diunggah. Server ini menerima paling besar '.IndonesianNumber::format(round(UploadLimit::serverBytes() / 1024 / 1024, 1), 1).' MB.',
                min: 1,
                max: 50,
                unit: 'MB',
            ),
            new SettingDefinition(
                key: 'notifications.email',
                group: 'Notifikasi',
                label: 'Kirim notifikasi lewat email',
                type: SettingType::YesNo,
                default: false,
                hint: 'Aktifkan setelah pengiriman email di hosting sudah dicoba. Notifikasi di dalam aplikasi selalu ada.',
            ),
        ];
    }

    /**
     * @return array<string, SettingDefinition>
     */
    public function all(): array
    {
        if ($this->settings !== null) {
            return $this->settings;
        }

        $this->settings = [];

        foreach ([$this->coreSettings(), ...array_map(fn ($module): array => $module->settings(), array_values($this->modules->all()))] as $settings) {
            foreach ($settings as $setting) {
                $this->settings[$setting->key] = $setting;
            }
        }

        return $this->settings;
    }

    public function get(string $key): SettingDefinition
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Setting [{$key}] is not defined.");
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * @return array<string, list<SettingDefinition>>
     */
    public function groups(bool $perProjectOnly = false): array
    {
        $groups = [];

        foreach ($this->all() as $setting) {
            if (! $perProjectOnly || $setting->perProject) {
                $groups[$setting->group][] = $setting;
            }
        }

        return $groups;
    }
}

<?php

namespace Database\Seeders;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Catalog\Actions\SaveItem;
use App\Core\Catalog\Actions\SetItemPrice;
use App\Core\Catalog\ItemKind;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Catalog\VendorType;
use App\Core\Documents\Actions\ChangeDocument;
use App\Core\Documents\Actions\UploadDocument;
use App\Core\Documents\DocumentCategory;
use App\Core\Documents\Models\Document;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Pricing\Actions\SetPricingRule;
use App\Core\Pricing\Models\PricingRule;
use App\Core\Pricing\PricingMethod;
use App\Core\Pricing\PricingTarget;
use App\Core\Projects\ClientType;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectFolder;
use App\Core\Projects\Models\ProjectMember;
use App\Core\Projects\ProjectStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Sample data for trying the application on a developer's computer. Every name is made up.
 */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'connexis-demo-1';

    public function run(ModuleActivation $modules): void
    {
        $owner = $this->account('Rama Pratama', 'admin@connexis.test');
        $owner->syncRoles([Role::fromDefault(DefaultRole::SuperAdministrator)]);

        $this->account('Sinta Wulandari', 'kantor@connexis.test')->syncRoles([Role::fromDefault(DefaultRole::CompanyAdministrator)]);
        $this->account('Hendra Saputra', 'keuangan@connexis.test')->syncRoles([Role::fromDefault(DefaultRole::FinanceOfficer)]);

        $this->account('Nanda Permata', 'hrd@connexis.test')->syncRoles([Role::fromDefault(DefaultRole::WorkforceAdministrator)]);

        $this->account('Teguh Santoso', 'alat@connexis.test')->syncRoles([Role::fromDefault(DefaultRole::EquipmentOfficer)]);

        $this->account('Fajar Nugroho', 'logistik@connexis.test')->syncRoles([Role::fromDefault(DefaultRole::LogisticsOfficer)]);

        $manager = $this->account('Bagus Setiawan', 'manajer@connexis.test');
        $supervisor = $this->account('Yusuf Anwar', 'pengawas@connexis.test');
        $warehouse = $this->account('Dewi Lestari', 'gudang@connexis.test');
        $officer = $this->account('Rizky Maulana', 'pengadaan@connexis.test');

        $shophouses = $this->project($owner, 'RUKO-TS', 'Ruko Taman Sari Blok C', ContractContext::Private,
            Client::query()->firstOrCreate(['name' => 'PT Contoh Graha Mandiri'], ['type' => ClientType::Private, 'contact_name' => 'Ibu Ratna', 'phone' => '021 555 0101']),
            ['location' => 'Bekasi', 'starts_on' => today()->subMonths(3)->startOfMonth(), 'ends_on' => today()->addMonths(4)->endOfMonth(), 'status' => ProjectStatus::Active]);

        $school = $this->project($owner, 'SDN-04', 'Rehabilitasi SDN 04 Contoh', ContractContext::GovernmentSelfManaged,
            Client::query()->firstOrCreate(['name' => 'Dinas Pendidikan Kota Contoh'], ['type' => ClientType::Government, 'contact_name' => 'Bapak Anton']),
            ['location' => 'Depok', 'starts_on' => today()->subMonths(5), 'ends_on' => today()->subDays(6), 'status' => ProjectStatus::Active]);

        $this->project($owner, 'GDG-CKR', 'Gudang Logistik Cikarang', ContractContext::Private,
            Client::query()->firstOrCreate(['name' => 'CV Contoh Niaga'], ['type' => ClientType::Private]),
            ['location' => 'Cikarang', 'starts_on' => today()->addWeeks(3), 'ends_on' => null, 'status' => ProjectStatus::Planned]);

        $folder = ProjectFolder::query()->firstOrCreate(['name' => 'Revitalisasi Sekolah Alam Contoh']);
        $foundation = Client::query()->firstOrCreate(['name' => 'Yayasan Sekolah Alam Contoh'], ['type' => ClientType::Private, 'contact_name' => 'Ibu Laras']);
        $primary = $this->project($owner, 'ALAM-SD', 'Revitalisasi SD Sekolah Alam Contoh', ContractContext::Private, $foundation,
            ['project_folder_id' => $folder->id, 'location' => 'Bogor', 'starts_on' => today()->subMonth()->startOfMonth(), 'ends_on' => today()->addMonths(3)->endOfMonth(), 'status' => ProjectStatus::Active]);
        $this->project($owner, 'ALAM-SMP', 'Revitalisasi SMP Sekolah Alam Contoh', ContractContext::Private, $foundation,
            ['project_folder_id' => $folder->id, 'location' => 'Bogor', 'starts_on' => today()->addMonth()->startOfMonth(), 'ends_on' => today()->addMonths(6)->endOfMonth(), 'status' => ProjectStatus::Planned]);

        foreach ([
            [$primary, $manager, DefaultRole::ProjectManager],
            [$shophouses, $manager, DefaultRole::ProjectManager],
            [$shophouses, $supervisor, DefaultRole::SiteSupervisor],
            [$shophouses, $warehouse, DefaultRole::WarehouseOfficer],
            [$shophouses, $officer, DefaultRole::ProcurementOfficer],
            [$school, $manager, DefaultRole::ProjectManager],
        ] as [$project, $user, $role]) {
            ProjectMember::query()->firstOrCreate([
                'project_id' => $project->id,
                'user_id' => $user->id,
                'role_id' => Role::fromDefault($role)->id,
            ]);
        }

        Project::query()->whereIn('code', ['RUKO-TS', 'SDN-04', 'GDG-CKR', 'ALAM-SD', 'ALAM-SMP'])->get()->each($modules->activateDefaults(...));

        if (Item::query()->doesntExist()) {
            $this->catalog($owner, $shophouses);
        }

        // Added later than the other margins, so a computer that was seeded before gets them too.
        foreach (['workforce' => '12', 'logistics' => '10'] as $module => $margin) {
            if (PricingRule::query()->whereNull('project_id')->where('module', $module)->doesntExist()) {
                app(SetPricingRule::class)->handle($owner, null, PricingTarget::module($module), PricingMethod::Percentage, $margin, today()->startOfYear());
            }
        }

        if (Document::query()->doesntExist()) {
            $this->documents($shophouses, $owner, $manager, $supervisor);
        }

        $this->call([MaterialDemoSeeder::class, WorkforceDemoSeeder::class, EquipmentDemoSeeder::class, LogisticsDemoSeeder::class]);
    }

    /**
     * Items with their reference prices, and the margins for the client.
     */
    private function catalog(User $owner, Project $project): void
    {
        $vendors = [
            'store' => Vendor::query()->create(['name' => 'TB Contoh Jaya', 'type' => VendorType::Supplier, 'contact_name' => 'Bapak Slamet', 'phone' => '021 555 0110']),
        ];
        Vendor::query()->create(['name' => 'CV Contoh Alat Berat', 'type' => VendorType::EquipmentRental, 'phone' => '021 555 0120']);
        Vendor::query()->create(['name' => 'Contoh Trans', 'type' => VendorType::Transport, 'phone' => '021 555 0130']);

        $categories = [];

        foreach ([
            'Semen dan beton' => ItemKind::MainMaterial,
            'Besi dan baja' => ItemKind::MainMaterial,
            'Agregat' => ItemKind::MainMaterial,
            'Bahan bekisting' => ItemKind::SupportingMaterial,
            'Alat berat' => ItemKind::Equipment,
        ] as $name => $kind) {
            $categories[$name] = ItemCategory::query()->create(['name' => $name, 'kind' => $kind]);
        }

        foreach ([
            ['Semen Portland 50 kg', 'Semen dan beton', 'sak', '68000', 'store'],
            ['Besi beton ulir D13, 12 m', 'Besi dan baja', 'batang', '142500', 'store'],
            ['Pasir cor', 'Agregat', 'm³', '315000', 'store'],
            ['Paku 7 cm', 'Bahan bekisting', 'kg', '21500', 'store'],
        ] as [$name, $category, $unit, $price, $vendor]) {
            $item = app(SaveItem::class)->handle(null, [
                'code' => null,
                'name' => $name,
                'item_category_id' => $categories[$category]->id,
                'unit_id' => Unit::query()->where('symbol', $unit)->firstOrFail()->id,
                'tracking' => ItemTracking::Quantity->value,
                'specification' => null,
                'is_active' => true,
            ], $unit === 'sak' ? [Unit::query()->where('symbol', 'ton')->firstOrFail()->id => '20'] : []);
            app(SetItemPrice::class)->handle($owner, $item, $price, today()->subMonths(3)->startOfMonth(), $vendors[$vendor]);
        }

        app(SetPricingRule::class)->handle($owner, null, PricingTarget::module('material'), PricingMethod::Percentage, '10', today()->startOfYear());
        app(SetPricingRule::class)->handle($owner, null, PricingTarget::module('equipment'), PricingMethod::Percentage, '15', today()->startOfYear());
        app(SetPricingRule::class)->handle($owner, $project, PricingTarget::category($categories['Besi dan baja']), PricingMethod::Percentage, '8', today()->subMonth()->startOfMonth());
    }

    /**
     * One approved contract, one document that waits for the project manager, and one draft.
     */
    private function documents(Project $project, User $owner, User $manager, User $supervisor): void
    {
        $contract = $this->document($manager, $project, 'Kontrak induk pekerjaan struktur', DocumentCategory::Contract, 'SPK/014/2026');
        app(ChangeDocument::class)->submitForApproval($manager, $contract);
        app(DecideApproval::class)->approve($owner, $contract->approvalRequests()->firstOrFail()->id, 1);

        app(ChangeDocument::class)->submitForApproval($supervisor, $this->document($supervisor, $project, 'Berita acara pengukuran awal', DocumentCategory::Minutes));
        $this->document($supervisor, $project, 'Gambar kerja kolom dan balok', DocumentCategory::Drawing, 'ST-03');
    }

    private function document(User $author, Project $project, string $title, DocumentCategory $category, ?string $referenceNumber = null): Document
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'connexis');
        file_put_contents($path, $this->pdf($title));

        try {
            return app(UploadDocument::class)->handle($author, $project, [
                'title' => $title,
                'category' => $category,
                'confidentiality' => $category->defaultConfidentiality(),
                'reference_number' => $referenceNumber,
                'document_date' => today()->subWeeks(2)->toDateString(),
            ], new UploadedFile($path, Str::slug($title).'.pdf', 'application/pdf', test: true));
        } finally {
            @unlink($path);
        }
    }

    /**
     * A one-page PDF that says it is only an example.
     */
    private function pdf(string $title): string
    {
        $text = "BT /F1 20 Tf 60 760 Td ({$title}) Tj /F1 12 Tf 0 -28 Td (Dokumen contoh untuk mencoba CONNEXIS.) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $content = "%PDF-1.4\n";
        $offsets = '';

        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($content));
            $content .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        return $content."xref\n0 6\n0000000000 65535 f \n{$offsets}trailer << /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($content)."\n%%EOF";
    }

    private function account(string $name, string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => self::PASSWORD]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function project(User $owner, string $code, string $name, ContractContext $context, Client $client, array $details): Project
    {
        $project = Project::query()->firstOrNew(['code' => $code]);

        if (! $project->exists) {
            $project->fill([...$details, 'name' => $name, 'client_id' => $client->id, 'contract_context' => $context]);
            $project->forceFill(['created_by' => $owner->id])->save();
        }

        return $project;
    }
}

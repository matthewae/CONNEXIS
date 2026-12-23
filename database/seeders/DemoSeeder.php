<?php

namespace Database\Seeders;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\ClientType;
use App\Core\Projects\ContractContext;
use App\Core\Projects\Models\Client;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Core\Projects\ProjectStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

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

        $manager = $this->account('Bagus Setiawan', 'manajer@connexis.test');
        $supervisor = $this->account('Yusuf Anwar', 'pengawas@connexis.test');
        $warehouse = $this->account('Dewi Lestari', 'gudang@connexis.test');

        $shophouses = $this->project($owner, 'RUKO-TS', 'Ruko Taman Sari Blok C', ContractContext::Private,
            Client::query()->firstOrCreate(['name' => 'PT Contoh Graha Mandiri'], ['type' => ClientType::Private, 'contact_name' => 'Ibu Ratna', 'phone' => '021 555 0101']),
            ['location' => 'Bekasi', 'starts_on' => today()->subMonths(3)->startOfMonth(), 'ends_on' => today()->addMonths(4)->endOfMonth(), 'status' => ProjectStatus::Active]);

        $school = $this->project($owner, 'SDN-04', 'Rehabilitasi SDN 04 Contoh', ContractContext::GovernmentSelfManaged,
            Client::query()->firstOrCreate(['name' => 'Dinas Pendidikan Kota Contoh'], ['type' => ClientType::Government, 'contact_name' => 'Bapak Anton']),
            ['location' => 'Depok', 'starts_on' => today()->subMonths(5), 'ends_on' => today()->subDays(6), 'status' => ProjectStatus::Active]);

        $this->project($owner, 'GDG-CKR', 'Gudang Logistik Cikarang', ContractContext::Private,
            Client::query()->firstOrCreate(['name' => 'CV Contoh Niaga'], ['type' => ClientType::Private]),
            ['location' => 'Cikarang', 'starts_on' => today()->addWeeks(3), 'ends_on' => null, 'status' => ProjectStatus::Planned]);

        foreach ([
            [$shophouses, $manager, DefaultRole::ProjectManager],
            [$shophouses, $supervisor, DefaultRole::SiteSupervisor],
            [$shophouses, $warehouse, DefaultRole::WarehouseOfficer],
            [$school, $manager, DefaultRole::ProjectManager],
        ] as [$project, $user, $role]) {
            ProjectMember::query()->firstOrCreate([
                'project_id' => $project->id,
                'user_id' => $user->id,
                'role_id' => Role::fromDefault($role)->id,
            ]);
        }

        Project::query()->whereIn('code', ['RUKO-TS', 'SDN-04', 'GDG-CKR'])->get()->each($modules->activateDefaults(...));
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

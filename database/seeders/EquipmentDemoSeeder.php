<?php

namespace Database\Seeders;

use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Approvable;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Catalog\Actions\SaveItem;
use App\Core\Catalog\ItemKind;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\ItemCategory;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\ChargeRental;
use App\Modules\Equipment\Actions\ReceiveRental;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\Actions\RegisterUnits;
use App\Modules\Equipment\Actions\SaveRental;
use App\Modules\Equipment\Actions\SetEquipmentRate;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UsageChange;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageState;
use App\Modules\Procurement\Actions\SaveRequisition;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sample equipment: a small store of the company, units in one project, and two rentals. Everything goes
 * through the same actions as on the screen, on the day on which it would have been recorded.
 */
class EquipmentDemoSeeder extends Seeder
{
    /** Name, category, units in the store, price per unit, and internal rate per day. */
    private const OWNED = [
        ['Molen beton 350 L', 'Alat kerja', 3, '16500000', '175000'],
        ['Vibrator beton', 'Alat kerja', 4, '4200000', '85000'],
        ['Stamper kodok', 'Alat kerja', 1, '18750000', '160000'],
        ['Genset 5 kVA', 'Alat kerja', 1, '9800000', '120000'],
    ];

    private const RENTED = ['Excavator PC200', 'Concrete pump'];

    private Project $project;

    private User $owner;

    private User $officer;

    private User $supervisor;

    private User $buyer;

    private User $manager;

    private User $finance;

    public function run(): void
    {
        if (EquipmentUnit::query()->exists()) {
            return;
        }

        $this->project = Project::query()->where('code', 'RUKO-TS')->firstOrFail();
        $this->owner = $this->user('admin');
        $this->officer = $this->user('alat');
        $this->supervisor = $this->user('pengawas');
        $this->buyer = $this->user('pengadaan');
        $this->manager = $this->user('manajer');
        $this->finance = $this->user('keuangan');

        try {
            DB::transaction(function (): void {
                $items = $this->catalog();
                $this->store($items);
                $this->sendToProject();
                $rental = $this->rentExcavator($items['Excavator PC200']);
                $this->usage();
                $this->eventsOfThisWeek($rental);
                $this->waitingWork($items);
            });
        } catch (BusinessRuleViolation $e) {
            $this->command->warn("Contoh alat dilewati: {$e->getMessage()}");
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * @return array<string, Item>
     */
    private function catalog(): array
    {
        $items = [];
        $categories = [];

        foreach (['Alat kerja', 'Alat berat'] as $name) {
            $categories[$name] = ItemCategory::query()->firstOrCreate(['name' => $name], ['kind' => ItemKind::Equipment]);
        }

        foreach ([...array_column(self::OWNED, 1, 0), ...array_fill_keys(self::RENTED, 'Alat berat')] as $name => $category) {
            $items[$name] = Item::query()->where('name', $name)->first() ?? app(SaveItem::class)->handle(null, [
                'code' => null,
                'name' => $name,
                'item_category_id' => $categories[$category]->id,
                'unit_id' => Unit::query()->where('symbol', 'unit')->firstOrFail()->id,
                'tracking' => ItemTracking::Unit->value,
                'specification' => null,
                'is_active' => true,
            ], []);
        }

        return $items;
    }

    /**
     * @param  array<string, Item>  $items
     */
    private function store(array $items): void
    {
        $this->on(24);

        foreach (self::OWNED as [$name, , $count, $price, $rate]) {
            app(RegisterUnits::class)->handle($this->owner, null, [
                'item_id' => $items[$name]->id, 'moved_on' => today(), 'condition' => UnitCondition::Good,
                'description' => null, 'notes' => null, 'acquisition_cost' => $price,
            ], array_map(fn (int $number): string => strtoupper(substr($name, 0, 3)).'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), range(1, $count)));
            app(SetEquipmentRate::class)->handle($this->finance, $items[$name], $rate, RateBasis::Day, today()->startOfMonth());
        }
    }

    private function sendToProject(): void
    {
        $this->on(20);
        $units = [...$this->units('Molen beton 350 L', 2), ...$this->units('Vibrator beton', 2), ...$this->units('Stamper kodok', 1)];
        $this->move($this->officer, MovementType::Transfer, null, $units, ['to_project_id' => $this->project->id, 'handed_by' => $this->officer->name, 'received_by' => $this->supervisor->name]);
    }

    /**
     * Rented by the hour, so that its cost follows the daily sheets.
     */
    private function rentExcavator(Item $excavator): EquipmentRental
    {
        $this->on(14);
        $requested = $this->request('Galian pondasi belakang', [[$excavator, '1']]);
        $this->approve($requested);
        $rental = $this->rental($requested->items()->sole(), today()->addDays(5), today()->addDays(35), ['duration' => '120', 'rate' => '450000', 'rate_basis' => RateBasis::Hour], '6000000', TaxMode::Exclusive);
        $this->approve($rental);

        $this->on(9);
        app(ReceiveRental::class)->handle($this->supervisor, $rental, [
            'moved_on' => today(), 'handed_by' => 'Sopir CV Contoh Alat Berat', 'received_by' => $this->supervisor->name, 'notes' => null,
        ], [['line_id' => $rental->items()->sole()->id, 'serial_number' => 'PC200-8M0', 'condition' => UnitCondition::Good]]);

        return $rental;
    }

    /**
     * Working days of the last nine days, except Sundays, yesterday, and today.
     */
    private function usage(): void
    {
        for ($daysAgo = 9; $daysAgo >= 2; $daysAgo--) {
            $this->on($daysAgo);

            if (today()->isSunday()) {
                continue;
            }

            $changes = [];

            foreach ($this->onSite() as $index => $unit) {
                $isExcavator = $unit->item->name === 'Excavator PC200';
                $entry = match (true) {
                    $isExcavator && $daysAgo === 4 => new UsageEntry(UsageState::Broken, notes: 'Selang hidrolik bocor'),
                    $isExcavator => new UsageEntry(UsageState::Used, $daysAgo % 2 === 0 ? '7.5' : '6'),
                    ($index + $daysAgo) % 4 === 0 => new UsageEntry(UsageState::Idle),
                    ($index + $daysAgo) % 5 === 0 => new UsageEntry(UsageState::HalfDay, notes: 'Hujan sejak siang'),
                    default => new UsageEntry(UsageState::Used),
                };
                $changes[] = new UsageChange($unit->id, null, $entry);
            }

            app(RecordUsage::class)->handle($this->supervisor, $this->project, today(), $changes);
        }
    }

    private function eventsOfThisWeek(EquipmentRental $rental): void
    {
        $this->on(2);
        $vibrator = $this->onSite()->firstOrFail(fn (EquipmentUnit $unit): bool => $unit->item->name === 'Vibrator beton');
        $stamper = $this->onSite()->firstOrFail(fn (EquipmentUnit $unit): bool => $unit->item->name === 'Stamper kodok');
        $this->move($this->supervisor, MovementType::Issue, $this->project, [$vibrator], ['received_by' => 'Mandor Slamet', 'due_on' => today()->addDay()]);
        $this->move($this->supervisor, MovementType::Repair, $this->project, [$stamper], ['received_by' => 'Bengkel Contoh Teknik', 'notes' => 'Mesin sulit dinyalakan'], UnitCondition::LightDamage);

        $line = $rental->items()->sole();
        $until = today()->subDays(3);
        app(ChargeRental::class)->handle($this->finance, $line, $until, app(RentalProposals::class)->for($line, $until)->quantity ?? '0', null);
    }

    /**
     * Something to do for everyone: a request that the store can deliver, and a rental to approve.
     *
     * @param  array<string, Item>  $items
     */
    private function waitingWork(array $items): void
    {
        $this->on(0);
        $request = $this->request('Pengecoran pelat lantai 2', [[$items['Vibrator beton'], '1'], [$items['Concrete pump'], '1']]);
        $this->approve($request);
        $pump = $request->items()->where('item_id', $items['Concrete pump']->id)->sole();
        $this->rental($pump, today()->addDays(4), today()->addDays(5), ['duration' => '2', 'rate' => '3500000', 'rate_basis' => RateBasis::Day], '0', TaxMode::None);
    }

    /**
     * @param  non-empty-list<array{Item, string}>  $wanted
     */
    private function request(string $purpose, array $wanted): Requisition
    {
        return app(SaveRequisition::class)->handle($this->supervisor, $this->project, null, [
            'purpose' => $purpose, 'needed_on' => today()->addDays(4)->toDateString(), 'notes' => null,
        ], array_map(fn (array $line): array => ['item_id' => $line[0]->id, 'unit_id' => $line[0]->unit_id, 'quantity' => $line[1], 'notes' => null], $wanted), submit: true);
    }

    /**
     * @param  array{duration: string, rate: string, rate_basis: RateBasis}  $price
     */
    private function rental(RequisitionItem $requested, Carbon $from, Carbon $until, array $price, string $mobilization, TaxMode $taxMode): EquipmentRental
    {
        return app(SaveRental::class)->handle($this->buyer, $this->project, null, [
            'vendor_id' => Vendor::query()->where('name', 'CV Contoh Alat Berat')->firstOrFail()->id,
            'starts_on' => $from, 'ends_on' => $until, 'delivery_address' => $this->project->location,
            'terms' => 'Operator dari vendor. Solar ditanggung penyewa.', 'mobilization_cost' => $mobilization, 'tax_mode' => $taxMode,
        ], [[...$price, 'requisition_item_id' => $requested->id, 'item_id' => $requested->item_id, 'quantity' => 1, 'notes' => null]], submit: true);
    }

    /**
     * @param  array<array-key, EquipmentUnit>  $units
     * @param  array{to_project_id?: int, handed_by?: string, received_by?: string, due_on?: Carbon, notes?: string}  $details
     */
    private function move(User $actor, MovementType $type, ?Project $place, array $units, array $details, UnitCondition $condition = UnitCondition::Good): void
    {
        app(RecordMovement::class)->handle($actor, $type, $place, ['moved_on' => today(), ...$details], array_map(
            fn (EquipmentUnit $unit): array => ['unit_id' => $unit->id, 'condition' => $condition, 'notes' => null],
            array_values($units) ?: throw new BusinessRuleViolation('Tidak ada unit contoh.'),
        ));
    }

    /**
     * Units in the store of the company.
     *
     * @return list<EquipmentUnit>
     */
    private function units(string $name, int $count): array
    {
        return array_values(EquipmentUnit::query()->whereNull('project_id')->whereRelation('item', 'name', $name)->orderBy('id')->limit($count)->get()->all());
    }

    /**
     * @return Collection<int, EquipmentUnit>
     */
    private function onSite(): Collection
    {
        return EquipmentUnit::query()->whereBelongsTo($this->project)->with('item')->orderBy('id')->get();
    }

    /**
     * Let every step of the flow approve.
     */
    private function approve(Model&Approvable $subject): void
    {
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $subject)->latest('id')->firstOrFail();

        foreach ([$this->manager, $this->finance] as $index => $approver) {
            if ($index < count($request->steps)) {
                app(DecideApproval::class)->approve($approver, $request->id, $index + 1);
            }
        }

        $subject->refresh();
    }

    private function on(int $daysAgo): void
    {
        Carbon::setTestNow();
        Carbon::setTestNow(today()->subDays($daysAgo)->setTime(16, 30));
    }

    private function user(string $name): User
    {
        return User::query()->where('email', "{$name}@connexis.test")->firstOrFail();
    }
}

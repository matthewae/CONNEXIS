<?php

namespace Tests\Feature\Equipment;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\ItemTracking;
use App\Core\Catalog\Models\Item;
use App\Core\Catalog\Models\Vendor;
use App\Core\Costing\Models\CostEntry;
use App\Core\Notifications\UserNotice;
use App\Core\Projects\Models\Project;
use App\Core\Settings\Actions\ChangeSetting;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Equipment\Actions\CancelMovement;
use App\Modules\Equipment\Actions\ChangeRental;
use App\Modules\Equipment\Actions\ChargeRental;
use App\Modules\Equipment\Actions\ReceiveRental;
use App\Modules\Equipment\Actions\RecordMovement;
use App\Modules\Equipment\Actions\RecordUsage;
use App\Modules\Equipment\CheckRentalEnds;
use App\Modules\Equipment\Livewire\RentalArrival;
use App\Modules\Equipment\Livewire\RentalForm;
use App\Modules\Equipment\Livewire\RentalIndex;
use App\Modules\Equipment\Livewire\RentalShow;
use App\Modules\Equipment\Livewire\SiteIndex;
use App\Modules\Equipment\Models\EquipmentMovement;
use App\Modules\Equipment\Models\EquipmentRental;
use App\Modules\Equipment\Models\EquipmentRentalCharge;
use App\Modules\Equipment\Models\EquipmentUnit;
use App\Modules\Equipment\MovementType;
use App\Modules\Equipment\Ownership;
use App\Modules\Equipment\Queries\RentalProposals;
use App\Modules\Equipment\RateBasis;
use App\Modules\Equipment\RentalStatus;
use App\Modules\Equipment\UnitCondition;
use App\Modules\Equipment\UnitStatus;
use App\Modules\Equipment\UsageChange;
use App\Modules\Equipment\UsageEntry;
use App\Modules\Equipment\UsageState;
use App\Modules\Procurement\Contracts\RequestFulfilment;
use App\Modules\Procurement\Contracts\TaxMode;
use App\Modules\Procurement\Models\Requisition;
use App\Modules\Procurement\Models\RequisitionItem;
use App\Modules\Procurement\RequisitionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\ReadsPdf;
use Tests\TestCase;

class RentalTest extends TestCase
{
    use ReadsPdf;

    private Project $project;

    private User $buyer;

    private User $manager;

    private User $finance;

    private User $supervisor;

    private Item $excavator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->buyer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->excavator = Item::factory()->create(['name' => 'Ekskavator PC200', 'tracking' => ItemTracking::Unit]);
    }

    private function request(string $count): RequisitionItem
    {
        return Requisition::factory()->for($this->project)->approved()->withItem($this->excavator, $count)->create()->items()->sole();
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $data
     */
    private function fill(array $line = [], array $data = [], ?EquipmentRental $rental = null): Testable
    {
        return Livewire::actingAs($this->buyer)->test(RentalForm::class, ['project' => $this->project, 'rental' => $rental])->set([
            'vendor_id' => (string) Vendor::factory()->create()->id,
            'starts_on' => today()->subDays(10)->toDateString(),
            'ends_on' => today()->addDays(20)->toDateString(),
            'mobilization_cost' => '0',
            'lines' => [[
                'key' => 'a', 'source' => "item-{$this->excavator->id}", 'quantity' => '2', 'duration' => '1', 'unit_price' => '30.000.000', 'rate_basis' => 'month', 'notes' => '', ...$line,
            ]],
            ...$data,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rental(int $quantity = 1, string $rate = '1000000', RateBasis $basis = RateBasis::Day, array $attributes = [], RentalStatus $status = RentalStatus::Approved): EquipmentRental
    {
        return EquipmentRental::factory()->for($this->project)->status($status)->withLine($this->excavator, $quantity, $rate, $basis)->create($attributes);
    }

    private function arrive(EquipmentRental $rental, int $count = 1, ?Carbon $on = null, ?User $user = null): EquipmentMovement
    {
        return app(ReceiveRental::class)->handle($user ?? $this->supervisor, $rental, [
            'moved_on' => $on ?? today()->subDays(9), 'handed_by' => 'Sopir', 'received_by' => 'Pengawas', 'notes' => null,
        ], array_fill(0, $count, ['line_id' => $rental->items()->sole()->id, 'serial_number' => null, 'condition' => UnitCondition::Good]));
    }

    private function move(MovementType $type, EquipmentUnit $unit, Carbon $on): EquipmentMovement
    {
        return app(RecordMovement::class)->handle($this->supervisor, $type, $this->project, ['moved_on' => $on, 'notes' => 'Selesai'], [['unit_id' => $unit->id, 'condition' => UnitCondition::Good, 'notes' => null]]);
    }

    private function charge(EquipmentRental $rental, ?Carbon $until = null, ?string $quantity = null, ?string $notes = null, ?User $user = null): EquipmentRentalCharge
    {
        $line = $rental->items()->sole();
        $until ??= today();

        return app(ChargeRental::class)->handle($user ?? $this->buyer, $line, $until, $quantity ?? app(RentalProposals::class)->for($line, $until)->quantity, $notes);
    }

    private function cost(): string
    {
        return number_format((float) CostEntry::query()->sum('total_cost'), 2, '.', '');
    }

    public function test_a_rental_is_stored_submitted_and_approved_in_two_steps(): void
    {
        $this->fill(data: ['mobilization_cost' => '5.000.000', 'tax_mode' => 'exclusive'])->call('save', submit: true)->assertHasNoErrors()->assertRedirect();

        $rental = EquipmentRental::query()->sole();
        $this->assertSame(['65000000.00', '7150000.00', '72150000.00', RentalStatus::Pending], [$rental->subtotal, $rental->tax_total, $rental->grand_total, $rental->status]);
        $request = ApprovalRequest::query()->sole();
        app(DecideApproval::class)->approve($this->manager, $request->id, 1);
        $this->assertSame(RentalStatus::Pending, $rental->refresh()->status);
        app(DecideApproval::class)->approve($this->finance, $request->id, 2);
        $this->assertSame(RentalStatus::Approved, $rental->refresh()->status);
    }

    public function test_a_rejected_or_withdrawn_rental_can_be_corrected(): void
    {
        $this->fill()->call('save', submit: true);
        $rental = EquipmentRental::query()->sole();
        $latest = fn (): ApprovalRequest => ApprovalRequest::query()->latest('id')->firstOrFail();

        app(DecideApproval::class)->reject($this->manager, $latest()->id, 1, 'Terlalu mahal');
        $this->assertSame(RentalStatus::Rejected, $rental->refresh()->status);

        $this->fill(['quantity' => '1'], rental: $rental)->call('save', submit: true)->assertHasNoErrors();
        $this->assertSame('30000000.00', $rental->refresh()->subtotal);
        app(WithdrawApproval::class)->handle($this->buyer, $latest()->id);
        $this->assertSame(RentalStatus::Draft, $rental->refresh()->status);
        $this->assertStringContainsString('1 unit x 1 bulan x Rp30.000.000', json_encode(AuditLog::query()->where('subject_type', 'equipment_rental')->pluck('after')));
    }

    public function test_a_rental_needs_complete_lines_and_dates_in_order(): void
    {
        $this->fill(['quantity' => '0', 'unit_price' => '', 'duration' => '0'], ['ends_on' => today()->subMonth()->toDateString()])
            ->call('save')->assertHasErrors(['lines.0.quantity', 'lines.0.unit_price', 'lines.0.duration', 'ends_on']);
        $this->fill(['source' => 'item-'.Item::factory()->create()->id])->call('save')->assertHasErrors('lines.0.source');

        $this->assertSame(0, EquipmentRental::query()->count());
    }

    public function test_only_people_who_order_rentals_and_see_prices_write_them(): void
    {
        foreach ([$this->supervisor, $this->manager, $this->finance] as $user) {
            $this->actingAs($user)->get(route('equipment.rentals.create', $this->project))->assertForbidden();
        }

        $rental = $this->rental(rate: '7654321', status: RentalStatus::Running);
        $officer = $this->memberOf($this->project, DefaultRole::EquipmentOfficer);
        Livewire::actingAs($officer)->test(RentalShow::class, ['project' => $this->project, 'rental' => $rental])->assertOk()->assertDontSee('7.654.321')->assertDontSeeText('Rp');
        Livewire::actingAs($officer)->test(RentalIndex::class, ['project' => $this->project])->assertSee($rental->number)->assertDontSeeText('Rp');
        Livewire::actingAs($this->manager)->test(RentalShow::class, ['project' => $this->project, 'rental' => $rental])->assertSee('7.654.321');
        $this->actingAs($this->supervisor)->get(route('equipment.rentals.show', [$this->project, $rental]))->assertForbidden();
    }

    public function test_a_rental_reserves_the_request_and_fulfils_it_when_the_units_arrive(): void
    {
        $requested = $this->request('2');
        $open = fn (): int => array_sum(array_column(app(RequestFulfilment::class)->open($this->project), 'count'));
        Livewire::actingAs($this->buyer)->withQueryParams(['permintaan' => $requested->requisition_id])->test(RentalForm::class, ['project' => $this->project])
            ->assertSet('lines.0.source', "request-{$requested->id}")->assertSet('lines.0.quantity', '2');

        $this->fill(['source' => "request-{$requested->id}"])->call('save')->assertHasNoErrors();
        $this->assertSame(0, $open());
        $this->assertSame(RequisitionStatus::Purchasing, $requested->requisition->refresh()->status);

        $rental = EquipmentRental::query()->sole();
        $rental->update(['status' => RentalStatus::Approved]);
        $movement = $this->arrive($rental, 2);
        $this->assertSame(RequisitionStatus::Completed, $requested->requisition->refresh()->status);

        app(CancelMovement::class)->handle($this->manager, $movement, 'Salah proyek');
        $this->assertSame([RequisitionStatus::Purchasing, RentalStatus::Approved], [$requested->requisition->refresh()->status, $rental->refresh()->status]);

        app(ChangeRental::class)->cancel($this->buyer, $rental, 'Vendor batal');
        $this->assertSame(2, $open());
    }

    public function test_the_same_request_is_not_rented_twice(): void
    {
        $requested = $this->request('2');
        $this->fill(['source' => "request-{$requested->id}", 'quantity' => '3'])->call('save')->assertDispatched('toast', type: 'error');
        $this->assertSame(0, EquipmentRental::query()->count());
    }

    public function test_arrival_registers_rented_units_and_pays_the_mobilization_once(): void
    {
        $rental = $this->rental(3, attributes: ['mobilization_cost' => '4000000']);
        $line = $rental->items()->sole();

        $page = Livewire::actingAs($this->supervisor)->test(RentalArrival::class, ['project' => $this->project, 'rental' => $rental])
            ->assertSee('Ekskavator PC200')->assertDontSeeText('Rp')
            ->set(["rows.{$line->id}-2.arrived" => false, "rows.{$line->id}-0.serial_number" => 'KMT-01', 'moved_on' => today()->subDay()->toDateString()])
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $this->arrive($rental, 1, today());

        $units = EquipmentUnit::query()->orderBy('id')->get();
        $this->assertSame([3, 'KMT-01'], [$units->count(), $units->first()->serial_number]);
        $this->assertTrue($units->every(fn (EquipmentUnit $unit): bool => $unit->ownership === Ownership::Rented && $unit->project_id === $this->project->id));
        $this->assertSame(RentalStatus::Running, $rental->refresh()->status);
        $cost = CostEntry::query()->sole();
        $this->assertSame(['Mobilisasi alat, kali', '4000000.00', true], [$cost->description, $cost->total_cost, $cost->is_chargeable]);
        $this->assertThrows(fn () => $this->arrive($rental, 1, today()), BusinessRuleViolation::class, 'sudah datang semua');
    }

    public function test_nothing_arrives_before_approval_or_without_permission(): void
    {
        $rental = $this->rental(status: RentalStatus::Pending);

        $this->assertThrows(fn () => $this->arrive($rental), BusinessRuleViolation::class);
        $this->actingAs($this->supervisor)->get(route('equipment.rentals.receive', [$this->project, $rental]))->assertNotFound();
        $rental->update(['status' => RentalStatus::Approved]);
        $this->assertThrows(fn () => $this->arrive($rental, user: $this->buyer), AuthorizationException::class);
        $this->assertSame(0, EquipmentUnit::query()->count());
    }

    public function test_rent_runs_every_day_on_site_whether_the_unit_works_or_not(): void
    {
        $rental = $this->rental(2);
        $this->arrive($rental, 2, today()->subDays(9));
        $this->move(MovementType::ReturnToVendor, EquipmentUnit::query()->firstOrFail(), today()->subDays(5));

        $proposal = app(RentalProposals::class)->for($rental->items()->sole());
        $this->assertSame(['15.00', 15], [$proposal->quantity, $proposal->days()]);

        $this->charge($rental, today()->subDays(3));
        $this->assertSame('12000000.00', $this->cost());
        $this->charge($rental);

        $this->assertSame('15000000.00', $this->cost());
        $this->assertSame('Ekskavator PC200, hari', CostEntry::query()->firstOrFail()->description);
        $this->assertThrows(fn () => $this->charge($rental, today(), '1'), BusinessRuleViolation::class, 'sudah dicatat semua');
    }

    public function test_months_are_thirty_days_and_weeks_seven(): void
    {
        $rental = $this->rental(rate: '30000000', basis: RateBasis::Month);
        $this->arrive($rental, on: today()->subDays(9));
        $this->assertSame('0.33', app(RentalProposals::class)->for($rental->items()->sole())->quantity);

        $rental->items()->update(['rate_basis' => RateBasis::Week]);
        $this->assertSame('1.43', app(RentalProposals::class)->for($rental->items()->sole())->quantity);
    }

    public function test_a_rate_per_hour_counts_the_hours_on_the_daily_sheets(): void
    {
        $rental = $this->rental(rate: '500000', basis: RateBasis::Hour);
        $this->arrive($rental, on: today()->subDays(2));
        $unit = EquipmentUnit::query()->sole();
        $record = fn (?UsageEntry $before, UsageEntry $after, Carbon $on) => app(RecordUsage::class)->handle($this->supervisor, $this->project, $on, [new UsageChange($unit->id, $before, $after)]);
        $record(null, new UsageEntry(UsageState::Used, '7.5'), today()->subDays(2));
        $record(null, new UsageEntry(UsageState::Idle), today()->subDay());

        $this->charge($rental, today()->subDay());

        $this->assertSame('3750000.00', $this->cost());
        $this->assertThrows(fn () => $record(new UsageEntry(UsageState::Used, '7.5'), new UsageEntry(UsageState::Used, '8'), today()->subDays(2)), BusinessRuleViolation::class, 'Biaya sewa');
    }

    public function test_another_quantity_than_counted_needs_a_reason(): void
    {
        $rental = $this->rental();
        $this->arrive($rental);
        $page = Livewire::actingAs($this->buyer)->test(RentalShow::class, ['project' => $this->project, 'rental' => $rental])
            ->call('openCharge', $rental->items()->sole()->id)->assertSet('charge_quantity', '10')
            ->set('charge_until', today()->subDays(5)->toDateString())->assertSet('charge_quantity', '5')
            ->set('charge_quantity', '4');

        $page->call('charge')->assertDispatched('toast', type: 'error');
        $this->assertSame('0.00', $this->cost());
        $page->set('charge_notes', 'Satu hari rusak, tidak ditagih')->call('charge')->assertRedirect();

        $charge = EquipmentRentalCharge::query()->sole();
        $this->assertSame(['4.00', '5.00', '4000000.00'], [$charge->quantity, $charge->proposed_quantity, $charge->cost]);
    }

    public function test_tax_on_rent_is_a_cost_unless_the_company_credits_it(): void
    {
        $rental = $this->rental(attributes: ['tax_mode' => TaxMode::Exclusive]);
        $this->arrive($rental, on: today());
        $this->charge($rental);
        $this->assertSame('1110000.00', $this->cost());

        app(ChangeSetting::class)->handle($this->userWithRole(DefaultRole::SuperAdministrator), 'procurement.tax.in_cost', null, false, today());
        $later = $this->rental(attributes: ['tax_mode' => TaxMode::Exclusive, 'starts_on' => today()]);
        $this->arrive($later, on: today());
        $this->charge($later);

        $this->assertSame('2110000.00', $this->cost());
    }

    public function test_only_the_latest_rent_can_be_cancelled_and_by_an_approver(): void
    {
        $rental = $this->rental();
        $this->arrive($rental);
        $first = $this->charge($rental, today()->subDays(5));
        $second = $this->charge($rental);
        $cancel = app(ChargeRental::class)->cancel(...);

        $this->assertThrows(fn () => $cancel($this->buyer, $second, 'Salah'), AuthorizationException::class);
        $this->assertThrows(fn () => $cancel($this->finance, $first, 'Salah'), BusinessRuleViolation::class, 'terbaru');
        Livewire::actingAs($this->finance)->test(RentalShow::class, ['project' => $this->project, 'rental' => $rental])
            ->call('openVoid', $second->id)->set('void_reason', 'Salah tanggal')->call('voidCharge')->assertRedirect();

        $this->assertSame('5000000.00', $this->cost());
        $this->assertSame(today()->subDays(4)->toDateString(), app(RentalProposals::class)->for($rental->items()->sole())->from->toDateString());
    }

    public function test_recorded_rent_protects_the_days_on_which_it_is_based(): void
    {
        $rental = $this->rental(2);
        $arrival = $this->arrive($rental, 1);
        $this->charge($rental, today()->subDay());
        $unit = EquipmentUnit::query()->sole();

        $this->assertThrows(fn () => $this->move(MovementType::ReturnToVendor, $unit, today()->subDays(3)), BusinessRuleViolation::class, 'sudah dicatat sampai');
        $this->assertThrows(fn () => $this->arrive($rental, 1, today()->subDays(3)), BusinessRuleViolation::class, 'sudah dicatat sampai');
        $this->assertThrows(fn () => app(CancelMovement::class)->handle($this->manager, $arrival, 'Salah'), BusinessRuleViolation::class, 'Batalkan dulu catatan biaya');
        $this->move(MovementType::ReturnToVendor, $unit, today());

        $this->assertSame(UnitStatus::Returned, $unit->refresh()->status);
    }

    public function test_cancelling_an_arrival_takes_the_mobilization_back(): void
    {
        $rental = $this->rental(attributes: ['mobilization_cost' => '4000000']);
        $arrival = $this->arrive($rental, on: today());

        app(CancelMovement::class)->handle($this->manager, $arrival, 'Salah alat');
        $this->assertSame(['0.00', RentalStatus::Approved, UnitStatus::Cancelled], [$this->cost(), $rental->refresh()->status, EquipmentUnit::query()->sole()->status]);

        $this->arrive($rental, on: today());
        $this->assertSame('4000000.00', $this->cost());
    }

    public function test_a_rental_closes_after_everything_went_back_and_was_paid(): void
    {
        $rental = $this->rental();
        $this->arrive($rental);
        $close = fn () => app(ChangeRental::class)->close($this->buyer, $rental);

        $this->assertThrows($close, BusinessRuleViolation::class, 'belum dikembalikan');
        $this->move(MovementType::ReturnToVendor, EquipmentUnit::query()->sole(), today()->subDay());
        $this->assertThrows($close, BusinessRuleViolation::class, 'belum dicatat');
        $this->charge($rental, today()->subDay());
        Livewire::actingAs($this->buyer)->test(RentalShow::class, ['project' => $this->project, 'rental' => $rental->refresh()])->assertSee('Tutup sewa')->call('close')->assertRedirect();

        $this->assertSame(RentalStatus::Closed, $rental->refresh()->status);
        $this->assertThrows(fn () => app(ChargeRental::class)->cancel($this->finance, EquipmentRentalCharge::query()->sole(), 'Salah'), BusinessRuleViolation::class, 'ditutup');
    }

    public function test_equipment_that_stayed_too_long_needs_an_extension_first(): void
    {
        $rental = $this->rental(attributes: ['ends_on' => today()->subDays(3)]);
        $this->arrive($rental);
        $this->move(MovementType::ReturnToVendor, EquipmentUnit::query()->sole(), today());
        $this->charge($rental, today()->subDays(3));
        $change = app(ChangeRental::class);

        $this->assertThrows(fn () => $change->close($this->buyer, $rental), BusinessRuleViolation::class, 'Perpanjang dulu');
        $this->assertThrows(fn () => $change->extend($this->buyer, $rental, today(), 'Terlambat'), AuthorizationException::class);
        $this->assertThrows(fn () => $change->extend($this->manager, $rental, today()->subDays(3), 'Terlambat'), BusinessRuleViolation::class);
        Livewire::actingAs($this->manager)->test(RentalShow::class, ['project' => $this->project, 'rental' => $rental])
            ->set(['extended_until' => today()->toDateString(), 'extension_reason' => 'Truk vendor terlambat'])->call('extend')->assertRedirect();
        $this->charge($rental->refresh());
        $change->close($this->buyer, $rental);

        $this->assertSame('10000000.00', $this->cost());
        $this->assertSame('Truk vendor terlambat', AuditLog::query()->where('action', 'extended')->sole()->note);
    }

    public function test_people_are_reminded_once_before_a_rental_ends(): void
    {
        Notification::fake();
        $this->rental(status: RentalStatus::Running, attributes: ['ends_on' => today()->addDays(3)]);
        $this->rental(status: RentalStatus::Running, attributes: ['ends_on' => today()->addDays(4)]);

        app(CheckRentalEnds::class)->run();
        app(CheckRentalEnds::class)->run();

        Notification::assertSentToTimes($this->buyer, UserNotice::class, 1);
        Notification::assertNotSentTo($this->supervisor, UserNotice::class);
        Notification::assertNotSentTo($this->finance, UserNotice::class);
    }

    public function test_the_order_is_printed_with_signatures_for_people_who_may_export(): void
    {
        $this->fill(data: ['terms' => 'Operator dan solar ditanggung penyewa'])->call('save', submit: true);
        $rental = EquipmentRental::query()->sole();
        $url = route('equipment.rentals.pdf', [$this->project, $rental]);
        $this->actingAs($this->buyer)->get($url)->assertNotFound();
        $request = ApprovalRequest::query()->sole();
        app(DecideApproval::class)->approve($this->manager, $request->id, 1);
        app(DecideApproval::class)->approve($this->finance, $request->id, 2);

        $text = $this->textOf($this->actingAs($this->buyer)->get($url)->assertOk()->getContent());

        foreach ([$rental->number, 'Ekskavator PC200', '60.000.000', 'Operator dan solar', $this->manager->name, $this->finance->name] as $words) {
            $this->assertStringContainsString($words, $text);
        }

        $this->actingAs($this->memberOf($this->project, DefaultRole::EquipmentOfficer))->get($url)->assertForbidden();
    }

    public function test_the_project_page_announces_rentals_that_are_about_to_arrive(): void
    {
        $rental = $this->rental(2);

        Livewire::actingAs($this->supervisor)->test(SiteIndex::class, ['project' => $this->project])->assertSee([$rental->number, 'Catat kedatangan']);
    }
}

<?php

namespace Tests\Feature\Logistics;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Actions\WithdrawApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Audit\Models\AuditLog;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Costing\Models\CostEntry;
use App\Core\Notifications\UserNotice;
use App\Core\Projects\Models\Project;
use App\Core\Projects\Models\ProjectMember;
use App\Core\Projects\ProjectStatus;
use App\Core\Settings\Actions\ChangeSetting;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Logistics\Actions\ChangeOrder;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Actions\SettleOrder;
use App\Modules\Logistics\Livewire\OrderForm;
use App\Modules\Logistics\Livewire\OrderIndex;
use App\Modules\Logistics\Livewire\OrderShow;
use App\Modules\Logistics\Livewire\TypeIndex;
use App\Modules\Logistics\LogisticsModule;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportPayment;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\PaymentMethod;
use App\Modules\Logistics\PaymentState;
use App\Modules\Logistics\TransportStatus;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ReadsPdf;
use Tests\TestCase;

class TransportOrderTest extends TestCase
{
    use ReadsPdf;

    private Project $project;

    private User $supervisor;

    private User $officer;

    private User $manager;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = Project::factory()->withModules()->create();
        $this->supervisor = $this->memberOf($this->project, DefaultRole::SiteSupervisor);
        $this->officer = $this->memberOf($this->project, DefaultRole::LogisticsOfficer);
        $this->manager = $this->memberOf($this->project, DefaultRole::ProjectManager);
        $this->finance = $this->memberOf($this->project, DefaultRole::FinanceOfficer);
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $data
     */
    private function fill(User $user, array $line = [], array $data = [], ?TransportOrder $order = null): Testable
    {
        return Livewire::actingAs($user)->test(OrderForm::class, ['project' => $this->project, 'order' => $order])->set([
            'transport_type_id' => (string) TransportType::query()->where('name', 'Buang tanah')->sole()->id,
            'origin' => 'Galian basemen',
            'destination' => 'Lahan Pak Haji',
            'transported_on' => today()->toDateString(),
            'responsible_name' => 'Pak Slamet',
            'lines' => [['key' => 'a', 'description' => 'Tanah galian', 'quantity' => '10', 'unit_id' => $this->unit('rit'), 'unit_price' => '', ...$line]],
            ...$data,
        ]);
    }

    private function unit(string $symbol): string
    {
        return (string) Unit::query()->where('symbol', $symbol)->sole()->id;
    }

    /**
     * Ten trips at Rp400.000 unless something else is asked for.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function order(TransportStatus $status = TransportStatus::Approved, array $attributes = [], string $quantity = '10', ?string $rate = '400000'): TransportOrder
    {
        return TransportOrder::factory()->for($this->project)->status($status)->withLine(quantity: $quantity, rate: $rate)->create($attributes)->refresh();
    }

    private function complete(TransportOrder $order, string $quantity = '10', ?User $user = null, ?string $notes = null, ?Carbon $on = null): TransportOrder
    {
        return app(CompleteOrder::class)->handle($user ?? $this->supervisor, $order, $on ?? today(), [$order->lines()->sole()->id => $quantity], 'B 9123 KL', $notes);
    }

    private function pay(TransportOrder $order, string $amount, ?User $user = null, ?Carbon $on = null): TransportPayment
    {
        return app(SettleOrder::class)->pay($user ?? $this->finance, $order, $amount, $on ?? today(), PaymentMethod::Transfer, null);
    }

    private function refund(TransportOrder $order, string $amount): TransportPayment
    {
        return app(SettleOrder::class)->refund($this->finance, $order, $amount, today(), PaymentMethod::Cash, null);
    }

    private function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
        } catch (BusinessRuleViolation $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail("Nothing was refused, but expected: {$message}");
    }

    private function cost(): string
    {
        return number_format((float) CostEntry::query()->sum('total_cost'), 2, '.', '');
    }

    public function test_a_supervisor_asks_for_transport_without_ever_seeing_a_rate(): void
    {
        Notification::fake();

        $this->fill($this->supervisor, ['unit_price' => '999'], ['vendor_id' => (string) Vendor::factory()->create(['name' => 'Vendor Rahasia'])->id])
            ->assertDontSee(['Vendor Rahasia', 'Tarif per satuan', 'Diangkut oleh'])
            ->call('save', submit: true)->assertHasNoErrors()->assertRedirect();

        $order = TransportOrder::query()->sole();
        $this->assertSame([TransportStatus::Requested, null, '0.00', null], [$order->status, $order->vendor_id, $order->estimated_total, $order->lines()->sole()->rate]);
        $this->assertStringContainsString('/ANGKUT/', $order->number);
        Notification::assertSentTo($this->officer, UserNotice::class);
        Notification::assertNotSentTo([$this->supervisor, $this->manager], UserNotice::class);
        Livewire::actingAs($this->supervisor)->test(OrderShow::class, ['project' => $this->project, 'order' => $order])
            ->assertSee('Menunggu tarif')->assertDontSee(['Ajukan persetujuan', 'Tarif'])->assertDontSeeText('Rp');
    }

    public function test_the_officer_completes_a_request_and_it_is_approved_in_two_steps(): void
    {
        $request = $this->order(TransportStatus::Requested, ['vendor_id' => null], rate: null);
        $vendor = Vendor::factory()->create();

        $this->fill($this->officer, ['unit_price' => '400.000'], ['vendor_id' => (string) $vendor->id], $request)->call('save', submit: true)->assertHasNoErrors()->assertRedirect();

        $order = $request->refresh();
        $this->assertSame([TransportStatus::Pending, $vendor->id, '4000000.00'], [$order->status, $order->vendor_id, $order->estimated_total]);
        $approval = ApprovalRequest::query()->sole();
        app(DecideApproval::class)->approve($this->manager, $approval->id, 1);
        $this->assertSame(TransportStatus::Pending, $order->refresh()->status);
        app(DecideApproval::class)->approve($this->finance, $approval->id, 2);
        $this->assertSame(TransportStatus::Approved, $order->refresh()->status);
        $this->assertSame('0.00', $this->cost());
    }

    public function test_a_rejected_or_withdrawn_order_can_be_corrected(): void
    {
        $order = $this->order(TransportStatus::Draft);
        app(ChangeOrder::class)->submit($this->officer, $order);
        app(DecideApproval::class)->reject($this->manager, ApprovalRequest::query()->sole()->id, 1, 'Terlalu mahal');
        $this->assertSame(TransportStatus::Rejected, $order->refresh()->status);

        $this->fill($this->officer, ['unit_price' => '350.000'], ['vendor_id' => 'own'], $order)->call('save', submit: true)->assertHasNoErrors();
        $this->assertSame([TransportStatus::Pending, null, '3500000.00'], [$order->refresh()->status, $order->vendor_id, $order->estimated_total]);
        $this->assertRefused('Tarik pengajuannya dulu', fn () => app(ChangeOrder::class)->cancel($this->officer, $order, 'Batal'));

        app(WithdrawApproval::class)->handle($this->officer, ApprovalRequest::query()->latest('id')->firstOrFail()->id);
        $this->assertSame(TransportStatus::Draft, $order->refresh()->status);
    }

    public function test_a_supervisor_cannot_touch_an_order_that_has_rates(): void
    {
        $order = $this->order(TransportStatus::Draft);

        $this->actingAs($this->supervisor)->get(route('logistics.orders.edit', [$this->project, $order]))->assertNotFound();
        $this->expectException(AuthorizationException::class);
        app(ChangeOrder::class)->submit($this->supervisor, $order);
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $data
     * @param  list<string>  $errors
     */
    #[DataProvider('incompleteForms')]
    public function test_the_form_asks_for_everything_an_order_needs(array $line, array $data, array $errors): void
    {
        $this->fill($this->officer, ['unit_price' => '400.000', ...$line], ['vendor_id' => 'own', ...$data])->call('save')->assertHasErrors($errors);

        $this->assertSame(0, TransportOrder::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>, list<string>}>
     */
    public static function incompleteForms(): array
    {
        return [
            'no carrier' => [[], ['vendor_id' => ''], ['vendor_id']],
            'an unknown carrier' => [[], ['vendor_id' => '999999'], ['vendor_id']],
            'no rate' => [['unit_price' => ''], [], ['lines.0.unit_price']],
            'a rate of zero' => [['unit_price' => '0'], [], ['lines.0.unit_price']],
            'a volume of zero' => [['quantity' => '0'], [], ['lines.0.quantity']],
            'no load' => [[], ['lines' => []], ['lines']],
            'no route' => [[], ['origin' => '', 'destination' => ''], ['origin', 'destination']],
            'no date' => [[], ['transported_on' => ''], ['transported_on']],
        ];
    }

    public function test_every_way_of_counting_works_in_one_order(): void
    {
        $line = fn (string $load, string $quantity, string $unit, string $rate): array => ['key' => $load, 'description' => $load, 'quantity' => $quantity, 'unit_id' => $this->unit($unit), 'unit_price' => $rate];

        $this->fill($this->officer, data: ['vendor_id' => 'own', 'lines' => [
            $line('Tanah galian', '12', 'rit', '400.000'), $line('Pasir', '7,5', 'm³', '45.500,50'), $line('Besi', '1,25', 'ton', '120.000'),
        ]])->call('save')->assertHasNoErrors();

        // 4.800.000 + 341.253,75 + 150.000
        $this->assertSame('5291253.75', TransportOrder::query()->sole()->estimated_total);
    }

    public function test_a_choice_that_was_switched_off_stays_only_where_it_was(): void
    {
        $vendor = Vendor::factory()->create(['is_active' => false]);
        $order = $this->order(TransportStatus::Draft, ['vendor_id' => $vendor->id]);
        $type = TransportType::query()->create(['name' => 'Angkut lama', 'is_active' => false]);

        $this->fill($this->officer, ['unit_price' => '1'], ['vendor_id' => (string) $vendor->id], $order)->call('save')->assertHasNoErrors()->assertRedirect();
        $this->fill($this->officer, ['unit_price' => '1'], ['vendor_id' => (string) $vendor->id])->call('save')->assertDispatched('toast', type: 'error');
        $this->fill($this->officer, ['unit_price' => '1'], ['vendor_id' => 'own', 'transport_type_id' => (string) $type->id])->call('save')->assertDispatched('toast', type: 'error');
        $this->assertSame(1, TransportOrder::query()->count());
    }

    public function test_a_finished_project_accepts_no_new_transport(): void
    {
        $this->project->update(['status' => ProjectStatus::Completed]);

        $this->fill($this->officer, ['unit_price' => '1'], ['vendor_id' => 'own'])->call('save')->assertDispatched('toast', type: 'error');

        $this->assertSame(0, TransportOrder::query()->count());
    }

    public function test_the_project_pays_for_what_was_really_moved(): void
    {
        $order = $this->order();

        Livewire::actingAs($this->supervisor)->test(OrderShow::class, ['project' => $this->project, 'order' => $order])
            ->call('openCompletion')->set(['actual.'.$order->lines()->sole()->id => '8,5', 'vehicle_number' => 'B 9123 KL'])
            ->call('complete')->assertHasNoErrors()->assertRedirect();

        $order->refresh();
        $this->assertSame([TransportStatus::Completed, '3400000.00', 'B 9123 KL', $this->supervisor->id], [$order->status, $order->actual_total, $order->vehicle_number, $order->completed_by]);
        $entry = CostEntry::query()->sole();
        $this->assertSame([LogisticsModule::KEY, 'Tanah galian, rit', '8.5000', '3400000.00', true], [$entry->module, $entry->description, $entry->quantity, $entry->total_cost, $entry->is_chargeable]);
        $this->assertRefused('sudah dicatat orang lain', fn () => $this->complete($order));
        $this->assertSame('3400000.00', $this->cost());
    }

    public function test_only_an_approver_accepts_far_more_than_was_approved(): void
    {
        $order = $this->order();

        $this->assertRefused('Tulis alasannya', fn () => $this->complete($order, '11'));
        $this->assertRefused('lebih dari 10%', fn () => $this->complete($order, '11.01', notes: 'Galian lebih dalam'));
        $this->assertSame('0.00', $this->cost());

        $this->complete($order, '11.01', $this->manager, 'Galian lebih dalam');
        $this->assertSame('4404000.00', $this->cost());

        $within = $this->order();
        $this->complete($within, '11', notes: 'Galian lebih dalam');
        $this->assertSame(TransportStatus::Completed, $within->refresh()->status);
    }

    public function test_the_company_decides_how_much_more_is_normal(): void
    {
        app(ChangeSetting::class)->handle($this->userWithRole(DefaultRole::CompanyAdministrator), CompleteOrder::TOLERANCE, null, '0', today());

        $this->assertRefused('lebih dari 0%', fn () => $this->complete($this->order(), '10.5', notes: 'Lebih sedikit'));
    }

    public function test_impossible_quantities_and_dates_are_refused(): void
    {
        $order = $this->order();

        $this->assertRefused('Batalkan saja ordernya', fn () => $this->complete($order, '0'));
        $this->assertRefused('belum lewat', fn () => $this->complete($order, on: today()->addDay()));
        $this->assertRefused('Isi volume Tanah galian', fn () => app(CompleteOrder::class)->handle($this->supervisor, $order, today(), [], null, null));
        $this->assertRefused('setelah ordernya disetujui', fn () => $this->complete($this->order(TransportStatus::Draft)));
        $this->assertSame('0.00', $this->cost());
    }

    public function test_a_wrong_quantity_is_reversed_and_recorded_again(): void
    {
        $order = $this->complete($this->order(attributes: ['transported_on' => today()->subDays(3)]), '9', on: today()->subDays(3));

        app(CompleteOrder::class)->reopen($this->manager, $order, 'Salah hitung surat jalan');

        $this->assertSame([TransportStatus::Approved, null, null], [$order->refresh()->status, $order->actual_total, $order->lines()->sole()->actual_quantity]);
        $this->assertSame('0.00', $this->cost());
        $this->assertSame(2, CostEntry::query()->whereDate('occurred_on', today()->subDays(3))->count());
        $this->complete($order, '8');
        $this->assertSame('3200000.00', $this->cost());

        $this->expectException(AuthorizationException::class);
        app(CompleteOrder::class)->reopen($this->officer, $order, 'Coba lagi');
    }

    public function test_an_order_is_paid_in_parts_up_to_what_it_costs(): void
    {
        $order = $this->order();
        $this->pay($order, '1500000');
        $this->assertSame(PaymentState::Partial, $order->paymentState());
        $this->assertRefused('tinggal Rp2.500.000', fn () => $this->pay($order, '2500000.01'));

        $order = $this->complete($order, '9');
        $this->assertRefused('tinggal Rp2.100.000', fn () => $this->pay($order, '2500000'));
        $this->pay($order, '2100000');
        $this->assertSame([PaymentState::Settled, '3600000.00'], [$order->paymentState(), (string) $order->paid()]);
        $this->assertRefused('sudah dibayar penuh', fn () => $this->pay($order, '1'));
        $this->assertRefused('Tidak ada uang yang harus dikembalikan', fn () => $this->refund($order, '1'));
        $this->assertSame('3600000.00', $this->cost());
    }

    public function test_too_much_paid_comes_back(): void
    {
        $order = $this->order();
        $this->pay($order, '4000000');
        $order = $this->complete($order, '7');
        $this->assertSame(PaymentState::Overpaid, $order->paymentState());

        $this->assertRefused('paling banyak Rp1.200.000', fn () => $this->refund($order, '1200001'));
        $back = $this->refund($order, '1200000');

        $this->assertSame(['-1200000.00', true, PaymentState::Settled], [$back->amount, $back->isRefund(), $order->paymentState()]);
    }

    public function test_an_order_with_an_advance_is_cancelled_only_after_the_money_came_back(): void
    {
        $order = $this->order();
        $this->pay($order, '1000000');
        $this->assertRefused('Catat pengembalian uangnya dulu', fn () => app(ChangeOrder::class)->cancel($this->officer, $order, 'Tidak jadi'));

        $this->refund($order, '1000000');
        app(ChangeOrder::class)->cancel($this->officer, $order, 'Tidak jadi');

        $this->assertSame(TransportStatus::Cancelled, $order->refresh()->status);
        $this->assertSame('Tidak jadi', AuditLog::query()->where('action', 'voided')->sole()->note);
        $this->assertRefused('setelah ordernya disetujui', fn () => $this->pay($order, '1'));
        $this->assertRefused('sudah dibatalkan', fn () => app(ChangeOrder::class)->cancel($this->officer, $order, 'Lagi'));
    }

    public function test_a_wrong_payment_is_cancelled_by_an_approver_and_stays_visible(): void
    {
        $order = $this->order();
        $payment = $this->pay($order, '1000000', $this->officer);
        $refund = $this->refund($order, '400000');
        $this->assertRefused('Batalkan catatan pengembaliannya dulu', fn () => app(SettleOrder::class)->cancel($this->finance, $payment, 'Salah order'));

        app(SettleOrder::class)->cancel($this->finance, $refund, 'Salah order');
        app(SettleOrder::class)->cancel($this->finance, $payment, 'Salah order');

        $this->assertTrue($order->paid()->isZero());
        $this->assertRefused('sudah dibatalkan', fn () => app(SettleOrder::class)->cancel($this->finance, $payment, 'Lagi'));
        Livewire::actingAs($this->finance)->test(OrderShow::class, ['project' => $this->project, 'order' => $order])
            ->assertSee(['Rp1.000.000', 'Alasan dibatalkan: Salah order']);

        $this->expectException(AuthorizationException::class);
        app(SettleOrder::class)->cancel($this->officer, $this->pay($order, '1'), 'Salah order');
    }

    public function test_someone_who_cannot_see_rates_cannot_pay(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->pay($this->order(), '1', $this->supervisor);
    }

    public function test_a_payment_is_recorded_from_the_page(): void
    {
        $order = $this->order();

        Livewire::actingAs($this->finance)->test(OrderShow::class, ['project' => $this->project, 'order' => $order])
            ->call('openPayment', false)->assertSet('amount', '4.000.000')
            ->set('amount', '1.500.000')->set('method', 'cash')->call('recordPayment')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(['1500000.00', PaymentMethod::Cash], [$order->payments()->sole()->amount, $order->payments()->sole()->method]);
        $log = AuditLog::query()->where('action', 'paid')->sole();
        $this->assertSame('logistics.rates.view', $log->visible_with);
    }

    public function test_only_those_who_know_the_rates_see_them_on_any_page(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Contoh Trans']);
        $order = $this->order(attributes: ['vendor_id' => $vendor->id]);
        $this->pay($order, '1234567');
        $order = $this->complete($order);

        foreach ([$this->supervisor, $this->memberOf($this->project, DefaultRole::WarehouseOfficer)] as $user) {
            foreach (['logistics.orders.index' => [$this->project], 'logistics.orders.show' => [$this->project, $order]] as $route => $parameters) {
                $page = $this->actingAs($user)->get(route($route, $parameters))->assertOk()->assertSee($order->number);
                $this->assertShowsNoAmount($page);
                $page->assertDontSee(['400.000', '4.000.000', '1.234.567', 'Dibayar sebagian']);
            }
        }

        $this->actingAs($this->officer)->get(route('logistics.orders.index', $this->project))->assertSee(['Rp4.000.000', 'Dibayar sebagian']);
        $this->actingAs($this->officer)->get(route('logistics.orders.show', [$this->project, $order]))->assertSee(['Rp400.000', 'Rp1.234.567', 'Rp2.765.433']);
    }

    public function test_the_list_finds_what_still_needs_attention(): void
    {
        $late = $this->order(attributes: ['transported_on' => today()->subDay()]);
        $open = $this->complete($this->order());
        $settled = $this->complete($this->order());
        $this->pay($settled, '4000000');
        $cancelled = $this->order(TransportStatus::Cancelled);
        $elsewhere = TransportOrder::factory()->withLine()->create();
        $list = fn (User $user): Testable => Livewire::actingAs($user)->test(OrderIndex::class, ['project' => $this->project]);

        $list($this->officer)->assertSee([$late->number, 'Volume belum dicatat', $open->number])->assertDontSee([$cancelled->number, $elsewhere->number]);
        $list($this->officer)->set('status', 'belum-lunas')->assertSee($open->number)->assertDontSee([$settled->number, $late->number]);
        $list($this->supervisor)->assertDontSee('belum lunas');
        $list($this->officer)->set('search', $settled->number)->assertSee($settled->number)->assertDontSee($open->number);
    }

    public function test_an_order_belongs_to_its_project_and_needs_the_module(): void
    {
        $elsewhere = TransportOrder::factory()->withLine()->create();
        $order = $this->order();

        foreach (['show', 'edit', 'pdf'] as $page) {
            $this->actingAs($this->officer)->get(route("logistics.orders.{$page}", [$this->project, $elsewhere]))->assertNotFound();
        }

        $this->actingAs(User::factory()->create())->get(route('logistics.orders.show', [$this->project, $order]))->assertNotFound();
    }

    public function test_the_driver_gets_a_paper_without_rates(): void
    {
        $order = $this->order(attributes: ['vendor_id' => Vendor::factory()->create(['name' => 'Contoh Trans'])->id, 'notes' => 'Lewat gerbang belakang']);
        $print = fn (User $user, array $query = []): string => $this->textOf((string) $this->actingAs($user)->get(route('logistics.orders.pdf', [$this->project, $order, ...$query]))->assertOk()->getContent());

        $withRates = $print($this->officer);
        $this->assertStringContainsString('Rp4.000.000', $withRates);
        $this->assertStringContainsString('Contoh Trans', $withRates);

        foreach ([$print($this->officer, ['tanpa_tarif' => 1]), $print($this->supervisor)] as $forDriver) {
            $this->assertStringContainsString('Lewat gerbang belakang', $forDriver);
            $this->assertStringContainsString('Penerima muatan', $forDriver);
            $this->assertLacksAmounts($forDriver);
        }

        $this->actingAs($this->memberOf($this->project, DefaultRole::WarehouseOfficer))->get(route('logistics.orders.pdf', [$this->project, $order]))->assertForbidden();
        $this->actingAs($this->officer)->get(route('logistics.orders.pdf', [$this->project, $this->order(TransportStatus::Draft)]))->assertNotFound();
    }

    public function test_a_request_says_when_nobody_can_fill_in_the_rates(): void
    {
        $order = $this->order(TransportStatus::Requested, ['vendor_id' => null], rate: null);
        $page = fn (): Testable => Livewire::actingAs($this->supervisor)->test(OrderShow::class, ['project' => $this->project, 'order' => $order]);
        $page()->assertDontSee('Belum ada yang bisa mengisi tarif');

        ProjectMember::query()->whereBelongsTo($this->officer)->delete();

        $page()->assertSee('Belum ada yang bisa mengisi tarif');
    }

    public function test_kinds_of_transport_are_shared_and_kept_while_in_use(): void
    {
        $officer = $this->userWithRole(DefaultRole::LogisticsOfficer);
        $used = $this->order()->type;

        $page = Livewire::actingAs($officer)->test(TypeIndex::class)->assertSee('Buang tanah');
        $page->call('create')->set('name', 'Sedot air')->call('save')->assertHasNoErrors();
        $page->call('create')->set('name', 'Sedot air')->call('save')->assertHasErrors('name');
        $page->call('delete', $used->id)->assertDispatched('toast', type: 'error');
        $page->call('delete', TransportType::query()->where('name', 'Sedot air')->sole()->id)->assertDispatched('toast', type: 'success');

        $this->assertTrue($used->exists());
        $this->assertDatabaseMissing('transport_types', ['name' => 'Sedot air']);
        Livewire::actingAs($this->supervisor)->test(TypeIndex::class)->assertOk()->call('create')->assertForbidden();
    }

    public function test_history_tells_what_happened_to_an_order(): void
    {
        $order = $this->order(TransportStatus::Draft);
        $this->fill($this->officer, ['quantity' => '12', 'unit_price' => '400.000'], ['vendor_id' => 'own'], $order)->call('save');
        $order->refresh()->update(['status' => TransportStatus::Approved]);
        $order = $this->complete($order, '12');
        $this->pay($order, '4800000');
        app(CompleteOrder::class)->reopen($this->manager, $order, 'Salah hitung');

        $logs = AuditLog::query()->where('subject_type', 'transport_order')->get();
        $this->assertEmpty(array_diff(['updated', 'completed', 'paid', 'reopened'], $logs->pluck('action')->all()));
        $this->assertSame(['logistics.rates.view'], $logs->pluck('visible_with')->unique()->values()->all());
        $this->assertSame(['Tanah galian: 12 rit x Rp400.000'], $logs->where('action', 'updated')->firstWhere(fn (AuditLog $log): bool => isset($log->after['loads']))?->after['loads']);
    }
}

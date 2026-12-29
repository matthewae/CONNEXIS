<?php

namespace Tests\Feature\Workforce;

use App\Core\Access\DefaultRole;
use App\Core\Approval\Actions\DecideApproval;
use App\Core\Audit\AuditEntry;
use App\Core\Audit\Models\AuditLog;
use App\Core\Projects\ProjectStatus;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Actions\SettleCashAdvance;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\Livewire\CashAdvanceForm;
use App\Modules\Workforce\Livewire\CashAdvanceIndex;
use App\Modules\Workforce\Livewire\CashAdvanceShow;
use App\Modules\Workforce\Models\CashAdvance;
use App\Modules\Workforce\Models\Worker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CashAdvanceTest extends TestCase
{
    use PaysWages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openProject();
    }

    private function form(?CashAdvance $advance = null): Testable
    {
        return Livewire::actingAs($this->clerk)->test(CashAdvanceForm::class, ['project' => $this->project, 'advance' => $advance]);
    }

    private function show(CashAdvance $advance, ?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->clerk)->test(CashAdvanceShow::class, ['project' => $this->project, 'advance' => $advance]);
    }

    public function test_a_request_goes_to_the_approver_and_is_paid_on_the_next_wednesday(): void
    {
        $budi = $this->mason();

        $this->form()
            ->set('worker_id', (string) $budi->id)->set('amount', '500000')->assertSet('amount', '500.000')
            ->set('purpose', 'Biaya sekolah')->call('save')->assertHasNoErrors()->assertRedirect();

        $advance = CashAdvance::query()->sole();
        $this->assertSame([CashAdvanceStatus::Pending, '500000.00', '2026-12-30'], [$advance->status, $advance->amount, $advance->pay_on->toDateString()]);
        $this->assertStringContainsString('KSB', $advance->number);
        $this->assertSame(1, $this->manager->unreadNotifications()->count());
        $this->assertTrue($advance->outstanding()->isZero());
    }

    public function test_a_request_on_a_wednesday_is_paid_the_same_day(): void
    {
        $this->assertSame('2026-12-23', $this->requested($this->mason(), '100000', '2026-12-23')->pay_on->toDateString());
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidInput')]
    public function test_the_form_explains_what_is_missing(array $input, string $field): void
    {
        $values = [...['worker_id' => (string) $this->mason()->id, 'amount' => '500.000', 'purpose' => 'Biaya sekolah', 'requested_on' => self::SATURDAY], ...$input];
        $form = $this->form();
        array_walk($values, fn (string $value, string $name) => $form->set($name, $value));

        $form->call('save')->assertHasErrors($field);
        $this->assertSame(0, CashAdvance::query()->count());
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'no worker' => [['worker_id' => ''], 'worker_id'],
            'zero' => [['amount' => '0'], 'amount'],
            'cents' => [['amount' => '1000,5'], 'amount'],
            'no reason' => [['purpose' => ''], 'purpose'],
            'no date' => [['requested_on' => ''], 'requested_on'],
        ];
    }

    public function test_the_form_shows_what_the_worker_owes_on_all_projects_and_how_long_it_takes(): void
    {
        $budi = $this->mason();
        [$other, , $manager] = $this->team();
        $budi->crews()->create(['project_id' => $other->id, 'joined_on' => '2026-01-01']);
        $this->advance($budi, '300000', project: $other, manager: $manager);

        // 30% of 6 x 150.000 is 270.000 a week, and together they owe 800.000.
        $this->form()->set('worker_id', (string) $budi->id)->set('amount', '500.000')
            ->assertSee('Rp300.000')->assertSee('Rp270.000')->assertSee('3 minggu')
            ->assertDontSee($other->name);
    }

    public function test_only_the_crew_of_an_open_project_can_ask(): void
    {
        $stranger = Worker::factory()->create();
        $budi = $this->mason();

        $this->form()->set('worker_id', (string) $stranger->id)->set('amount', '100.000')->set('purpose', 'Obat')->call('save')
            ->assertDispatched('toast', type: 'error', message: 'Pekerja ini tidak terdaftar di proyek ini pada tanggal pengajuan.');

        $this->project->update(['status' => ProjectStatus::Completed]);
        $this->expectExceptionMessage('Proyek ini sudah ditutup');
        $this->requested($budi, '100000', self::SATURDAY);
    }

    public function test_a_rejected_request_can_be_changed_and_sent_again(): void
    {
        $advance = $this->requested($this->mason(), '900000', '2026-12-23');
        app(DecideApproval::class)->reject($this->manager, $this->requestOf($advance)->id, 1, 'Terlalu besar');
        $this->show($advance->refresh())->assertSee('Terlalu besar')->assertSee('Ubah dan ajukan lagi');

        $this->form($advance)->assertSet('amount', '900.000')->set('amount', '400.000')->call('save')->assertHasNoErrors()->assertRedirect();

        $this->assertSame([CashAdvanceStatus::Pending, '400000.00'], [$advance->refresh()->status, $advance->amount]);
        $change = (new AuditEntry(AuditLog::query()->where('subject_type', 'cash_advance')->where('action', 'updated')->sole()))->changes();
        $this->assertSame([['field' => 'Jumlah', 'before' => 'Rp900.000', 'after' => 'Rp400.000']], $change);

        $this->approve($advance, $this->manager);
        $this->actingAs($this->clerk)->get(route('workforce.cash-advances.edit', [$this->project, $advance]))->assertNotFound();
    }

    public function test_approved_advances_are_paid_together_and_only_once(): void
    {
        $first = $this->requested($this->mason('Budi'), '500000', '2026-12-23');
        $second = $this->requested($this->mason('Cici'), '250000', '2026-12-23');
        $waiting = $this->requested($this->mason('Dedi'), '100000', '2026-12-23');
        $this->approve($first, $this->manager);
        $this->approve($second, $this->manager);

        $page = Livewire::actingAs($this->finance)->test(CashAdvanceIndex::class, ['project' => $this->project]);
        $page->assertSet('selected', [(string) $first->id, (string) $second->id])->assertSee('Rp750.000')
            ->set('paid_on', '2026-12-23')->call('pay')->assertHasNoErrors()->assertRedirect();

        $this->assertSame([CashAdvanceStatus::Paid, CashAdvanceStatus::Paid, CashAdvanceStatus::Pending], [$first->refresh()->status, $second->refresh()->status, $waiting->refresh()->status]);
        $this->assertSame(['500000.00', $this->finance->id], [(string) $first->outstanding(), $first->paid_by]);
        $this->assertSame(2, AuditLog::query()->where('action', 'paid')->count());

        $page->call('pay')->assertDispatched('toast', type: 'error', message: 'Salah satu kasbon ini sudah dibayar atau dibatalkan. Muat ulang halaman.');
    }

    #[DataProvider('impossiblePaymentDates')]
    public function test_money_is_handed_over_between_the_request_and_today(string $date): void
    {
        $advance = $this->requested($this->mason(), '500000', '2026-12-23');
        $this->approve($advance, $this->manager);

        $this->expectException(BusinessRuleViolation::class);
        app(SettleCashAdvance::class)->pay($this->clerk, $this->project, [$advance->id], Carbon::parse($date));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function impossiblePaymentDates(): array
    {
        return ['before the request' => ['2026-12-22'], 'tomorrow' => ['2026-12-27']];
    }

    public function test_someone_who_only_sees_wages_cannot_ask_or_pay(): void
    {
        $advance = $this->requested($this->mason(), '500000', '2026-12-23');
        $this->approve($advance, $this->manager);

        $this->actingAs($this->supervisor)->get(route('workforce.cash-advances.index', $this->project))->assertOk()->assertSee('Budi')->assertDontSee('Siap dibayar</h2>', false)->assertDontSee('Ajukan kasbon');
        $this->actingAs($this->supervisor)->get(route('workforce.cash-advances.create', $this->project))->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(SettleCashAdvance::class)->pay($this->supervisor, $this->project, [$advance->id], today());
    }

    public function test_roles_without_wages_never_see_cash_advances(): void
    {
        $advance = $this->requested($this->mason(), '500000', '2026-12-23');
        $buyer = $this->memberOf($this->project, DefaultRole::ProcurementOfficer);

        $this->actingAs($buyer)->get(route('workforce.cash-advances.index', $this->project))->assertForbidden();
        $this->actingAs($buyer)->get(route('workforce.cash-advances.show', [$this->project, $advance]))->assertForbidden();
    }

    public function test_an_advance_of_another_project_is_not_found(): void
    {
        $advance = $this->requested($this->mason(), '500000', '2026-12-23');
        [$other] = $this->team();

        $this->actingAs($this->clerk)->get(route('workforce.cash-advances.show', [$other, $advance]))->assertNotFound();
    }

    public function test_money_that_comes_back_in_cash_lowers_the_balance(): void
    {
        $advance = $this->advance($this->mason(), '500000');

        $this->show($advance)->set('repaid_amount', '600.000')->set('repaid_note', 'Diterima Hana')->call('repay')
            ->assertDispatched('toast', type: 'error', message: 'Sisa kasbon ini tinggal Rp500.000.')
            ->set('repaid_amount', '200.000')->call('repay')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('300000.00', (string) $advance->refresh()->outstanding());

        $repayment = $advance->repayments()->sole();
        $this->show($advance)->assertSee('Diterima Hana')->assertSee('Rp300.000')
            ->call('askToCancelRepayment', $repayment->id)->call('cancelRepayment')->assertHasErrors('repayment_reason')
            ->set('repayment_reason', 'Salah orang')->call('cancelRepayment')->assertHasNoErrors();

        $this->assertSame('500000.00', (string) $advance->refresh()->outstanding());
        $this->show($advance)->assertSee('Dibatalkan');
        $this->assertSame('Salah orang', AuditLog::query()->where('action', 'repayment_cancelled')->sole()->note);
    }

    public function test_a_repaid_advance_is_settled(): void
    {
        $advance = $this->advance($this->mason(), '500000');
        app(SettleCashAdvance::class)->repay($this->finance, $advance, '500000', today(), 'Lunas tunai');

        $this->show($advance)->assertSee('Lunas')->assertDontSee('Catat pengembalian tunai');
        Livewire::actingAs($this->clerk)->test(CashAdvanceIndex::class, ['project' => $this->project])
            ->assertSee('Budi')->set('status', CashAdvanceStatus::Paid->value)->assertSee('Tidak ada kasbon dengan status ini');
    }

    public function test_only_an_approver_can_cancel_money_that_was_paid_and_only_before_it_is_repaid(): void
    {
        $advance = $this->advance($this->mason(), '500000');
        $this->show($advance)->assertDontSee('Batalkan kasbon ini');
        $this->show($advance, $this->finance)->assertSee('Batalkan kasbon ini')->set('cancel_reason', 'Salah catat')->call('cancel')->assertRedirect();
        $this->assertSame([CashAdvanceStatus::Cancelled, true], [$advance->refresh()->status, $advance->outstanding()->isZero()]);

        $repaid = $this->advance($this->mason('Cici'), '500000');
        app(SettleCashAdvance::class)->repay($this->finance, $repaid, '1000', today(), 'Tunai');
        $this->expectExceptionMessage('sudah pernah dipotong atau dikembalikan');
        app(SettleCashAdvance::class)->cancel($this->finance, $repaid, 'Salah catat');
    }

    public function test_the_clerk_cannot_cancel_money_that_was_paid(): void
    {
        $advance = $this->advance($this->mason(), '500000');

        $this->expectException(AuthorizationException::class);
        app(SettleCashAdvance::class)->cancel($this->clerk, $advance, 'Salah catat');
    }
}

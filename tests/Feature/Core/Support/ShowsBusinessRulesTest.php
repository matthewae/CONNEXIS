<?php

namespace Tests\Feature\Core\Support;

use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\Livewire\ShowsBusinessRules;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Component;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ShowsBusinessRulesTest extends TestCase
{
    public function test_a_broken_rule_becomes_a_message(): void
    {
        Livewire::test(FailingComponent::class)->call('breakRule')->assertDispatched('toast', message: 'Stok kurang.', type: 'error');
    }

    public function test_two_people_saving_the_same_goods_get_a_message_and_the_collision_is_logged(): void
    {
        Exceptions::fake();

        Livewire::test(FailingComponent::class)->call('collide')
            ->assertDispatched('toast', message: 'Orang lain sedang menyimpan data yang sama, jadi perubahan ini belum tersimpan. Coba lagi.', type: 'error');

        Exceptions::assertReported(QueryException::class);
    }

    public function test_other_errors_are_not_hidden(): void
    {
        $this->expectException(RuntimeException::class);

        Livewire::test(FailingComponent::class)->call('crash');
    }
}

class FailingComponent extends Component
{
    use ShowsBusinessRules;

    public function breakRule(): never
    {
        throw new BusinessRuleViolation('Stok kurang.');
    }

    public function collide(): never
    {
        throw new QueryException('mysql', 'select 1', [], new Exception('SQLSTATE[40001]: Deadlock found when trying to get lock; try restarting transaction'));
    }

    public function crash(): never
    {
        throw new RuntimeException('Something else.');
    }

    public function render(): string
    {
        return '<div></div>';
    }
}

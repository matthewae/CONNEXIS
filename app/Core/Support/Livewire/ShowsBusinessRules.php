<?php

namespace App\Core\Support\Livewire;

use App\Core\Support\BusinessRuleViolation;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Throwable;

/**
 * Shows a broken business rule, or a collision with someone who saves the same data, as a message
 * instead of an error page. Takes an error away as soon as its field has changed.
 */
trait ShowsBusinessRules
{
    public function exceptionShowsBusinessRules(Throwable $e, callable $stopPropagation): void
    {
        if ($e instanceof BusinessRuleViolation) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
            $stopPropagation();
        } elseif (app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($e)) {
            report($e);
            $this->dispatch('toast', message: 'Orang lain sedang menyimpan data yang sama, jadi perubahan ini belum tersimpan. Coba lagi.', type: 'error');
            $stopPropagation();
        }
    }

    public function updatedShowsBusinessRules(string $property): void
    {
        $this->resetValidation($property);
    }

    protected function toast(string $message): void
    {
        $this->dispatch('toast', message: $message, type: 'success');
    }
}

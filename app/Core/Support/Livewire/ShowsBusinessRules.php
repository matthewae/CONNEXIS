<?php

namespace App\Core\Support\Livewire;

use App\Core\Support\BusinessRuleViolation;
use Throwable;

/**
 * Shows a broken business rule as a message instead of an error page, and takes an error away as soon
 * as its field has changed.
 */
trait ShowsBusinessRules
{
    public function exceptionShowsBusinessRules(Throwable $e, callable $stopPropagation): void
    {
        if ($e instanceof BusinessRuleViolation) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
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

<?php

namespace App\Core\Support\Livewire;

use App\Core\Support\BusinessRuleViolation;
use Throwable;

/**
 * Shows a broken business rule as a message instead of an error page.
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

    protected function toast(string $message): void
    {
        $this->dispatch('toast', message: $message, type: 'success');
    }
}

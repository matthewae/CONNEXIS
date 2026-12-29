<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Livewire switches the submit button of a form off while it sends. A button that also asks for that
 * itself is switched on once and off twice when the request fails, so nobody can send the form again.
 */
class SubmitButtonTest extends TestCase
{
    public function test_no_submit_button_stays_off_after_a_failed_request(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (Finder::create()->files()->name('*.blade.php')->in(["{$root}/app", "{$root}/resources/views"]) as $file) {
            preg_match_all('/<button\b(?:[^>"]|"[^"]*")*>/', $file->getContents(), $buttons);

            foreach ($buttons[0] as $button) {
                if (str_contains($button, 'type="submit"') && str_contains($button, 'wire:loading.attr="disabled"')) {
                    $found[] = "{$file->getRelativePathname()}: {$button}";
                }
            }
        }

        $this->assertSame([], $found);
    }
}

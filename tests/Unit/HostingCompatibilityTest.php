<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Shared hosting blocks these functions. They work on a development machine, so nothing else would
 * show the problem before the application is installed.
 */
class HostingCompatibilityTest extends TestCase
{
    private const BLOCKED_FUNCTIONS = [
        'chgrp', 'dl', 'escapeshellarg', 'escapeshellcmd', 'exec', 'fpassthru', 'ftp_exec', 'ini_alter', 'mail',
        'passthru', 'pclose', 'pfsockopen', 'popen', 'posix_getpwuid', 'posix_kill', 'proc_close', 'proc_get_status',
        'proc_nice', 'proc_open', 'proc_terminate', 'readfile', 'shell_exec', 'show_source', 'symlink', 'syslog', 'system',
    ];

    /** Framework calls that use a blocked function, with what to use instead. */
    private const BLOCKED_CALLS = [
        '/Schedule::(?:command|exec|job)\(/' => 'Schedule::call()',
        '/->runInBackground\(/' => 'Schedule::call()',
        '/\bProcess::/' => 'PHP code in the same process',
        '/Storage::(?:response|download)\(|Storage::disk\([^)]*\)->(?:response|download)\(/' => 'BinaryFileResponse',
    ];

    public function test_the_application_uses_nothing_that_the_hosting_blocks(): void
    {
        $functions = '/(?<![\w>:\\\\$])(?<!function )\\\\?('.implode('|', self::BLOCKED_FUNCTIONS).')\s*\(/';
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (Finder::create()->files()->name('*.php')->in(["{$root}/app", "{$root}/bootstrap", "{$root}/config", "{$root}/database", "{$root}/routes"])->exclude('cache') as $file) {
            foreach (explode("\n", $this->withoutComments($file->getContents())) as $number => $line) {
                if (preg_match($functions, $line, $matches) === 1) {
                    $found[] = "{$file->getRelativePathname()}:".($number + 1)." {$matches[1]}()";
                }

                foreach (self::BLOCKED_CALLS as $pattern => $replacement) {
                    if (preg_match($pattern, $line) === 1) {
                        $found[] = "{$file->getRelativePathname()}:".($number + 1)." use {$replacement}";
                    }
                }
            }
        }

        $this->assertSame([], $found);
    }

    private function withoutComments(string $code): string
    {
        $result = '';

        foreach (token_get_all($code) as $token) {
            $isComment = is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true);
            $text = is_array($token) ? $token[1] : $token;
            $result .= $isComment ? str_repeat("\n", substr_count($text, "\n")) : $text;
        }

        return $result;
    }
}

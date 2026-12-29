<?php

namespace App\Core\System;

use App\Core\Notifications\UserNotice;

/**
 * Something a module verifies once every night. Name the class in ModuleDefinition::nightlyChecks().
 */
interface NightlyCheck
{
    /**
     * @return UserNotice|null what administrators must know, or null when everything is in order
     */
    public function run(): ?UserNotice;
}

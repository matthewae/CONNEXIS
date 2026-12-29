<?php

namespace App\Core\Support;

use DomainException;

/**
 * An action broke a business rule. The message is written for the user and is safe to display.
 */
final class BusinessRuleViolation extends DomainException {}

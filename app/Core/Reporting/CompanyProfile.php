<?php

namespace App\Core\Reporting;

use App\Core\Settings\Settings;

/**
 * The name and address of the company at the top of printed documents.
 */
final class CompanyProfile
{
    public function __construct(private readonly Settings $settings) {}

    public function name(): string
    {
        return (string) $this->settings->get('company.name');
    }

    public function address(): string
    {
        return (string) $this->settings->get('company.address');
    }

    public function contact(): string
    {
        return (string) $this->settings->get('company.contact');
    }

    public function taxNumber(): string
    {
        return (string) $this->settings->get('company.tax_number');
    }
}

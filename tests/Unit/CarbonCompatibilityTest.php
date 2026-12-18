<?php

namespace Tests\Unit;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CarbonCompatibilityTest extends TestCase
{
    public function test_date_warnings_are_reported_and_cleared_after_a_valid_date()
    {
        Carbon::createFromFormat('!Y-m-d', '2025-02-29');
        $this->assertGreaterThan(0, Carbon::getLastErrors()['warning_count']);

        $date = Carbon::createFromFormat('!Y-m-d', '2024-02-29');
        $this->assertSame('2024-02-29', $date->toDateString());
        $this->assertSame(0, Carbon::getLastErrors()['warning_count']);
    }
}

<?php

namespace App\Domain\Reports;

final class DemoFeature
{
    public static function enabled(): bool
    {
        return (bool) config('mycare.demo_reports') && app()->environment(['local', 'testing']);
    }
}

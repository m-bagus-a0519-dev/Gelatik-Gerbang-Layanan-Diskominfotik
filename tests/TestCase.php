<?php

namespace Tests;

use App\Models\FeatureSwitch;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Nyalakan sakelar fitur lewat model supaya cache FeatureSwitch ikut dibersihkan. */
    protected function switchOn(string ...$keys): void
    {
        foreach ($keys as $k) {
            FeatureSwitch::where('key', $k)->first()?->update(['status' => 'active']);
        }
    }
}

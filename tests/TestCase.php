<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The data migration imports the configured public holidays into
        // every fresh database. Clear them here, once, so no test depends
        // on them; a test that needs a period creates it explicitly.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)
            && Schema::hasTable('non_teaching_periods')) {
            Schema::getConnection()->table('non_teaching_periods')->delete();
        }
    }
}

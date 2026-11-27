<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * Pengaman: RefreshDatabase MENGHAPUS seluruh isi database.
     * Kalau yang terhubung bukan database khusus test, hentikan sebelum ada yang terhapus.
     */
    protected function beforeRefreshingDatabase(): void
    {
        $database = config('database.connections.' . config('database.default') . '.database');

        if ($database !== 'cargotrace_test') {
            throw new RuntimeException("Test dihentikan: database '{$database}' bukan 'cargotrace_test'.");
        }
    }
}
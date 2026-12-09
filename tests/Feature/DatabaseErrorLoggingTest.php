<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DatabaseErrorLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_logged_errors_in_the_database(): void
    {
        config()->set('logging.default', 'stack');
        config()->set('logging.channels.stack.channels', ['database']);

        Log::error('boom from test');

        $this->assertDatabaseHas('system_error_logs', [
            'message' => 'boom from test',
            'level' => 'ERROR',
            'environment' => 'testing',
        ]);
    }
}

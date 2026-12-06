<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        if (file_exists(storage_path('installed.lock'))) {
            $response->assertOk()->assertSee('KDKMP MONITORING');
        } else {
            $response->assertStatus(302);
        }
    }
}

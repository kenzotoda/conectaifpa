<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('name="description"', false);
        $response->assertSee('vendor/ionicons/ionicons.esm.js', false);
        $response->assertDontSee('unpkg.com/ionicons', false);
    }
}

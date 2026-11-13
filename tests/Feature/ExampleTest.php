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

        $response->assertStatus(200);
    }

    public function test_frontend_routes_can_be_loaded_directly(): void
    {
        foreach (['/login', '/register', '/account', '/shows/1/book'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('id="app"', false);
        }
    }
}

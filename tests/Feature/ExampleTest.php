<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The root address has no page of its own.
     */
    public function test_the_home_page_sends_visitors_to_the_login_or_dashboard(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/admin');
    }
}

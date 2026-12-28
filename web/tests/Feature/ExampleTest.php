<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_root_redirects_visitors_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/dashboard');

        $this->followingRedirects()->get('/')->assertOk();
    }

    public function test_the_health_endpoint_responds(): void
    {
        $this->get('/up')->assertOk();
    }
}

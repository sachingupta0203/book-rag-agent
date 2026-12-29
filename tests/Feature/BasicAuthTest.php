<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BasicAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_is_open_when_no_user_is_set(): void
    {
        $this->get('/books')->assertOk();
    }

    public function test_site_requires_the_password_when_set(): void
    {
        config(['rag.basic_auth.user' => 'me', 'rag.basic_auth.password' => 'pass']);

        $this->get('/books')->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode('me:wrong')])->get('/books')->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Basic '.base64_encode('me:pass')])->get('/books')->assertOk();
        $this->get('/up')->assertOk(); // health check stays open for Docker
    }
}

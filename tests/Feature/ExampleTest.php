<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirectToRoute('login');
        $this->get('/parkings')->assertRedirectToRoute('login');
        $this->get('/login')->assertOk()->assertSee('Вход в аккаунт');
    }
}

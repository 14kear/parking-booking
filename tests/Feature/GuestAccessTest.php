<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuestAccessTest extends TestCase
{
    public function test_guest_can_browse_but_personal_pages_require_login(): void
    {
        $this->get('/')->assertRedirectToRoute('parkings.index');
        $this->get('/parkings')->assertOk();
        $this->get('/vehicles')->assertRedirectToRoute('login');
        $this->get('/login')->assertOk()->assertSee('Вход в аккаунт');
    }
}

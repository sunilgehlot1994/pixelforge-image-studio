<?php

namespace Tests\Feature;

use Tests\TestCase;

final class StudioAccessTest extends TestCase
{
    public function test_guests_are_redirected_to_login_before_accessing_the_studio(): void
    {
        $this->get('/studio')->assertRedirect('/login');
    }
}

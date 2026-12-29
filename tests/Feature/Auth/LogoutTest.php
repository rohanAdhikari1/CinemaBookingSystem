<?php

use App\Models\User;

it('logs the user out and returns to the login page', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/logout')->assertRedirect(route('login'));

    $this->assertGuest();
});

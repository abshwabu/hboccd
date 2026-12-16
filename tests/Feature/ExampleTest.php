<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('root redirects guests to admin login and authenticated users to admin dashboard', function (): void {
    $this->get('/')->assertRedirect('/admin/login');

    $user = User::factory()->create();
    $this->actingAs($user)->get('/')->assertRedirect('/admin');
});

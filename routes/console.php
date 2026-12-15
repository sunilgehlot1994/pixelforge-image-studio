<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:grant-admin {email}', function (string $email) {
    $user = \App\Models\User::where('email', $email)->firstOrFail();
    $user->is_admin = true;
    $user->save();
    $this->info('Admin access granted.');
})->purpose('Grant report access to an existing user');

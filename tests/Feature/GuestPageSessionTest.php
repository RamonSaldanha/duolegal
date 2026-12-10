<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * As páginas abertas ao Google não gravam sessão para quem chega sem o cookie (robôs não
 * guardam cookie: cada visita virava uma linha em `sessions`).
 */
beforeEach(function () {
    config(['session.driver' => 'database']);
});

test('página pública sem cookie não grava sessão nem manda o cookie', function () {
    $this->get('/leis')->assertOk()->assertCookieMissing(config('session.cookie'));
    $this->get('/sitemap.xml')->assertOk();

    expect(DB::table('sessions')->count())->toBe(0);
});

test('o login continua gravando a sessão', function () {
    $this->get('/login')->assertOk()->assertCookie(config('session.cookie'));

    expect(DB::table('sessions')->count())->toBe(1);
});

test('quem entrou continua reconhecido na página pública', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/')->assertRedirect();
});

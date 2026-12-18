<?php

use App\Mail\TicketConfirmation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['services.supabase' => ['url' => 'https://demo.supabase.co', 'secret' => 'sb_secret_test']]);

    $this->order = [
        'full_name' => 'Ado Fan',
        'phone' => '+62 812 0000 0000',
        'quantity' => 2,
        'show_date' => '2026-11-14',
        'tier' => 'VIP',
        'addons' => ['book'],
        'promo' => 'ADO2026',
    ];

    $this->fakeSupabase = fn ($reserve, $user = null) => Http::fake([
        'demo.supabase.co/auth/v1/user' => $user ?? Http::response(['email' => 'fan@example.com']),
        'demo.supabase.co/rest/*' => $reserve,
    ]);
    $this->withToken('token-login');
});

it('menyimpan reservasi ke Supabase lalu mengirim email', function () {
    ($this->fakeSupabase)(Http::response('true'));

    $this->postJson('/ticket/reserve', [...$this->order, 'email' => 'orang-lain@example.com'])
        ->assertOk()
        ->assertJson(['email_sent' => true, 'ticket' => ['total' => 416.5]]);

    Http::assertSent(fn ($request) => $request->url() === 'https://demo.supabase.co/rest/v1/rpc/reserve_ticket'
        && $request->hasHeader('apikey', 'sb_secret_test')
        && $request['ticket']['email'] === 'fan@example.com'
        && $request['ticket']['tier'] === 'VIP'
        && $request['ticket']['quantity'] === 2);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer token-login'));
    Mail::assertSent(TicketConfirmation::class, 'fan@example.com');
});

it('menolak pesanan saat stok tidak cukup', function () {
    ($this->fakeSupabase)(Http::response('false'));

    $this->postJson('/ticket/reserve', $this->order)->assertStatus(409);

    Mail::assertNothingSent();
});

it('tidak mengirim email saat Supabase gagal', function () {
    ($this->fakeSupabase)(Http::response(['message' => 'Invalid API key'], 401));

    $this->postJson('/ticket/reserve', $this->order)->assertStatus(500);

    Mail::assertNothingSent();
});

it('tetap sukses saat reservasi tersimpan tetapi email gagal', function () {
    ($this->fakeSupabase)(Http::response('true'));
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));

    $this->postJson('/ticket/reserve', $this->order)->assertOk()->assertJson(['email_sent' => false]);
});

it('menolak pesanan tanpa login', function () {
    Http::fake();

    $this->withoutToken()->postJson('/ticket/reserve', $this->order)->assertUnauthorized();

    Http::assertNothingSent();
});

it('menolak token login yang tidak sah', function () {
    ($this->fakeSupabase)(Http::response('true'), Http::response(['error_code' => 'bad_jwt'], 403));

    $this->postJson('/ticket/reserve', $this->order)->assertUnauthorized();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/rest/'));
    Mail::assertNothingSent();
});

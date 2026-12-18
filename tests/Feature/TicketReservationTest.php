<?php

use App\Mail\TicketConfirmation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['services.supabase' => ['url' => 'https://demo.supabase.co', 'secret' => 'sb_secret_test']]);

    $this->order = [
        'full_name' => 'Ado Fan',
        'email' => 'fan@example.com',
        'phone' => '+62 812 0000 0000',
        'quantity' => 2,
        'show_date' => '2026-11-14',
        'tier' => 'VIP',
        'addons' => ['book'],
        'promo' => 'ADO2026',
    ];
});

it('menyimpan reservasi ke Supabase lalu mengirim email', function () {
    Http::fake(['demo.supabase.co/*' => Http::response('true', 200, ['Content-Type' => 'application/json'])]);

    $this->postJson('/ticket/reserve', $this->order)
        ->assertOk()
        ->assertJson(['email_sent' => true, 'ticket' => ['total' => 416.5]]);

    Http::assertSent(fn ($request) => $request->url() === 'https://demo.supabase.co/rest/v1/rpc/reserve_ticket'
        && $request->hasHeader('apikey', 'sb_secret_test')
        && $request['ticket']['tier'] === 'VIP'
        && $request['ticket']['quantity'] === 2);
    Mail::assertSent(TicketConfirmation::class);
});

it('menolak pesanan saat stok tidak cukup', function () {
    Http::fake(['demo.supabase.co/*' => Http::response('false', 200, ['Content-Type' => 'application/json'])]);

    $this->postJson('/ticket/reserve', $this->order)->assertStatus(409);

    Mail::assertNothingSent();
});

it('tidak mengirim email saat Supabase gagal', function () {
    Http::fake(['demo.supabase.co/*' => Http::response(['message' => 'Invalid API key'], 401)]);

    $this->postJson('/ticket/reserve', $this->order)->assertStatus(500);

    Mail::assertNothingSent();
});

it('tetap sukses saat reservasi tersimpan tetapi email gagal', function () {
    Http::fake(['demo.supabase.co/*' => Http::response('true', 200, ['Content-Type' => 'application/json'])]);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));

    $this->postJson('/ticket/reserve', $this->order)->assertOk()->assertJson(['email_sent' => false]);
});

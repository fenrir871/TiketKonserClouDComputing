<?php

namespace App\Http\Controllers;

use App\Mail\TicketConfirmation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class TicketController extends Controller

{
    private const TIERS = [
        'VIP'      => ['name' => 'VIP Blue Rose Pass', 'price' => 220],
        'STANDING' => ['name' => 'Standing Rose Arena', 'price' => 145],
        'GENERAL'  => ['name' => 'General Reserved Seating', 'price' => 85],
    ];

    private const ADDONS = [
        'lightstick' => ['name' => 'Blue Rose Penlight', 'price' => 35],
        'hoodie'     => ['name' => "'HIBANA' Tour Hoodie", 'price' => 75],
        'book'       => ['name' => 'Art Photobook', 'price' => 25],
    ];

    public function store(Request $request)
    {
        $supabase = fn () => Http::baseUrl((string) config('services.supabase.url'))
            ->withHeaders(['apikey' => config('services.supabase.secret')]);

        // Supabase Auth yang memastikan token login asli dan belum kedaluwarsa
        $token = $request->bearerToken();
        $user = $token ? $supabase()->withToken($token)->get('/auth/v1/user') : null;

        if (! $user || $user->forbidden()) {
            return response()->json(['message' => 'Silakan login dulu sebelum memesan tiket.'], 401);
        }

        $email = $user->throw()->json('email');

        $data = $request->validate([
            'full_name' => 'required|string|max:100',
            'phone'     => 'required|string|max:30',
            'quantity'  => 'required|integer|min:1|max:4',
            'show_date' => 'required|in:2026-11-14,2026-11-15',
            'tier'      => 'required|in:VIP,STANDING,GENERAL',
            'addons'    => 'array',
            'addons.*'  => 'in:lightstick,hoodie,book',
            'promo'     => 'nullable|string|max:30',
        ]);

        // Hitung ulang di server supaya harga tidak bisa dimanipulasi dari browser
        $tier   = self::TIERS[$data['tier']];
        $qty    = (int) $data['quantity'];
        $addons = collect($data['addons'] ?? [])->map(fn ($k) => self::ADDONS[$k]);

        $gross    = ($tier['price'] + $addons->sum('price')) * $qty;
        $discount = in_array(strtoupper($data['promo'] ?? ''), ['ADO2026', 'AISHITE']) ? $gross * 0.15 : 0;
        $total    = $gross - $discount;

        $ticket = [
            'pass_id'   => 'ADO-' . random_int(100000, 999999) . '-2026',
            'name'      => $data['full_name'],
            'email'     => $email,
            'phone'     => $data['phone'],
            'date'      => $data['show_date'],
            'tier'      => $tier['name'],
            'quantity'  => $qty,
            'addons'    => $addons->pluck('name')->all(),
            'discount'  => $discount,
            'total'     => $total,
        ];

        $reserved = $supabase()
            ->post('/rest/v1/rpc/reserve_ticket', [
                'ticket' => [...$ticket, 'tier' => $data['tier']],
            ])
            ->throw()
            ->json();

        if ($reserved !== true) {
            return response()->json(['message' => 'Maaf, sisa tiket untuk kategori dan tanggal ini tidak cukup.'], 409);
        }

        // Reservasi sudah tersimpan, jadi email yang gagal tidak boleh membuat pembeli memesan dua kali
        $emailSent = true;
        try {
            Mail::to($ticket['email'])->send(new TicketConfirmation($ticket));
        } catch (\Throwable $e) {
            report($e);
            $emailSent = false;
        }

        return response()->json(['ok' => true, 'ticket' => $ticket, 'email_sent' => $emailSent]);
    }
}
-- Jalankan sekali di Supabase Dashboard > SQL Editor.

create table public.ticket_stock (
    show_date date not null,
    tier text not null,
    remaining integer not null check (remaining >= 0),
    primary key (show_date, tier)
);

create table public.reservations (
    pass_id text primary key,
    show_date date not null,
    tier text not null,
    name text not null,
    email text not null,
    phone text not null,
    quantity integer not null check (quantity between 1 and 4),
    addons jsonb not null default '[]',
    discount numeric(10, 2) not null,
    total numeric(10, 2) not null,
    created_at timestamptz not null default now(),
    foreign key (show_date, tier) references public.ticket_stock (show_date, tier)
);

insert into public.ticket_stock (show_date, tier, remaining) values
    ('2026-11-14', 'VIP', 50), ('2026-11-14', 'STANDING', 150), ('2026-11-14', 'GENERAL', 300),
    ('2026-11-15', 'VIP', 50), ('2026-11-15', 'STANDING', 150), ('2026-11-15', 'GENERAL', 300);

-- Browser hanya boleh membaca stok. Reservasi berisi data pribadi, jadi tanpa policy = tertutup.
alter table public.ticket_stock enable row level security;
alter table public.reservations enable row level security;
revoke all on public.ticket_stock, public.reservations from anon, authenticated;
grant select on public.ticket_stock to anon, authenticated;
grant select, insert, update, delete on public.ticket_stock, public.reservations to service_role;
create policy "Stok boleh dibaca siapa saja" on public.ticket_stock
    for select to anon, authenticated using (true);

-- Sama dengan tombol "Enable Realtime" di Table Editor.
alter publication supabase_realtime add table public.ticket_stock;

-- Kurangi stok dan simpan reservasi dalam satu transaksi supaya tiket tidak terjual melebihi stok.
create function public.reserve_ticket(ticket jsonb) returns boolean
language plpgsql set search_path = '' as $$
begin
    update public.ticket_stock
    set remaining = remaining - (ticket->>'quantity')::integer
    where show_date = (ticket->>'date')::date
        and tier = ticket->>'tier'
        and remaining >= (ticket->>'quantity')::integer;

    if not found then
        return false;
    end if;

    insert into public.reservations (pass_id, show_date, tier, name, email, phone, quantity, addons, discount, total)
    values (
        ticket->>'pass_id', (ticket->>'date')::date, ticket->>'tier', ticket->>'name', ticket->>'email',
        ticket->>'phone', (ticket->>'quantity')::integer, ticket->'addons',
        (ticket->>'discount')::numeric, (ticket->>'total')::numeric
    );

    return true;
end;
$$;

revoke execute on function public.reserve_ticket(jsonb) from public, anon, authenticated;
grant execute on function public.reserve_ticket(jsonb) to service_role;

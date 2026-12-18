import { createClient } from '@supabase/supabase-js';

const supabase = createClient(
    import.meta.env.VITE_SUPABASE_URL,
    import.meta.env.VITE_SUPABASE_ANON_KEY,
);

const showDate = document.getElementById('showDate');

async function fetchStock() {
    const date = showDate.value;
    const { data, error } = await supabase
        .from('ticket_stock')
        .select('tier, remaining')
        .eq('show_date', date);

    if (error) return console.error('Gagal mengambil stok tiket:', error.message);
    if (date !== showDate.value) return; // tanggal sudah diganti selagi menunggu

    data.forEach(({ tier, remaining }) => {
        document.querySelector(`[data-stock="${tier}"]`).textContent =
            remaining > 0 ? `${remaining} left` : 'SOLD OUT';
    });
}

showDate.addEventListener('change', fetchStock);
fetchStock();

supabase
    .channel('realtime-ticket-stock')
    .on('postgres_changes', { event: '*', schema: 'public', table: 'ticket_stock' }, (payload) => {
        console.log('Realtime Event:', payload.eventType, payload.new);
        fetchStock();
    })
    .subscribe((status) => {
        console.log('Supabase channel status:', status);
        // Ambil ulang setelah tersambung, supaya perubahan selama koneksi putus tidak terlewat.
        if (status === 'SUBSCRIBED') fetchStock();
    });

import { createClient } from '@supabase/supabase-js';

const supabase = createClient(
    import.meta.env.VITE_SUPABASE_URL,
    import.meta.env.VITE_SUPABASE_ANON_KEY,
);

window.supabase = supabase; // dipakai handleFormSubmit di welcome.blade.php

const authForm = document.getElementById('auth-form');
const authMessage = document.getElementById('auth-message');

// Link verifikasi yang kedaluwarsa kembali ke sini dengan pesan error di URL
authMessage.textContent = new URLSearchParams(window.location.hash.slice(1)).get('error_description');

supabase.auth.onAuthStateChange((event, session) => {
    document.getElementById('auth-panel').classList.toggle('hidden', !!session);
    document.getElementById('ado-booking-form').classList.toggle('hidden', !session);

    // Event ini juga muncul saat token diperbarui, jadi centang hanya dihapus kalau akunnya berganti
    const emailInput = document.getElementById('email');
    const email = session?.user.email ?? '';
    if (emailInput.value !== email) document.getElementById('email-confirm').checked = false;
    emailInput.value = email;
});

authForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const button = event.submitter;
    const credentials = {
        email: document.getElementById('auth-email').value.trim(),
        password: document.getElementById('auth-password').value,
    };

    button.disabled = true;
    authMessage.textContent = '';

    if (button.value === 'register') {
        const { data, error } = await supabase.auth.signUp({
            ...credentials,
            options: { emailRedirectTo: window.location.origin },
        });
        if (error) authMessage.textContent = error.message;
        // Supabase tidak memberi error untuk email yang sudah terdaftar, hanya identities kosong
        else if (data.user?.identities?.length === 0) authMessage.textContent = 'This email is already registered. Please log in.';
        else if (!data.session) authMessage.textContent = `Check ${credentials.email} and click the link to verify your account.`;
    } else {
        const { error } = await supabase.auth.signInWithPassword(credentials);
        if (error) authMessage.textContent = error.message;
    }

    if (!authMessage.textContent) authForm.reset();
    button.disabled = false;
});

document.querySelectorAll('[data-logout]').forEach((button) => button.addEventListener('click', async () => {
    await supabase.auth.signOut({ scope: 'local' });
    document.getElementById('auth-email').focus();
}));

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

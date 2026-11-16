// Pencarian koordinat di form lokasi. Hasil dari layanan luar ditampilkan lewat textContent
// (bukan innerHTML) supaya teks dari luar tidak pernah dijalankan sebagai HTML.
function initGeocoder() {
    const box = document.getElementById('geocode-box');
    if (!box) return;

    const queryInput = document.getElementById('geocode-query');
    const button = document.getElementById('geocode-button');
    const status = document.getElementById('geocode-status');
    const list = document.getElementById('geocode-results');
    const field = (id) => document.getElementById(id);

    // Mengisi kolom lalu memicu "change" supaya penanda di peta ikut pindah (dikerjakan maps.js).
    const setValue = (id, value) => {
        const el = field(id);
        if (!el || value === null || value === undefined || value === '') return;
        el.value = value;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const choose = (result) => {
        setValue('latitude', result.latitude);
        setValue('longitude', result.longitude);
        setValue('country_code', result.country_code);
        setValue('city', result.city);

        // Nama hanya diisi kalau masih kosong, supaya tidak menimpa ketikan sendiri.
        if (!field('name').value.trim()) {
            setValue('name', result.name || result.label.split(',')[0]);
        }

        status.textContent = 'Koordinat terisi. Periksa penandanya di peta, lalu klik peta untuk menggesernya jika perlu.';
        list.replaceChildren();
    };

    const render = (results) => {
        results.forEach((result) => {
            const item = document.createElement('li');
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.className =
                'w-full rounded-lg bg-white px-3 py-2 text-left text-sm ring-1 ring-slate-200 hover:bg-tide-50 focus-visible:outline-2 focus-visible:outline-tide-500';
            choice.textContent = result.label;
            choice.addEventListener('click', () => choose(result));
            item.append(choice);
            list.append(item);
        });
    };

    async function search() {
        const query = queryInput.value.trim();

        if (query.length < 3) {
            status.textContent = 'Ketik minimal 3 huruf.';
            return;
        }

        button.disabled = true;
        status.textContent = 'Mencari...';
        list.replaceChildren();

        try {
            const response = await fetch(`${box.dataset.url}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
            });

            if (response.status === 429) {
                status.textContent = 'Terlalu sering mencari. Tunggu sebentar, lalu coba lagi.';
                return;
            }

            let data = null;
            try {
                data = await response.json();
            } catch {
                // Jawaban bukan JSON; ditangani di bawah.
            }

            if (!data) {
                status.textContent = 'Jawaban server tidak bisa dibaca. Klik peta untuk mengisi koordinat.';
                return;
            }
            if (data.errors && data.errors.q) {
                status.textContent = data.errors.q[0];
                return;
            }
            if (!data.ok) {
                status.textContent = data.message || 'Pencarian gagal. Klik peta untuk mengisi koordinat.';
                return;
            }
            if (!data.results.length) {
                status.textContent = 'Tidak ada hasil. Coba nama lain, atau klik langsung di peta.';
                return;
            }

            status.textContent = `${data.results.length} hasil. Pilih yang sesuai:`;
            render(data.results);
        } catch {
            status.textContent = 'Tidak bisa menghubungi server. Periksa koneksi internetmu.';
        } finally {
            button.disabled = false;
        }
    }

    button.addEventListener('click', search);

    // Enter menjalankan pencarian, bukan mengirim form lokasi.
    queryInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            search();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initGeocoder);
} else {
    initGeocoder();
}
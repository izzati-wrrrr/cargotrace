import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

// Perbaikan ikon penanda: Vite tidak menemukan gambar bawaan Leaflet secara otomatis.
L.Icon.Default.mergeOptions({
    iconRetinaUrl: markerIcon2x,
    iconUrl: markerIcon,
    shadowUrl: markerShadow,
});

const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

// Warna penanda per tingkat delay: [warna titik, warna denyut]. Nilai tetap, bukan dari database.
const DELAY_COLORS = {
    NONE: ['#22c55e', 'rgb(34 197 94 / 0.55)'],
    LOW: ['#facc15', 'rgb(250 204 21 / 0.6)'],
    MEDIUM: ['#fb923c', 'rgb(251 146 60 / 0.6)'],
    HIGH: ['#ef4444', 'rgb(239 68 68 / 0.6)'],
};

// Peta dasar OpenStreetMap yang dipakai di semua halaman (nama negara dan kota terbaca).
export function baseMap(el, center = [10, 20], zoom = 2) {
    const map = L.map(el, { worldCopyJump: true }).setView(center, zoom);
    L.tileLayer(TILE_URL, { attribution: TILE_ATTR, maxZoom: 19 }).addTo(map);
    return map;
}

// Titik berdenyut sebagai penanda (hanya berisi warna tetap, tanpa data dari pengguna).
function pulseIcon(delay) {
    const [color, glow] = DELAY_COLORS[delay] || DELAY_COLORS.NONE;

    return L.divIcon({
        className: 'ct-marker',
        html: `<span class="ct-dot" style="background:${color};--ct-glow:${glow}"></span>`,
        iconSize: [18, 18],
        iconAnchor: [9, 9],
        popupAnchor: [0, -10],
    });
}

// Popup dibuat lewat textContent supaya teks dari database tidak dijalankan sebagai HTML.
function popupBox(lines, linkUrl = null) {
    const box = document.createElement('div');

    lines.filter(Boolean).forEach((text, i) => {
        const row = document.createElement('div');
        if (i === 0) {
            row.style.fontWeight = '600';
        }
        if (i === 0 && linkUrl) {
            const link = document.createElement('a');
            link.href = linkUrl;
            link.textContent = text;
            row.append(link);
        } else {
            row.textContent = text;
        }
        box.append(row);
    });

    return box;
}

// 1) Peta untuk memilih koordinat di form lokasi.
function initPicker() {
    const el = document.getElementById('location-picker');
    if (!el) return;

    const latInput = document.getElementById('latitude');
    const lngInput = document.getElementById('longitude');
    const lat = parseFloat(latInput.value);
    const lng = parseFloat(lngInput.value);
    const hasPoint = !isNaN(lat) && !isNaN(lng);

    const map = baseMap(el, hasPoint ? [lat, lng] : [10, 20], hasPoint ? 6 : 2);
    let marker = hasPoint ? L.marker([lat, lng]).addTo(map) : null;

    const setPoint = (latlng) => {
        latInput.value = latlng.lat.toFixed(7);
        lngInput.value = latlng.lng.toFixed(7);
        if (marker) {
            marker.setLatLng(latlng);
        } else {
            marker = L.marker(latlng).addTo(map);
        }
    };

    // wrap(): kalau peta digeser ke "dunia kedua", longitude dikembalikan ke -180..180.
    map.on('click', (e) => setPoint(e.latlng.wrap()));

    // Kalau koordinat diketik manual (atau diisi pencarian), penanda ikut pindah.
    [latInput, lngInput].forEach((input) => {
        input.addEventListener('change', () => {
            const la = parseFloat(latInput.value);
            const ln = parseFloat(lngInput.value);
            if (!isNaN(la) && !isNaN(ln) && la >= -90 && la <= 90 && ln >= -180 && ln <= 180) {
                setPoint(L.latLng(la, ln));
                map.setView([la, ln], Math.max(map.getZoom(), 5));
            }
        });
    });
}

// 2) Peta ringkasan semua lokasi di halaman daftar.
function initOverview() {
    const el = document.getElementById('locations-overview');
    if (!el) return;

    const points = JSON.parse(el.dataset.points || '[]');
    const map = baseMap(el);
    const markers = [];

    points.forEach((p) => {
        const marker = L.marker([p.latitude, p.longitude]).addTo(map);
        marker.bindPopup(
            popupBox([p.name, [p.city, p.country_code].filter(Boolean).join(', ') + ' - ' + p.type]),
        );
        markers.push(marker);
    });

    if (markers.length) {
        map.fitBounds(L.featureGroup(markers).getBounds(), { padding: [30, 30], maxZoom: 5 });
    }
}

// 3) Peta rute satu shipment: asal, tujuan, titik tracking, dan garis perjalanan.
function initShipmentMap() {
    const el = document.getElementById('shipment-map');
    if (!el) return;

    const data = JSON.parse(el.dataset.map);
    const map = baseMap(el);

    const origin = L.latLng(data.origin.lat, data.origin.lng);
    const destination = L.latLng(data.destination.lat, data.destination.lng);
    const traveled = data.points.map((p) => L.latLng(p.lat, p.lng));

    // Sisa perjalanan: garis putus-putus lurus (perkiraan, bukan rute sebenarnya).
    const from = traveled.length ? traveled[traveled.length - 1] : origin;
    L.polyline([from, destination], { color: '#0e2f40', weight: 2, dashArray: '6 8', opacity: 0.7 }).addTo(map);

    // Perjalanan yang sudah terjadi: garis kuning tua.
    if (traveled.length > 1) {
        L.polyline(traveled, { color: '#d97706', weight: 4 }).addTo(map);
    }

    L.circleMarker(origin, { radius: 8, color: '#ffffff', weight: 3, fillColor: '#0e2f40', fillOpacity: 1 })
        .bindPopup(popupBox(['Asal', data.origin.name])).addTo(map);
    L.circleMarker(destination, { radius: 8, color: '#ffffff', weight: 3, fillColor: '#ef4444', fillOpacity: 1 })
        .bindPopup(popupBox(['Tujuan', data.destination.name])).addTo(map);

    data.points.forEach((p, i) => {
        const isLast = i === data.points.length - 1;

        if (isLast) {
            // Posisi terakhir: titik berdenyut (merah kalau event itu exception).
            L.marker([p.lat, p.lng], { icon: pulseIcon(p.exception ? 'HIGH' : 'LOW') })
                .bindPopup(popupBox([p.type, p.time, p.place])).addTo(map);
        } else {
            L.circleMarker([p.lat, p.lng], {
                radius: 5,
                color: '#ffffff',
                weight: 2,
                fillColor: p.exception ? '#ef4444' : '#d97706',
                fillOpacity: 1,
            }).bindPopup(popupBox([p.type, p.time, p.place])).addTo(map);
        }
    });

    map.fitBounds(L.latLngBounds([origin, destination, ...traveled]), { padding: [40, 40], maxZoom: 8 });
}

// 4) Peta dashboard: posisi terakhir semua shipment yang masih berjalan.
function initDashboardMap() {
    const el = document.getElementById('dashboard-map');
    if (!el) return;

    const shipments = JSON.parse(el.dataset.shipments || '[]');
    const map = baseMap(el);
    const bounds = [];

    shipments.forEach((s) => {
        const origin = L.latLng(s.origin[0], s.origin[1]);
        const destination = L.latLng(s.destination[0], s.destination[1]);
        const current = L.latLng(s.current[0], s.current[1]);

        // Garis putus-putus tipis = rute asal ke tujuan (garis lurus perkiraan).
        L.polyline([origin, destination], { color: '#0e2f40', weight: 1.5, dashArray: '4 6', opacity: 0.45 }).addTo(map);

        L.marker(current, { icon: pulseIcon(s.delay) })
            .bindPopup(popupBox([s.number, s.status, s.route, s.delay_label, s.time], s.url))
            .addTo(map);

        bounds.push(origin, destination, current);
    });

    if (bounds.length) {
        map.fitBounds(L.latLngBounds(bounds), { padding: [40, 40], maxZoom: 5 });
    }
}

function init() {
    initPicker();
    initOverview();
    initShipmentMap();
    initDashboardMap();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
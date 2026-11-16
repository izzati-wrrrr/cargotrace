<?php

return [
    // Alamat layanan bisa diganti lewat .env tanpa mengubah kode.
    'url' => env('GEOCODER_URL', 'https://nominatim.openstreetmap.org/search'),

    // Wajib mengidentifikasi aplikasi dan kontak (kebijakan Nominatim).
    'user_agent' => env('GEOCODER_USER_AGENT', 'CargoTrace/1.0 (student project)'),

    // Lama hasil pencarian disimpan di cache.
    'cache_days' => 30,
];
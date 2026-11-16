<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Mencari koordinat lewat Nominatim (OpenStreetMap).
 * Aturan layanan: maksimal 1 permintaan per detik untuk seluruh aplikasi, wajib User-Agent yang
 * mengidentifikasi aplikasi, hasil sebaiknya di-cache, dan pencarian hanya dipicu pengguna.
 * https://operations.osmfoundation.org/policies/nominatim/
 */
class GeocodingService
{
    public function search(string $query): array
    {
        $query = trim(preg_replace('/\s+/', ' ', $query) ?? '');

        if (mb_strlen($query) < 3) {
            return $this->failure('Ketik minimal 3 huruf.');
        }

        $key = 'geocode:' . sha1(mb_strtolower($query));

        // Pencarian yang sudah pernah dilakukan diambil dari cache, layanan tidak dipanggil lagi.
        $cached = Cache::get($key);
        if ($cached !== null) {
            return ['ok' => true, 'message' => null, 'results' => $cached, 'cached' => true];
        }

        // Batas 1 permintaan per detik untuk seluruh aplikasi (bukan per pengguna).
        if (RateLimiter::tooManyAttempts('geocoder', 1)) {
            return $this->failure('Layanan pencarian sedang sibuk. Coba lagi sebentar lagi.');
        }
        RateLimiter::hit('geocoder', 1);

        try {
            $response = Http::withHeaders(['User-Agent' => config('geocoder.user_agent')])
                ->acceptJson()
                ->timeout(6)
                ->get(config('geocoder.url'), [
                    'q' => $query,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'limit' => 5,
                    'accept-language' => 'id,en',
                ]);
        } catch (Throwable $e) {
            Log::warning('Geocoding gagal terhubung', ['exception' => $e->getMessage()]);

            return $this->failure('Tidak bisa terhubung ke layanan pencarian. Klik peta untuk mengisi koordinat.');
        }

        if (in_array($response->status(), [403, 429], true)) {
            Log::warning('Geocoding ditolak layanan', ['status' => $response->status()]);

            return $this->failure('Layanan pencarian menolak permintaan untuk sementara. Klik peta untuk mengisi koordinat.');
        }

        if (! $response->successful()) {
            Log::warning('Geocoding mengembalikan status ' . $response->status());

            return $this->failure('Layanan pencarian sedang bermasalah. Klik peta untuk mengisi koordinat.');
        }

        $data = $response->json();

        if (! is_array($data)) {
            return $this->failure('Jawaban layanan pencarian tidak bisa dibaca. Klik peta untuk mengisi koordinat.');
        }

        $results = collect($data)
            ->map(fn ($item) => $this->normalize($item))
            ->filter()
            ->values()
            ->all();

        // Hasil kosong disimpan lebih singkat; kegagalan tidak pernah disimpan.
        Cache::put($key, $results, $results ? now()->addDays((int) config('geocoder.cache_days', 30)) : now()->addDay());

        return ['ok' => true, 'message' => null, 'results' => $results, 'cached' => false];
    }

    /** Hanya menerima hasil dengan koordinat valid; semua teks dipotong agar tidak berlebihan. */
    private function normalize(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }

        $lat = $item['lat'] ?? null;
        $lon = $item['lon'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        $lat = (float) $lat;
        $lon = (float) $lon;

        if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
            return null;
        }

        $address = is_array($item['address'] ?? null) ? $item['address'] : [];
        $country = strtoupper((string) ($address['country_code'] ?? ''));
        $city = $address['city'] ?? $address['town'] ?? $address['village'] ?? $address['municipality'] ?? $address['county'] ?? null;

        return [
            'label' => mb_substr((string) ($item['display_name'] ?? ''), 0, 200),
            'name' => mb_substr((string) ($item['name'] ?? ''), 0, 120),
            'city' => $city ? mb_substr((string) $city, 0, 120) : null,
            'country_code' => preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null,
            'latitude' => round($lat, 7),
            'longitude' => round($lon, 7),
        ];
    }

    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'results' => [], 'cached' => false];
    }
}
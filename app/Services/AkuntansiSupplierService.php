<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AkuntansiSupplierService
{
    protected string $baseUrl;
    protected string $apiKey;
    protected bool $verifySsl;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.akuntansi.url', ''), '/');
        $this->apiKey = (string) config('services.akuntansi.key', '');
        $this->verifySsl = (bool) config('services.akuntansi.verify_ssl', true);
    }

    /**
     * Ambil daftar supplier dari API Akuntansi (di-cache 5 menit).
     *
     * @return array<int|string, string> [id => nama]
     */
    public function getSupplierOptions(?string $search = null): array
    {
        $suppliers = $this->fetchSuppliers($search);

        $options = [];
        foreach ($suppliers as $supplier) {
            if (isset($supplier['id'], $supplier['nama'])) {
                $options[$supplier['id']] = $supplier['nama'];
            }
        }

        return $options;
    }

    /**
     * Cari data supplier berdasarkan ID dari daftar supplier Akuntansi.
     *
     * @return array<string, mixed>|null
     */
    public function findSupplierById(?int $id): ?array
    {
        if (!$id) {
            return null;
        }

        foreach ($this->fetchSuppliers() as $supplier) {
            if ((int) ($supplier['id'] ?? 0) === $id) {
                return $supplier;
            }
        }

        return null;
    }

    /**
     * Update data supplier di Akuntansi via API.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function updateSupplier(int $id, array $payload): ?array
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $this->apiKey,
                'Accept' => 'application/json',
            ])
                ->withOptions(['verify' => $this->verifySsl])
                ->timeout(5)
                ->put($this->baseUrl . '/api/supplier/' . $id, $payload);

            if ($response->successful()) {
                Cache::forget('akuntansi_suppliers_' . md5(''));

                return $response->json('data') ?? $response->json();
            }

            Log::warning('Gagal update supplier di Akuntansi', [
                'id' => $id,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error update supplier Akuntansi: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Ambil daftar lengkap supplier dari API Akuntansi.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchSuppliers(?string $search = null): array
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            return [];
        }

        $cacheKey = 'akuntansi_suppliers_' . md5((string) $search);

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($search) {
            try {
                $response = Http::withHeaders([
                    'X-API-KEY' => $this->apiKey,
                    'Accept' => 'application/json',
                ])
                    ->withOptions(['verify' => $this->verifySsl])
                    ->timeout(5)
                    ->get($this->baseUrl . '/api/supplier/list', array_filter([
                        'search' => $search,
                    ]));

                if ($response->successful()) {
                    return $response->json('data', []) ?? [];
                }

                Log::warning('Gagal mengambil data supplier dari Akuntansi', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Error koneksi API supplier Akuntansi: ' . $e->getMessage());
            }

            return [];
        });
    }

    /**
     * Cari atau buat supplier baru di Akuntansi via API.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function resolveOrCreate(array $payload): ?array
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => $this->apiKey,
                'Accept' => 'application/json',
            ])
                ->withOptions(['verify' => $this->verifySsl])
                ->timeout(5)
                ->post($this->baseUrl . '/api/supplier/resolve-or-create', $payload);

            if ($response->successful()) {
                Cache::forget('akuntansi_suppliers_' . md5(''));
                return $response->json('data');
            }

            Log::warning('Gagal resolveOrCreate supplier di Akuntansi', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error resolveOrCreate supplier Akuntansi: ' . $e->getMessage());
        }

        return null;
    }
}

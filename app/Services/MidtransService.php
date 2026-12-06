<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransService
{
    private readonly ?string $serverKey;

    private readonly bool $isProduction;

    public function __construct()
    {
        $this->serverKey = config('services.midtrans.server_key');
        $this->isProduction = (bool) config('services.midtrans.is_production', false);
    }

    /**
     * Cek apakah API Key Midtrans sudah dikonfigurasi.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->serverKey);
    }

    /**
     * URL dasar Midtrans API berdasarkan environment.
     */
    public function getBaseUrl(): string
    {
        return $this->isProduction
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2';
    }

    /**
     * Buat transaksi Direct QRIS (Core API).
     *
     * @return array{
     *     order_id: string,
     *     transaction_id: string,
     *     qr_url: string,
     *     qr_string: string,
     *     status: string,
     *     is_mock: bool
     * }
     */
    public function createQrisTransaction(string $orderId, int $grossAmount): array
    {
        if (! $this->isConfigured()) {
            // Mode Mock / Fallback cerdas jika user belum memasukkan Server Key
            $mockQrString = '00020101021226590016ID.CO.GOPAY.WWW011893600914'.time();
            $mockQrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data='.urlencode($mockQrString);

            return [
                'order_id' => $orderId,
                'transaction_id' => 'mock-'.(string) Str::uuid(),
                'qr_url' => $mockQrUrl,
                'qr_string' => $mockQrString,
                'status' => 'pending',
                'is_mock' => true,
            ];
        }

        $endpoint = $this->getBaseUrl().'/charge';

        $payload = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $grossAmount,
            ],
            'qris' => [
                'acquirer' => 'gopay',
            ],
        ];

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $webhookUrl = config('services.midtrans.webhook_url');
        if (! empty($webhookUrl)) {
            $headers['X-Override-Notification'] = $webhookUrl;
        }

        try {
            $response = Http::withBasicAuth($this->serverKey, '')
                ->connectTimeout(5)
                ->timeout(15)
                ->withHeaders($headers)
                ->post($endpoint, $payload);

            if (! $response->successful()) {
                throw new Exception('Gagal membuat tagihan QRIS ke Midtrans (HTTP '.$response->status().'): '.($response->json('status_message') ?? $response->body()));
            }

            $body = $response->json();
            $midtransStatusCode = is_array($body) ? (int) ($body['status_code'] ?? 200) : 500;
            if (! is_array($body) || $midtransStatusCode >= 400) {
                throw new Exception('Midtrans QRIS Charge ditolak ('.$midtransStatusCode.'): '.(is_array($body) ? ($body['status_message'] ?? 'Unknown error') : 'Invalid response'));
            }

            // Midtrans memberikan actions array yang berisi URL gambar QR
            $qrUrl = null;
            if (isset($body['actions']) && is_array($body['actions'])) {
                foreach ($body['actions'] as $action) {
                    if (($action['name'] ?? '') === 'generate-qr-code') {
                        $qrUrl = $action['url'] ?? null;
                        break;
                    }
                }
            }

            return [
                'order_id' => $body['order_id'] ?? $orderId,
                'transaction_id' => $body['transaction_id'] ?? '',
                'qr_url' => $qrUrl ?? '',
                'qr_string' => $body['qr_string'] ?? '',
                'status' => $body['transaction_status'] ?? 'pending',
                'is_mock' => false,
            ];
        } catch (Exception $e) {
            Log::error('Midtrans Exception: '.$e->getMessage());
            throw $e;
        }
    }

    /**
     * Verifikasi keaslian webhook signature key dari Midtrans.
     * Formula resmi: SHA512(order_id + status_code + gross_amount + server_key).
     * Jika menggunakan Custom RBAC Server Key, verifikasi langsung ke API Status Midtrans
     * (sesuai standar SDK resmi \Midtrans\Notification).
     */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
    {
        if (! $this->isConfigured() || $signatureKey === '' || ! $this->isSafeIdentifier($orderId)) {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$this->serverKey);

        if (hash_equals($expected, $signatureKey)) {
            return true;
        }

        // Fallback untuk Custom RBAC Server Key: cocokkan dengan signature_key resmi dari endpoint status Midtrans
        $remoteStatus = $this->checkStatus($orderId);
        if (! is_array($remoteStatus) || ($remoteStatus['order_id'] ?? '') !== $orderId) {
            return false;
        }

        $remoteSignature = (string) ($remoteStatus['signature_key'] ?? '');

        return $remoteSignature !== '' && hash_equals($remoteSignature, $signatureKey);
    }

    /**
     * Cek status transaksi langsung ke Midtrans API.
     */
    public function checkStatus(string $orderId): ?array
    {
        if (! $this->isConfigured() || ! $this->isSafeIdentifier($orderId)) {
            return null;
        }

        $endpoint = $this->getBaseUrl().'/'.rawurlencode($orderId).'/status';

        $response = Http::withBasicAuth($this->serverKey, '')
            ->connectTimeout(5)
            ->timeout(15)
            ->withHeaders(['Accept' => 'application/json'])
            ->get($endpoint);

        return $response->successful() ? $response->json() : null;
    }

    /**
     * Eksekusi simulasi pembayaran QRIS langsung ke Simulator Midtrans v2
     * agar status di Dashboard Midtrans ikut berubah menjadi Settlement
     * dan memicu pengiriman webhook asli dari server Midtrans.
     */
    public function simulateSandboxQris(string $transactionId): bool
    {
        if ($this->isProduction || ! $this->isConfigured() || str_starts_with($transactionId, 'mock-') || ! $this->isSafeIdentifier($transactionId)) {
            return false;
        }

        $qrUrl = 'https://api.sandbox.midtrans.com/v2/qris/'.rawurlencode($transactionId).'/qr-code';

        try {
            $scanResponse = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64)')
                ->post('https://simulator.sandbox.midtrans.com/v2/qris/payment', [
                    'qrCodeUrl' => $qrUrl,
                ]);

            if (! $scanResponse->successful()) {
                return false;
            }

            $html = $scanResponse->body();
            preg_match('/name="referenceId"[^>]*value="([^"]+)"/is', $html, $refMatch);
            preg_match('/name="exploreData"[^>]*value="([^"]+)"/is', $html, $expMatch);

            $referenceId = html_entity_decode($refMatch[1] ?? '', ENT_QUOTES | ENT_HTML5);
            $exploreData = html_entity_decode($expMatch[1] ?? '', ENT_QUOTES | ENT_HTML5);

            if ($referenceId === '' || $exploreData === '') {
                return false;
            }

            $payResponse = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withUserAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64)')
                ->post('https://simulator.sandbox.midtrans.com/v2/qris/payment/gopay', [
                    'referenceId' => $referenceId,
                    'exploreData' => $exploreData,
                    'issuer' => 'gopay',
                ]);

            return $payResponse->successful();
        } catch (Exception $e) {
            Log::warning('Midtrans Sandbox QRIS simulation warning: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Tolak karakter path-traversal, query string, atau kontrol pada identifier eksternal Midtrans.
     */
    private function isSafeIdentifier(string $value): bool
    {
        if ($value === '' || strlen($value) > 128) {
            return false;
        }

        if (str_contains($value, '/') || str_contains($value, '\\') || str_contains($value, '..') || str_contains($value, '?')) {
            return false;
        }

        return ! preg_match('/[\x00-\x1F\x7F]/', $value);
    }
}

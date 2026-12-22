<?php

namespace App\Http\Controllers;

use App\Models\WebhookEvent;
use App\Services\WhatsappInboundOtp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhook WhatsApp Cloud API (L9).
 *
 * GET  : verifikasi endpoint oleh Meta (hub.verify_token -> hub.challenge).
 * POST : autentikasi X-Hub-Signature-256 lalu simpan event (dedup by
 *        event_id unik). Balasan selalu 200 setelah signature sah agar
 *        Meta tidak mengulang retry selama 7 hari (riset W0.5/W7).
 */
class WebhookWhatsappController extends Controller
{
    public function __construct(private readonly WhatsappInboundOtp $inbound)
    {
    }

    public function verifikasi(Request $request): JsonResponse
    {
        $token = (string) config('services.whatsapp.verify_token');
        /*
         * PHP mengonversi titik pada query string menjadi garis bawah
         * (hub.verify_token -> hub_verify_token), jadi kedua bentuk dibaca.
         * $request->query('a.b') juga memakai dot-notation — jangan dipakai.
         */
        $query = $request->query();
        $diberikan = (string) ($query['hub.verify_token'] ?? $query['hub_verify_token'] ?? '');

        if ($token === '' || ! hash_equals($token, $diberikan)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return response()->json([
            'challenge' => $query['hub.challenge'] ?? $query['hub_challenge'] ?? null,
        ]);
    }

    public function terima(Request $request): JsonResponse
    {
        if (! $this->signatureSah($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $payload = $request->json()->all();

        foreach ($this->eventDari($payload) as $event) {
            /*
             * firstOrCreate = dedup atomik: retry Meta menghasilkan event_id
             * sama -> tidak tersimpan dua kali. Gagal unik karena balapan
             * tetap aman karena satu selalu menang (validitas data, prioritas 1).
             *
             * Event pesan HANYA diproses bila baru tersimpan (wasRecentlyCreated)
             * -> retry Meta s/d 7 hari tidak mengirim ulang OTP.
             */
            $tersimpan = WebhookEvent::firstOrCreate(
                ['event_id' => $event['event_id']],
                $event,
            );

            if ($event['jenis'] === 'pesan' && $tersimpan->wasRecentlyCreated) {
                $this->inbound->proses($event['payload']);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function signatureSah(Request $request): bool
    {
        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret === '') {
            return false;
        }

        $header = (string) $request->header('X-Hub-Signature-256');

        if (! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $diharapkan = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($diharapkan, $header);
    }

    /**
     * Ekstrak event unik dari payload: status pengiriman & pesan masuk.
     * Body tidak valid / tanpa event -> daftar kosong (tidak menyimpan apa-apa).
     *
     * @return list<array{event_id: string, jenis: string, status_kirim: ?string, payload: array}>
     */
    private function eventDari(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $events = [];

        foreach (data_get($payload, 'entry', []) as $entry) {
            foreach (data_get($entry, 'changes', []) as $change) {
                $value = data_get($change, 'value', []);

                foreach (data_get($value, 'statuses', []) as $status) {
                    $id = data_get($status, 'id');

                    if (is_string($id) && $id !== '') {
                        $events[] = [
                            'event_id' => $id,
                            'jenis' => 'status',
                            'status_kirim' => data_get($status, 'status'),
                            'payload' => $status,
                        ];
                    }
                }

                foreach (data_get($value, 'messages', []) as $pesan) {
                    $id = data_get($pesan, 'id');

                    if (is_string($id) && $id !== '') {
                        $events[] = [
                            'event_id' => $id,
                            'jenis' => 'pesan',
                            'status_kirim' => null,
                            'payload' => $pesan,
                        ];
                    }
                }
            }
        }

        return $events;
    }
}

<?php

namespace App\Domain\Devices;

use App\Models\DeviceConnection;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Implementazione candidata per Withings (NON COLLAUDATA: nessuna integrazione fisica eseguita).
 * Endpoint e parametri vanno confermati sulla documentazione corrente
 * https://developer.withings.com/api-reference/ prima del rilascio.
 * Credenziali solo da .env (WITHINGS_CLIENT_ID / WITHINGS_CLIENT_SECRET): nel repository solo segnaposto.
 */
class WithingsProvider implements ScaleProviderInterface
{
    private const AUTH_URL = 'https://account.withings.com/oauth2_user/authorize2';

    private const API = 'https://wbsapi.withings.net';

    public function isConfigured(): bool
    {
        return filled(config('services.withings.client_id')) && filled(config('services.withings.client_secret'));
    }

    public function authorize(string $state): string
    {
        $this->ensureConfigured();

        return self::AUTH_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.withings.client_id'),
            'scope' => 'user.metrics', // scope minimo
            'redirect_uri' => route('me.devices.withings.callback'),
            'state' => $state,
        ]);
    }

    public function exchangeCode(string $code): array
    {
        $this->ensureConfigured();
        $body = Http::asForm()->post(self::API.'/v2/oauth2', [
            'action' => 'requesttoken',
            'grant_type' => 'authorization_code',
            'client_id' => config('services.withings.client_id'),
            'client_secret' => config('services.withings.client_secret'),
            'code' => $code,
            'redirect_uri' => route('me.devices.withings.callback'),
        ])->throw()->json('body');

        return [
            'external_user_id' => (string) ($body['userid'] ?? ''),
            'tokens' => ['access' => $body['access_token'] ?? null, 'refresh' => $body['refresh_token'] ?? null],
            'expires_at' => now()->addSeconds((int) ($body['expires_in'] ?? 0)),
        ];
    }

    public function refresh(DeviceConnection $connection): void
    {
        // Da implementare con lock per connessione e aggiornamento atomico dei token.
        throw new RuntimeException('Refresh Withings non ancora implementato.');
    }

    public function fetchMeasurements(DeviceConnection $connection, ?int $sinceUnix): array
    {
        $body = Http::withToken($connection->encrypted_tokens['access'] ?? '')
            ->asForm()->post(self::API.'/measure', array_filter([
                'action' => 'getmeas',
                'meastype' => 1, // solo peso
                'lastupdate' => $sinceUnix,
            ]))->throw()->json('body');

        $out = [];
        foreach ($body['measuregrps'] ?? [] as $grp) {
            foreach ($grp['measures'] ?? [] as $m) {
                if ((int) $m['type'] !== 1) {
                    continue;
                }
                // value × 10^unit, in decimale
                $kg = BigDecimal::of($m['value'])->multipliedBy(BigDecimal::of(10)->power(max(0, $m['unit'])))
                    ->dividedBy(BigDecimal::of(10)->power(max(0, -$m['unit'])), 2, RoundingMode::HalfUp);
                $out[] = [
                    'external_key' => $grp['grpid'].':1',
                    'measured_at' => Carbon::createFromTimestampUTC($grp['date']),
                    'weight_kg' => (string) $kg,
                ];
            }
        }

        return $out;
    }

    public function subscribe(DeviceConnection $connection): void
    {
        throw new RuntimeException('Sottoscrizione webhook Withings (appli=1) non ancora implementata.');
    }

    public function disconnect(DeviceConnection $connection): void
    {
        // Revoca lato provider da verificare; qui si rimuovono i token locali.
        $connection->update(['encrypted_tokens' => null, 'status' => 'disconnected']);
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Integrazione Withings non configurata.');
        }
    }
}

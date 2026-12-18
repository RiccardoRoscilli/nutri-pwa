<?php

namespace App\Support\Gemini;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Chiamata a Gemini con risposta JSON vincolata a uno schema (stessa tecnica di menu-qr).
 * Se un modello è sovraccarico (503) o ha finito la quota (429) prova il successivo.
 */
class GeminiClient
{
    private const API = 'https://generativelanguage.googleapis.com/v1beta';

    public function __construct(private ?string $key = null, private ?string $model = null)
    {
        $this->key ??= config('services.gemini.key');
        $this->model ??= config('services.gemini.model');
    }

    public static function enabled(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /** @return array{0: Response, 1: string} risposta e modello che ha risposto */
    public function generate(array $parts, array $schema, int $timeout = 75): array
    {
        if (! $this->key) {
            throw new RuntimeException('Lettura automatica non configurata: manca GEMINI_API_KEY.');
        }
        $models = $this->model ? [$this->model] : $this->pickModels();
        if (! $this->model && ($good = Cache::get('gemini.last_ok')) && in_array($good, $models, true)) {
            $models = array_values(array_unique(array_merge([$good], $models)));
        }
        $lastStatus = 0;
        foreach ($models as $model) {
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $this->key])
                    ->timeout($timeout)
                    ->post(self::API."/models/{$model}:generateContent", [
                        'contents' => [['role' => 'user', 'parts' => $parts]],
                        'generationConfig' => [
                            'temperature' => 0,
                            'responseMimeType' => 'application/json',
                            'responseSchema' => $schema,
                        ],
                    ])->throw();
                Cache::put('gemini.last_ok', $model, now()->addDay());

                return [$response, $model];
            } catch (RequestException $e) {
                $lastStatus = $e->response->status();
                if (! in_array($lastStatus, [429, 500, 503, 504], true)) {
                    throw new RuntimeException(self::explain($lastStatus), 0, $e);
                }
                Log::warning("Gemini {$model} non disponibile ({$lastStatus}), provo il modello successivo.");
            } catch (ConnectionException) {
                $lastStatus = 504;
                Log::warning("Gemini {$model} non ha risposto in tempo, provo il modello successivo.");
            }
        }

        throw new RuntimeException(self::explain($lastStatus));
    }

    /** I modelli "flash" che la chiave può usare, dal più recente. */
    private function pickModels(): array
    {
        return Cache::remember('gemini.models', now()->addDay(), function () {
            $models = collect(Http::withHeaders(['x-goog-api-key' => $this->key])
                ->timeout(20)->get(self::API.'/models', ['pageSize' => 1000])->throw()->json('models', []))
                ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
                ->map(fn ($m) => str_replace('models/', '', $m['name']));

            $list = $models->filter(fn ($n) => preg_match('/^gemini-[\d.]+-flash$/', $n))
                ->sortByDesc(fn ($n) => (float) preg_replace('/[^\d.]/', '', $n))->take(3)
                ->merge($models->filter(fn ($n) => $n === 'gemini-flash-latest'))->unique()->values()->all();
            if (! $list) {
                throw new RuntimeException('Nessun modello Gemini adatto disponibile per questa chiave.');
            }

            return $list;
        });
    }

    private static function explain(int $status): string
    {
        return match (true) {
            $status === 429 => 'Il servizio di lettura ha raggiunto il limite per oggi. Riprova più tardi o inserisci i valori a mano.',
            $status === 413 => 'Il file è troppo grande per essere letto. Prova con un PDF più leggero.',
            $status === 400 => 'Il file non è leggibile. Prova con il PDF originale o con una foto più nitida.',
            in_array($status, [401, 403], true) => 'Il servizio di lettura non è configurato correttamente.',
            default => 'Il servizio di lettura non risponde in questo momento. Riprova tra qualche minuto.',
        };
    }
}

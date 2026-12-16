<?php

namespace App\Domain\Devices;

use App\Models\DeviceConnection;

/** Contratto dei provider di bilance connesse (§14). */
interface ScaleProviderInterface
{
    /** URL di autorizzazione OAuth 2.0 (Authorization Code) con state monouso. */
    public function authorize(string $state): string;

    /** Scambia il code e restituisce token + identificativo utente esterno. */
    public function exchangeCode(string $code): array;

    public function refresh(DeviceConnection $connection): void;

    /** @return array<int, array{external_key:string, measured_at:\DateTimeInterface, weight_kg:string}> */
    public function fetchMeasurements(DeviceConnection $connection, ?int $sinceUnix): array;

    public function subscribe(DeviceConnection $connection): void;

    public function disconnect(DeviceConnection $connection): void;

    public function isConfigured(): bool;
}

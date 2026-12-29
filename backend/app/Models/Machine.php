<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\Dispense;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Machine extends Model
{
    protected $fillable = [
        'machine_code',
        'device_uid',
        'name',
        'location',
        'status',
        'last_seen_at',
        'temperature_threshold',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'temperature_threshold' => 'decimal:2',
    ];

    public static function configuredSimulatorCode(): ?string
    {
        $code = trim((string) config('vending.simulator_machine_code', ''));

        return $code === '' ? null : $code;
    }

    public function isAlwaysOnlineSimulator(): bool
    {
        $simulatorCode = self::configuredSimulatorCode();

        if ($simulatorCode === null) {
            return false;
        }

        return strcasecmp(trim((string) $this->machine_code), $simulatorCode) === 0;
    }

    public function simulatorSafeTemperature(): float
    {
        $defaultTemp = (float) config('vending.simulator_default_temperature', 68.0);
        $threshold = $this->temperature_threshold !== null
            ? (float) $this->temperature_threshold
            : 80.0;

        return round(min($defaultTemp, max(20.0, $threshold - 5.0)), 1);
    }

    public static function generateDeviceUid(): string
    {
        return 'DEV-' . strtoupper((string) Str::ulid());
    }

    protected static function booted(): void
    {
        static::creating(function (Machine $machine): void {
            if (empty($machine->device_uid)) {
                $machine->device_uid = self::generateDeviceUid();
            }
        });
    }

    public static function hasValidMqttIdentity(array $payload): bool
    {
        $rawDeviceUid = $payload['device_uid'] ?? null;

        if (is_string($rawDeviceUid) && trim($rawDeviceUid) !== '') {
            return true;
        }

        $machineId = filter_var(
            $payload['machine_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        return $machineId !== false && $machineId >= 1;
    }

    public static function resolveFromMqttPayload(array $payload): ?self
    {
        if (
            array_key_exists('device_uid', $payload)
            && $payload['device_uid'] !== null
            && (! is_string($payload['device_uid']) || trim($payload['device_uid']) !== '')
        ) {
            if (! is_string($payload['device_uid'])) {
                return null;
            }

            $deviceUid = trim($payload['device_uid']);

            $machine = self::query()
                ->where('device_uid', $deviceUid)
                ->first();

            if (! $machine) {
                return null;
            }

            if (array_key_exists('machine_id', $payload) && $payload['machine_id'] !== null) {
                $machineId = filter_var($payload['machine_id'], FILTER_VALIDATE_INT);

                if ($machineId === false || (int) $machineId !== (int) $machine->id) {
                    return null;
                }
            }

            return $machine;
        }

        $machineId = filter_var(
            $payload['machine_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($machineId === false || $machineId < 1) {
            return null;
        }

        return self::find((int) $machineId);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(
            MachineSlot::class,
            'machine_id'
        );
    }

    public function orders(): HasMany
    {
        return $this->hasMany(
            Order::class,
            'machine_id'
        );
    }

    public function telemetries(): HasMany
    {
        return $this->hasMany(
            Telemetry::class,
            'machine_id'
        );
    }

    public function errors(): HasMany
    {
        return $this->hasMany(
            MachineError::class,
            'machine_id'
        );
    }

    public function dispenses(): HasMany
    {
        return $this->hasMany(
            Dispense::class,
            'machine_id'
        );
    }
    public function latestTelemetry(): HasOne
    {
        return $this->hasOne(Telemetry::class)
            ->latestOfMany('created_at');
    }
    public function latestTemperatureTelemetry(): HasOne
    {
        return $this->hasOne(Telemetry::class)->ofMany(
            [
                'created_at' => 'max',
                'id' => 'max',
            ],
            fn(Builder $query) => $query->whereNotNull('temperature')
        );
    }
    public function slotBatches(): HasMany
    {
        return $this->hasMany(
            MachineSlotBatch::class,
            'machine_id'
        );
    }
}

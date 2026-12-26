<?php

return [
    // Masa simpan default (menit) bila restok tidak menyertakan shelf_life_minutes.
    'default_shelf_life_minutes' => (int) env('VENDING_DEFAULT_SHELF_LIFE_MINUTES', 1440),

    // Status "mendekati batas" bila sisa waktu <= rasio ini dari total masa simpan.
    'near_expiry_ratio' => (float) env('VENDING_NEAR_EXPIRY_RATIO', 0.2),

    // Batas waktu (detik) tanpa pesan MQTT sebelum mesin dianggap OFFLINE.
    'machine_offline_timeout_seconds' => (int) env('VENDING_MACHINE_OFFLINE_TIMEOUT_SECONDS', 60),

    // Batas kesegaran telemetry suhu (detik) untuk validasi dispense dan tampilan status.
    'temperature_stale_seconds' => (int) env('VENDING_TEMPERATURE_STALE_SECONDS', 30),
];

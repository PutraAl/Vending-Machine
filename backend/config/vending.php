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

    // Kode mesin tunggal (case-insensitive) yang beroperasi sebagai simulator always-online.
    // Kosongkan via env (VENDING_SIMULATOR_MACHINE_CODE=) untuk menonaktifkan.
    'simulator_machine_code' => trim((string) env('VENDING_SIMULATOR_MACHINE_CODE', 'simulator')),

    // Suhu virtual default (°C) untuk mesin simulator bila telemetry suhu fisik belum ada/basi.
    'simulator_default_temperature' => (float) env('VENDING_SIMULATOR_DEFAULT_TEMPERATURE', 68.0),

    // Otomatis selesaikan proses dispense pada mesin simulator tanpa butuh hardware/MQTT aktif.
    'simulator_auto_dispense' => filter_var(
        env('VENDING_SIMULATOR_AUTO_DISPENSE', true),
        FILTER_VALIDATE_BOOLEAN
    ),

    // Jeda simulasi dispense (detik) sebelum status DISPENSING otomatis menjadi COMPLETED saat di-poll.
    'simulator_dispense_delay_seconds' => max(0, (int) env('VENDING_SIMULATOR_DISPENSE_DELAY_SECONDS', 2)),
];

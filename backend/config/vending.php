<?php

return [
    // Masa simpan default (menit) bila restok tidak menyertakan shelf_life_minutes.
    'default_shelf_life_minutes' => (int) env('VENDING_DEFAULT_SHELF_LIFE_MINUTES', 1440),

    // Status "mendekati batas" bila sisa waktu <= rasio ini dari total masa simpan.
    'near_expiry_ratio' => (float) env('VENDING_NEAR_EXPIRY_RATIO', 0.2),
];

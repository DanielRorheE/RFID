<?php

return [

    /*
    |--------------------------------------------------------------------------
    | RFID Kiosk Settings
    |--------------------------------------------------------------------------
    |
    | The device token must match the token flashed into the ESP32 firmware.
    | It is stored in the database as a SHA-256 hash, never in plain text.
    |
    */

    'device_token' => env('RFID_DEVICE_TOKEN', 'change-this-device-token'),

    'loan_days' => (int) env('RFID_LOAN_DAYS', 7),

];

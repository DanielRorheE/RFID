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

    'auto_borrow_loan_days' => (int) env('RFID_AUTO_BORROW_LOAN_DAYS', 2),

    'return_confirm_seconds' => (int) env('RFID_RETURN_CONFIRM_SECONDS', 12),

    'qr_checkout_timeout_seconds' => (int) env('RFID_QR_CHECKOUT_TIMEOUT_SECONDS', 300),

    'borrower_session_timeout_seconds' => (int) env('RFID_BORROWER_SESSION_TIMEOUT_SECONDS', 10),

    'scan_debounce_milliseconds' => (int) env('RFID_SCAN_DEBOUNCE_MILLISECONDS', 1800),

    'audio_events' => [
        'ON_USER_ID_SCANNED' => 'Borrow guidelines',
        'ON_BORROW_SUCCESS' => 'Borrow confirmed',
        'ON_RETURN_FIRST_SCAN' => 'Scan again to confirm return',
        'ON_RETURN_SUCCESS' => 'Return confirmed',
        'ON_SCAN_ERROR' => 'Error / invalid scan',
    ],

];

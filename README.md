# RFID Smart Borrowing System

An RFID-driven asset lending kiosk with a Laravel dashboard. An ESP32 DevKit V1 with an MFRC522 reader identifies a borrower card and an item tag; the server creates or closes the loan and the kiosk confirms with OLED text, green/red LEDs and an active buzzer. The dashboard updates live.

## Features

- **RFID-first checkout** — scan borrower card, then item tag. No manual typing at the kiosk.
- **Return mode** — switch the kiosk from the dashboard; scan an item to check it back in.
- **Live dashboard** — inventory stats, overdue tracking, kiosk status, trend chart and a 5-second activity feed.
- **Full CRUD** — items, borrowers and loans with search, filters and validation.
- **Audit trail** — every accepted and rejected tag read is stored in `scan_events` with UID and device.
- **Secure device API** — ESP32 authenticates with `X-Device-Token`; only the SHA-256 hash is stored.
- **Simulation tool** — inject a tag UID from the dashboard to test the complete flow without hardware.
- **Documentation-aligned firmware** — pins, 200ms/600ms feedback and the 10-second borrower tap timeout follow the project PDF.
- **Google Sheets mirror** — every borrow/return is also appended to a Sheet through an Apps Script web app.

## Stack

| Layer | Technology |
| --- | --- |
| Backend | Laravel 12, SQLite, Eloquent |
| Frontend | Blade + Tailwind CSS 4 (Vite), vanilla JS polling |
| Firmware | Arduino C++ (ESP32, MFRC522, SSD1306, ArduinoJson) |
| Transport | WiFi HTTP REST (`/api/device/state`, `/api/scans`, `/api/device/heartbeat`) |
| Remote log | Google Sheets via Apps Script web app (`sendLog`) |

## Quick start

```powershell
# 1. Install dependencies
composer install
npm install
npm run build

# 2. Prepare database (SQLite file is already present)
php artisan migrate --seed --force

# 3. Serve the app on your LAN so the ESP32 can reach it
php artisan serve --host=0.0.0.0 --port=8000
```

Open <http://localhost:8000> and sign in with:

| Email | Password |
| --- | --- |
| `admin@rfid.local` | `password` |

Change this password before any real deployment.

## RFID flow

1. Borrower taps their ID card → server matches `borrowers.tag_uid`, OLED shows `Hi <name>` / `Tap the item now`, green LED + **short 200ms beep**.
2. Borrower taps an item tag → server matches `items.uid`, creates a loan due in `RFID_LOAN_DAYS`, sets item status to `borrowed`, OLED shows `Checkout complete`, green LED + short beep, and a `BORROWED` row is sent to Google Sheets.
3. Tapping a borrowed item closes the loan, sets the item to `available` and logs `RETURNED` — this works in either mode, as described in the PDF.
4. If no item is tapped within **10 seconds** of the ID card, the borrower session is cleared and the OLED returns to idle.
5. Unknown tags, missing borrower cards or unavailable items are rejected with red LED + **long 600ms beep** and the reason on the OLED.

## Hardware

See [`docs/WIRING.md`](docs/WIRING.md) for the exact pin map from the PDF: MFRC522 SDA=5, SCK=18, MOSI=23, MISO=19, RST=4; OLED SDA=21, SCL=22; **green LED=GPIO 25**, **red LED=GPIO 26** (each via 220Ω), **buzzer +=GPIO 27 / −=GND**. MFRC522 and OLED use 3V3 only.

Parts used: ESP32 DevKit V1 (30 pin), MFRC522 module, 13.56MHz cards/stickers, 0.96" SSD1306 OLED, active 5V buzzer, green + red LEDs with 2 × 220Ω resistors, breadboard, jumper wires, USB-C data cable.

> Tag registration is done in the dashboard instead of hardcoded arrays in the sketch. Run `php artisan db:seed --class=PdfDemoSeeder` to load the PDF's demo tags (Juan, Maria, Multimeter, Screwdriver).

## Firmware setup

1. Open [`firmware/rfid_kiosk.ino`](firmware/rfid_kiosk.ino) in Arduino IDE.
2. Install libraries: **MFRC522**, **Adafruit SSD1306**, **Adafruit GFX Library**, **ArduinoJson (v7)**.
3. Edit the `USER CONFIGURATION` block:
   - `WIFI_SSID` / `WIFI_PASS`
   - `SCRIPT_URL` → your Google Apps Script web app URL ([setup guide](docs/GOOGLE_SHEETS.md))
   - `SERVER_URL` → `http://<your-pc-LAN-ip>:8000/api`
   - `DEVICE_TOKEN` → must match `RFID_DEVICE_TOKEN` in `.env`
4. Select board **ESP32 Dev Module**, choose the correct COM port, upload.
5. Open the kiosk panel at `/devices` — the device should show **Online** within 15 seconds.

The dashboard's **Connect ESP32 via USB** button gives live serial output and accepts `PING`, `STATE`, `MODE:BORROW`, `MODE:RETURN` and `SCAN:<UID>`.

## API

All endpoints require header `X-Device-Token: <RFID_DEVICE_TOKEN>`.

| Method | Endpoint | Purpose |
| --- | --- | --- |
| `GET` | `/api/ping` | Verify token and connectivity |
| `GET` | `/api/device/state` | Current mode, active borrower, OLED idle text |
| `POST` | `/api/device/mode` | Body `{"mode":"borrow"\|"return"}` — switch kiosk mode from firmware or dashboard |
| `POST` | `/api/device/session/clear` | Clear a borrower session after the 10-second tap timeout |
| `POST` | `/api/device/heartbeat` | Firmware version and RSSI |
| `POST` | `/api/scans` | Body `{"uid":"041A2B3C4D5E02"}` → checkout/checkin result |

Example result payload:

```json
{
  "ok": true,
  "tone": "success",
  "title": "Checkout complete",
  "message": "MacBook Air M2 borrowed by Ben Carter. Due in 7 days.",
  "prompt": "Scan another item",
  "mode": "borrow"
}
```

## Configuration

| `.env` key | Default | Meaning |
| --- | --- | --- |
| `RFID_DEVICE_TOKEN` | `rfid-kiosk-04A1B2C3-9f7e2d18` | Shared secret for kiosk API access |
| `RFID_LOAN_DAYS` | `7` | Default loan duration |

Seed data includes 8 RFID-tagged items, 4 borrowers with card UIDs, one active loan and a registered kiosk `KIOSK-01`.

## Tests

```powershell
php artisan test
```

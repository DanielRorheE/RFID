# RFID Smart Borrowing System

An RFID-driven lending kiosk with a borrowing-focused Laravel dashboard. Borrower cards can check out tagless stock directly, or an item tag can be scanned for tagged inventory. The dashboard records the borrower’s unique ID, card UID, item and a unique borrowing record number. The ESP32 confirms scans with OLED text, LEDs and a buzzer.

## Features

- **Borrower-card checkout** — scan a registered borrower ID to check out one unit from a configured tagless stock item; scan that ID again to return the active unit.
- **Confirmed item-tag return** — tap a borrowed item's tag, then tap it again within the confirmation window to record its return.
- **Simple borrowing dashboard** — scanner on/off control, current borrower ID and live borrowing records.
- **Automatic USB scanning** — reconnects to a previously authorized ESP32 while the dashboard is open; the browser permission is needed once.
- **Unique borrowing records** — each checkout shows a stable record number and the borrower’s unique database ID plus RFID card UID.
- **Spoken speaker announcements** — browser speech prompts guide borrowers through checkout and confirmed returns; authenticated admins can upload private MP3, WAV or OGG clips to override prompts for scan events.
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
| Transport | USB serial from ESP32 to the dashboard browser, then Laravel scan API |
| Remote log | Google Sheets via Apps Script web app (`sendLog`) |

## Quick start

```powershell
# 1. Install dependencies
composer install
npm install
npm run build

# 2. Prepare database (SQLite file is already present)
php artisan migrate --seed --force

# 3. Serve the app for the dashboard browser
php artisan serve --host=0.0.0.0 --port=8000
```

Open <http://localhost:8000> and sign in with:

| Email | Password |
| --- | --- |
| `admin@rfid.local` | `password` |

Change this password before any real deployment.

## RFID flow

1. For ID-only checkout, add exactly one inventory record with its RFID UID blank and set its stock quantity (for example, 10). A borrower taps their ID card to check out one unit; the same borrower ID scan returns that active loan. New cards are registered as guest borrowers.
2. The automatic card-only loan is due in two days by default. It records one unit against the configured stock item with a unique borrowing record number.
3. Tagged inventory can still use the original flow: scan a borrower ID, then an available item's tag. To return a tagged item, tap its tag twice within the confirmation window.
4. Unknown items and invalid transactions are rejected with the reason shown on the OLED. Register item tags before use.

### Browser speaker setup

Pair the Bluetooth speaker with the computer or tablet running the dashboard, open **Borrow & Record**, expand **Optional audio announcements**, and select **Enable audio**. The browser prefers a warm feminine English voice when available, greeting a borrower with “Hello! Please tap an item to borrow,” then saying “Borrow confirmed,” “To return, please tap twice,” and “Return confirmed. Salamat!” Available voices depend on the browser and device. Upload a private MP3, WAV or OGG clip to override any prompt, then use **Test announcement** to check it through the browser's selected output. Uploaded audio files are stored on the server's private local disk and served only to authenticated dashboard users. Browser audio may require a user gesture before playback.

## Hardware

See [`docs/WIRING.md`](docs/WIRING.md) for the pin map: MFRC522 SDA=5, SCK=18, MOSI=23, MISO=19, RST=4; OLED SDA=21, SCL=22; green LED=GPIO 25, red LED=GPIO 26 (each via 220Ω), buzzer +=GPIO 27. MFRC522 and OLED use 3V3 only.

Parts used: ESP32 DevKit V1 (30 pin), MFRC522 module, 13.56MHz cards/stickers, 0.96" SSD1306 OLED, active 5V buzzer, green + red LEDs with 2 × 220Ω resistors, breadboard, jumper wires, USB-C data cable.

> Tag registration is done in the dashboard instead of hardcoded arrays in the sketch. Run `php artisan db:seed --class=PdfDemoSeeder` to load the PDF's demo tags (Juan, Maria, Multimeter, Screwdriver).

## Firmware setup

1. Open [`firmware/rfid_kiosk.ino`](firmware/rfid_kiosk.ino) in Arduino IDE.
2. Install libraries: **MFRC522**, **Adafruit SSD1306**, **Adafruit GFX Library**, **ArduinoJson (v7)**.
3. Keep `USE_SERIAL_BRIDGE` set to `1` for the default USB workflow. Wi-Fi credentials and the device token are not needed in this mode.
4. Select board **ESP32 Dev Module**, choose the correct COM port, and upload.
5. Open **Borrow & Record**, turn on **Automatic scan**, and connect the ESP32 when prompted. Keep this dashboard page open while scanning.

The browser forwards RFID scans to Laravel and sends each result back to the ESP32 for LED/buzzer feedback. Do not run the background USB bridge and browser Web Serial on the same COM port at once. Direct ESP32 Wi-Fi mode is optional; it requires a 2.4 GHz SSID/password, a LAN-reachable `SERVER_URL`, and a locally configured device token.

## QR self-service borrowing

The authenticated dashboard displays a locally generated QR code for `/borrow`. Borrowers can open the public catalog, select up to 20 units of available items, confirm, then scan a registered borrower ID at the connected RFID reader. The ID scan completes all selected loans without scanning item tags; each loan is due in two days. Only one cart can wait at a reader at a time, and an unconfirmed cart expires after five minutes. Stock is checked again at the ID scan, so cart selection does not reserve inventory.

For hosted use, set `APP_URL` to the public HTTPS address before displaying or printing the QR code. The browser-generated QR does not use a third-party QR service. The public page must be reachable by borrowers’ phones, and the kiosk reader must remain connected to the same Laravel application.

## Vercel and Supabase hosting

The app can use Supabase PostgreSQL as its hosted database and Vercel's Container Runtime for the public website. Vercel's Container Runtime is currently in Beta. The repository includes `Dockerfile.vercel`; select the **Container** framework when importing the project in Vercel so it builds that file.

In Vercel's project environment settings, configure:

| Variable | Value |
| --- | --- |
| `APP_KEY` | A new Laravel key generated with `php artisan key:generate --show` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | The deployed Vercel HTTPS URL |
| `DB_CONNECTION` | `pgsql` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Values from the Supabase **Connect** dialog; prefer its shared transaction pooler for Vercel |
| `DB_SSLMODE` | `require` |
| `DB_EMULATE_PREPARES` | `true` when using Supabase's transaction pooler |
| `RFID_DEVICE_TOKEN` | A new long, random secret; configure the same token on the kiosk if it connects over Wi-Fi |
| `SESSION_DRIVER` | `database` |
| `CACHE_STORE` | `database` |
| `LOG_CHANNEL` | `stderr` |

Keep the Supabase database password and `APP_KEY` in Vercel's environment settings; do not commit them or send them in chat. Run `php artisan migrate --force` against the Supabase database before opening the site. Do not run `migrate:fresh` or seed the hosted database. The current local SQLite records are not copied automatically; export/import the existing borrowers, items, loans, bans, and damage history before switching the kiosk to the hosted URL. Keep the local database unchanged until the hosted records have been checked.

To preserve local records, copy `.env.supabase.example` to the ignored `.env.supabase` file and fill in the Supabase **Session pooler** settings from its Connect dialog. Keep the database password only in that local file. On Windows, the PostgreSQL PDO extension can be loaded for these commands without editing `php.ini`:

```powershell
Copy-Item .env.supabase.example .env.supabase
php -d extension=php_pdo_pgsql.dll artisan migrate --env=supabase --force
php -d extension=php_pdo_pgsql.dll artisan app:import-sqlite-data --env=supabase
```

The import command requires empty application tables, checks that source and destination column names match, preserves record IDs and relationships, and prompts before copying. It imports admin users, borrowers, items (including ban and damage fields), loans, devices, scan history, and QR checkout requests. It does not import sessions, queued jobs, cached data, or uploaded announcement files. Keep the SQLite database as your backup until you have verified the hosted records.

Vercel containers have ephemeral local storage. The container stores temporary Laravel files under `/tmp`; uploaded announcement audio clips are currently stored on the local disk and therefore will not persist across container restarts. The browser-generated speech announcements do not need those uploaded files. If uploaded clips must be retained, migrate them to persistent object storage before relying on them in production.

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
  "mode": "borrow",
  "state": "IDLE",
  "audio_event": "ON_BORROW_SUCCESS"
}
```

## Configuration

| `.env` key | Default | Meaning |
| --- | --- | --- |
| `RFID_DEVICE_TOKEN` | `rfid-kiosk-04A1B2C3-9f7e2d18` | Shared secret for kiosk API access |
| `RFID_LOAN_DAYS` | `7` | Default duration for standard and tagged-item loans |
| `RFID_AUTO_BORROW_LOAN_DAYS` | `2` | Due period for borrower-card-only stock loans |
| `RFID_RETURN_CONFIRM_SECONDS` | `12` | Seconds allowed to confirm a return with the same item tag |
| `RFID_SCAN_DEBOUNCE_MILLISECONDS` | `1800` | Minimum time before the same tag can be processed again |

Seed data includes 8 RFID-tagged items, 4 borrowers with card UIDs, one active loan and a registered kiosk `KIOSK-01`.

## Tests

```powershell
php artisan test
```

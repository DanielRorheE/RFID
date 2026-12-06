# ESP32 RFID Kiosk — Physical Setup Guide

This pin map follows the project documentation exactly. The firmware pin numbers are fixed in `firmware/rfid_kiosk.ino`; if your board's GPIO labels differ, follow the **GPIO labels**, not the physical position.

## Parts on the bench

| Part | Qty | Notes |
| --- | --- | --- |
| ESP32 Development Board (USB-C) | 1 | USB-C data cable required for flashing |
| MFRC522 RFID Module | 1 | 13.56MHz reader |
| 13.56MHz RFID cards / stickers | 1 set | Cards for borrowers, stickers on items |
| 0.96" I2C OLED (SSD1306) | 1 | Usually address `0x3C` |
| Active 5V buzzer | 1 | + marked / longer pin |
| Green LED + 220Ω resistor | 1 | Long leg = + |
| Red LED + 220Ω resistor | 1 | Long leg = + |
| Breadboard | 1 | 2.54mm pitch |
| Jumper wires | ~20 | Male-to-male |
| USB-C data cable | 1 | Power and code uploading |

## Safety first — read before powering on

Nothing here runs on dangerous voltage. The ESP32 is powered by 5V from USB and its GPIO pins output only 3.3V with a few milliamps available. **Components do not explode at these levels.** The realistic risks are:

| Risk | What actually happens | How to avoid it |
| --- | --- | --- |
| 5V connected to MFRC522 / OLED VCC | Those chips can be permanently damaged (they may get warm, then stop working) | Use **3V3 only** for both modules |
| LED connected without its 220Ω resistor | LED burns out instantly and may pop | Always put one 220Ω resistor in series with each LED |
| Buzzer drawing more than ~20mA from GPIO 27 | The ESP32 pin can overheat over time and may fail; nothing explodes | Keep the beeps short (200ms success / 600ms error, as in the PDF), or use a transistor |
| 5V rail shorted to GND | USB port may shut down, wire or board gets warm | Unplug USB while wiring; inspect before plugging in |
| Reverse polarity on buzzer or LEDs | They simply won't work (they don't explode) | Match + / − as shown |

**Golden rules:** build with the USB cable unplugged, double-check 3V3 vs 5V, keep the two power rails from touching, and touch the chips once after first power-on — if anything feels hot, unplug immediately.

## Step-by-step assembly

### 1. Power the breadboard rails
- Put the ESP32 across the centre trench.
- Connect ESP32 **3V3 → + rail** and **GND → − rail**.
- On full-size breadboards the rails are split in the middle; bridge both halves with jumpers.
- **Never connect the MFRC522 or OLED to 5V.**

### 2. MFRC522 RFID reader (SPI)

| MFRC522 pin | ESP32 pin |
| --- | --- |
| SDA (SS) | GPIO 5 |
| SCK | GPIO 18 |
| MOSI | GPIO 23 |
| MISO | GPIO 19 |
| RST | GPIO 4 |
| 3.3V / GND | 3V3 / GND |

Keep these wires short — long SPI jumpers cause unreliable reads.

### 3. 0.96" I2C OLED (SSD1306)

| OLED pin | ESP32 pin |
| --- | --- |
| SDA | GPIO 21 |
| SCL | GPIO 22 |
| VCC / GND | 3V3 / GND |

If the display stays dark, its address may be `0x3D`; change `0x3C` in `display.begin(...)`.

### 4. LEDs (one 220Ω resistor each)

| LED | ESP32 pin | Wiring |
| --- | --- | --- |
| Green | GPIO 25 | GPIO 25 → 220Ω → anode (long leg); cathode → GND |
| Red | GPIO 26 | GPIO 26 → 220Ω → anode; cathode → GND |

Polarity matters — if an LED never lights, swap its legs.

### 5. Active buzzer

| Buzzer pin | ESP32 pin |
| --- | --- |
| + | GPIO 27 |
| − | GND |

The firmware drives GPIO 27 **HIGH to sound** and LOW to stay silent. Note the pin supplies only 3.3V; if your 5V buzzer is too quiet or silent, use an NPN transistor (2N2222 + 1kΩ base resistor) with the buzzer between 5V and the transistor collector, and tie grounds together.

### 6. USB-C data cable
Powers the board and uploads the sketch. Install the CP2102/CH340 driver if no COM port appears.

## ESP32 DevKit V1 (30-pin) physical reference

With the USB port at the top, pin 1 is nearest the USB connector on each side.

| Side / pin | Label | Connect to |
| --- | --- | --- |
| Left 1 | 3V3 | + rail (MFRC522 VCC, OLED VCC) |
| Left 9 | IO25 | Green LED (via 220Ω) |
| Left 10 | IO26 | Red LED (via 220Ω) |
| Left 11 | IO27 | Buzzer + |
| Left 14 | GND | − rail |
| Right 1 | GND | − rail |
| Right 2 | IO23 | MFRC522 MOSI |
| Right 3 | IO22 | OLED SCL |
| Right 4 | IO21 | OLED SDA |
| Right 5 | GND | − rail |
| Right 6 | IO19 | MFRC522 MISO |
| Right 7 | IO18 | MFRC522 SCK |
| Right 8 | IO5 | MFRC522 SDA |
| Right 11 | IO4 | MFRC522 RST |

Unused pins can be left unconnected.

## Quick visual map

```
            ESP32 DevKit V1 (USB at top)
   LEFT                                 RIGHT
   3V3  ── + rail                  GND ── - rail
   IO25 ── 220R ── green LED       IO23 ── MFRC522 MOSI
   IO26 ── 220R ── red LED         IO22 ── OLED SCL
   IO27 ── buzzer +                IO21 ── OLED SDA
   GND  ── - rail                  GND ── - rail
                                   IO19 ── MFRC522 MISO
                                   IO18 ── MFRC522 SCK
                                   IO5  ── MFRC522 SDA
                                   IO4  ── MFRC522 RST

   MFRC522 VCC -> 3V3 | MFRC522 GND -> GND
   OLED VCC    -> 3V3 | OLED GND    -> GND
   Buzzer -    -> GND
   LED cathodes -> GND
```

## Firmware configuration

Open `firmware/rfid_kiosk.ino` and edit the `USER CONFIGURATION` block:

```cpp
const char *WIFI_SSID = "YOUR_WIFI_NAME";
const char *WIFI_PASS = "YOUR_WIFI_PASSWORD";
const String SCRIPT_URL = "https://script.google.com/macros/s/YOUR_SCRIPT_ID/exec";
const char *SERVER_URL = "http://YOUR_SERVER_IP:8000/api";
const char *DEVICE_TOKEN = "YOUR_DEVICE_TOKEN";
```

See [`GOOGLE_SHEETS.md`](GOOGLE_SHEETS.md) for the Apps Script setup. The `DEVICE_TOKEN` must match `RFID_DEVICE_TOKEN` in `.env`.

Install libraries: **MFRC522**, **Adafruit SSD1306**, **Adafruit GFX Library**, **ArduinoJson v7**. Select board **ESP32 Dev Module**, upload, and open Serial Monitor at **115200**.

## Behaviour from the documentation

- Borrower card tap → green LED + **200ms** beep; OLED shows `Hi <name>` / `Tap the item now`.
- Item tag tap → loan recorded; green LED + **200ms** beep; transaction sent to Google Sheets and the dashboard.
- Borrowed item tap → returned; same success feedback and a `RETURNED` log.
- Unregistered tag or missing ID tap → red LED + **600ms** beep with the reason on the OLED.
- If no item is tapped within **10 seconds** of the ID card, the borrower session is cleared and the OLED returns to idle.
- Every transaction is also stored in the Laravel dashboard (`/api/scans`) for live monitoring.

## Test with the seeded tags

| Tag UID | What it is |
| --- | --- |
| `B1000000000002` | Ben Carter's borrower card |
| `041A2B3C4D5E02` | MacBook Air M2 item tag |

1. Tap the card → OLED *Hi Ben* / *Tap the item now*, one short beep.
2. Tap the item → *Checkout complete*, green LED + short beep.
3. Tap the item again → *Item returned*, green LED + short beep.
4. Tap an unregistered tag → *Unknown tag*, red LED + long beep.

For new tags, tap them once and copy the UID from **RFID Activity** into the item or borrower record in the dashboard. You can also run `php artisan db:seed --class=PdfDemoSeeder` to register the demo tags from the documentation (Juan, Maria, Multimeter, Screwdriver).

## Troubleshooting

| Symptom | Check |
| --- | --- |
| OLED dark | I2C address (`0x3C` vs `0x3D`), SDA/SCL swap, 3V3 not 5V |
| MFRC522 version `0x00` or `0xFF` | SPI wiring, 3V3 power, common ground |
| No sound | Buzzer + on GPIO 27, − on GND; try a 3.3V-compatible buzzer or transistor |
| WiFi fails | SSID/password, 2.4GHz network (ESP32 doesn't use 5GHz) |
| Kiosk stays Offline | Wrong `SERVER_URL` IP or wrong device token |
| "Net error" on tap | Server not running or kiosk disabled in `/devices` |
| Google Sheet empty | Script URL not deployed for "Anyone", or `YOUR_SCRIPT_ID` still in the sketch |
| "Unknown tag" on every tap | UID not registered in items/borrowers; copy it from RFID Activity |

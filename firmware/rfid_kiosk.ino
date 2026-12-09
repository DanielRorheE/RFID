/*
 * RFID Smart Borrowing Item System - ESP32 DevKit V1 (30 pin)
 * -----------------------------------------------------------
 * Follows the project documentation (pin map, feedback, 10s tap timeout and
 * Google Sheets logging) while syncing every transaction to the Laravel
 * dashboard through its HTTP API.
 *
 * Hardware: MFRC522 13.56MHz reader, 0.96" I2C SSD1306 OLED,
 *           green + red LEDs (220R each), active 5V buzzer.
 *
 * Flow: tap borrower ID -> tap item tag to borrow; tap a borrowed item to
 *       return it. OLED / LED / buzzer confirm every scan.
 *
 * Libraries (Arduino Library Manager):
 *   - MFRC522 (miguelbalboa)
 *   - Adafruit SSD1306
 *   - Adafruit GFX Library
 *   - ArduinoJson (v7)
 */

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <SPI.h>
#include <Wire.h>
#include <MFRC522.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>

// ================= USER CONFIGURATION =================
const char *WIFI_SSID = "YOUR_WIFI_NAME";
const char *WIFI_PASS = "YOUR_WIFI_PASSWORD";

// Google Apps Script web app URL (deployed with "Anyone" access).
const String SCRIPT_URL = "https://script.google.com/macros/s/YOUR_SCRIPT_ID/exec";

// Laravel dashboard API (php artisan serve --host=0.0.0.0 --port=8000).
const char *SERVER_URL = "http://YOUR_SERVER_IP:8000/api";
const char *DEVICE_TOKEN = "YOUR_DEVICE_TOKEN"; // matches RFID_DEVICE_TOKEN in .env
const char *FIRMWARE_VERSION = "2.0.0";
// ======================================================

// Pin map from the documentation (docs/WIRING.md).
#define SS_PIN     5    // MFRC522 SDA / SS
#define RST_PIN    4    // MFRC522 RST
#define GREEN_LED  25   // green LED anode via 220 ohm
#define RED_LED    26   // red LED anode via 220 ohm
#define BUZZER     27   // buzzer + to GPIO 27, - to GND
// MFRC522 SCK=18, MISO=19, MOSI=23 | OLED SDA=21, SCL=22

#define SCREEN_WIDTH 128
#define SCREEN_HEIGHT 64

MFRC522 rfid(SS_PIN, RST_PIN);
MFRC522 rfidSwap(RST_PIN, SS_PIN); // in case SDA/RST are reversed on the desk
MFRC522 *reader = &rfid;
Adafruit_SSD1306 display(SCREEN_WIDTH, SCREEN_HEIGHT, &Wire, -1);

int currentBorrower = -1;                 // borrower waiting to tap an item
String activeBorrower = "";
unsigned long borrowerTime = 0;
unsigned long resultDisplayUntil = 0;
const unsigned long TAP_TIMEOUT = 10000;  // ms - from the documentation

String currentMode = "borrow";
bool serverOnline = false;
unsigned long lastStatePoll = 0;
unsigned long lastHeartbeat = 0;
unsigned long lastUidAt = 0;
String lastUid = "";
const unsigned long WIFI_RETRY_INTERVAL = 20000;
unsigned long lastWiFiAttempt = 0;
bool wifiAttemptStarted = false;

// The dashboard browser forwards scans and feedback over USB serial, avoiding
// WiFi credentials and network reachability requirements on the ESP32.
#define USE_SERIAL_BRIDGE 1
bool bridgePending = false;
unsigned long bridgeAt = 0;

// The MFRC522 is detected at boot; if it is missing (loose wire, no 3.3V) the
// kiosk keeps showing the error and retries, so reseating the cable recovers
// without a power cycle.
bool readerReady = false;
byte readerVersion = 0;
unsigned long lastReaderRetry = 0;

// -------------------- Display --------------------
// line1 is drawn large (max 10 characters), line2 small (max 21 characters).
void showMsg(String line1, String line2)
{
  display.clearDisplay();
  display.setTextColor(SSD1306_WHITE);
  display.setTextSize(2);
  display.setCursor(0, 8);
  display.print(line1.substring(0, 10));
  display.setTextSize(1);
  display.setCursor(0, 40);
  display.print(line2.substring(0, 21));
  display.display();
}

void showIdle()
{
  if (currentBorrower >= 0)
  {
    showMsg("Hi " + activeBorrower.substring(0, 7), "Tap the item now");
  }
  else
  {
    String prompt = currentMode == "borrow" ? "Tap your ID..." : "Tap item to return";
    showMsg(currentMode == "borrow" ? "RFID" : "RETURN", prompt);
  }
}

// -------------------- Feedback --------------------
void beep(int ms)
{
  digitalWrite(BUZZER, HIGH);
  delay(ms);
  digitalWrite(BUZZER, LOW);
}

// Success = green LED + short beep (200ms). Error = red LED + long beep (600ms).
void signalResult(bool ok)
{
  if (ok)
  {
    digitalWrite(GREEN_LED, HIGH);
    beep(200);
  }
  else
  {
    digitalWrite(RED_LED, HIGH);
    beep(600);
  }
  delay(800);
  digitalWrite(GREEN_LED, LOW);
  digitalWrite(RED_LED, LOW);
}

// -------------------- RFID --------------------
String readUID()
{
  const char *hex = "0123456789ABCDEF";
  String uid = "";
  for (byte i = 0; i < reader->uid.size; i++)
  {
    uid += hex[reader->uid.uidByte[i] >> 4];
    uid += hex[reader->uid.uidByte[i] & 0x0F];
  }
  return uid;
}

// -------------------- WiFi --------------------
void connectWiFi()
{
  if (WiFi.status() == WL_CONNECTED)
  {
    wifiAttemptStarted = false;
    return;
  }

  if (wifiAttemptStarted && millis() - lastWiFiAttempt < WIFI_RETRY_INTERVAL)
    return;

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  lastWiFiAttempt = millis();
  wifiAttemptStarted = true;
  Serial.println(F("WiFi connection started; RFID scanning remains active"));
}

// -------------------- Google Sheets logging --------------------
String urlEncode(const String &s)
{
  const char *hex = "0123456789ABCDEF";
  String out = "";
  for (unsigned int i = 0; i < s.length(); i++)
  {
    char c = s[i];
    if (isalnum(c) || c == '-' || c == '_' || c == '.')
      out += c;
    else
    {
      out += '%';
      out += hex[(c >> 4) & 0x0F];
      out += hex[c & 0x0F];
    }
  }
  return out;
}

// Sends one transaction to Google Sheets. Returns true if it was saved.
bool sendLog(const String &borrower, const String &item, const String &action)
{
#if USE_SERIAL_BRIDGE
  // In USB bridge mode the PC owns the network path (Laravel + optional sheet
  // logging), so never block the kiosk trying to join WiFi here.
  (void)borrower;
  (void)item;
  (void)action;
  return false;
#else
  if (WiFi.status() != WL_CONNECTED)
  {
    connectWiFi();
    if (WiFi.status() != WL_CONNECTED)
      return false;
  }

  if (SCRIPT_URL.indexOf("YOUR_SCRIPT_ID") >= 0)
  {
    Serial.println(F("Google Script URL not configured - skipping sheet log"));
    return false;
  }

  WiFiClientSecure client;
  client.setInsecure(); // skips certificate check (fine for a school project)
  HTTPClient http;
  String url = SCRIPT_URL + "?borrower=" + urlEncode(borrower) +
               "&item=" + urlEncode(item) + "&action=" + urlEncode(action);
  if (!http.begin(client, url))
    return false;

  http.setFollowRedirects(HTTPC_STRICT_FOLLOW_REDIRECTS);
  int code = http.GET();
  http.end();

  Serial.printf("Log %s -> HTTP %d\n", action.c_str(), code);
  return code == 200;
#endif
}

// -------------------- Dashboard API --------------------
bool httpRequest(const String &path, bool isPost, const String &payload, String &response, int &statusCode)
{
  if (WiFi.status() != WL_CONNECTED)
    return false;

  HTTPClient http;
  http.begin(String(SERVER_URL) + path);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("X-Device-Token", DEVICE_TOKEN);
  http.setTimeout(6000);

  statusCode = isPost ? http.POST(payload) : http.GET();
  if (statusCode > 0)
    response = http.getString();

  http.end();
  return statusCode == 200;
}

void fetchState()
{
  String response;
  int status = 0;
  if (!httpRequest("/device/state", false, "", response, status))
  {
    serverOnline = false;
    Serial.printf("STATE failed: HTTP %d | IP %s\n", status, WiFi.localIP().toString().c_str());
    return;
  }

  JsonDocument doc;
  if (deserializeJson(doc, response))
  {
    serverOnline = false;
    return;
  }

  serverOnline = true;
  currentMode = doc["mode"] | "borrow";

  JsonObject borrower = doc["borrower"];
  if (borrower.isNull())
  {
    currentBorrower = -1;
    activeBorrower = "";
  }
  else
  {
    currentBorrower = 0;
    activeBorrower = borrower["name"] | "";
    borrowerTime = millis();
  }
}

void clearServerBorrower()
{
  String response;
  int status = 0;
  httpRequest("/device/session/clear", true, "{}", response, status);
}

void sendHeartbeat()
{
  JsonDocument doc;
  doc["firmware"] = FIRMWARE_VERSION;
  doc["rssi"] = WiFi.RSSI();
  String payload;
  serializeJson(doc, payload);

  String response;
  int status = 0;
  httpRequest("/device/heartbeat", true, payload, response, status);
}

void setServerMode(const String &mode)
{
  JsonDocument doc;
  doc["mode"] = mode;
  String payload;
  serializeJson(doc, payload);

  String response;
  int status = 0;
  if (httpRequest("/device/mode", true, payload, response, status))
  {
    Serial.println("OK:MODE:" + mode);
    fetchState();
  }
  else
  {
    Serial.println("ERR:MODE_FAILED");
  }
}

// -------------------- Transaction --------------------
void applyScanResult(String tone, String title, String message, String borrower, String item)
{
  showMsg(title, message);
  Serial.println("SCAN_RESULT:" + title + " | " + message);

#if USE_SERIAL_BRIDGE
  // The PC bridge owns the transaction; mirror its borrower state for the
  // local timeout and idle display.
  (void)item;
  if (tone == "error")
    signalResult(false);
  else
  {
    if (title == "Borrower identified" || title == "Borrower registered" || title == "Checkout complete")
    {
      currentBorrower = 0;
      activeBorrower = borrower;
      borrowerTime = millis();
    }
    else if (title == "Confirm return" || title == "Item returned")
    {
      currentBorrower = -1;
      activeBorrower = "";
      borrowerTime = 0;
    }

    if (tone == "info")
    {
      signalResult(true);
      signalResult(true);
    }
    else
      signalResult(true);
  }
  resultDisplayUntil = millis() + 3000;
#else
  if (tone == "error")
  {
    signalResult(false);
    return;
  }

  if (tone == "info") // borrower ID tapped
  {
    currentBorrower = 0;
    activeBorrower = borrower;
    borrowerTime = millis();
    showMsg("Hi " + activeBorrower.substring(0, 7), "Tap the item now");
    signalResult(true);
    return;
  }

  if (tone == "success" && title == "Checkout complete")
  {
    sendLog(borrower, item, "BORROWED");
    borrowerTime = millis();
  }
  else if (tone == "success" && title == "Item returned")
  {
    sendLog(borrower, item, "RETURNED");
    currentBorrower = -1;
    activeBorrower = "";
    borrowerTime = 0;
  }

  signalResult(tone == "success");
#endif
}

// Borrower ID tapped, item tapped, or an unregistered tag.
void handleTag(const String &uid)
{
  showMsg("Reading", "Tag: " + uid);
  Serial.println("Tag read: " + uid);

#if USE_SERIAL_BRIDGE
  // The PC service posts this UID to Laravel and replies over USB with the
  // exact dashboard result, so the kiosk shows the correct beep/OLED output.
  Serial.println("SCAN_REQUEST:" + uid);
  bridgePending = true;
  bridgeAt = millis();
  return;
#else
  JsonDocument request;
  request["uid"] = uid;
  String payload;
  serializeJson(request, payload);

  String response;
  int status = 0;
  bool ok = httpRequest("/scans", true, payload, response, status);

  String tone = "error";
  String title = "Net error";
  String message = "Try again";
  String borrower = "";
  String item = "";

  if (ok)
  {
    JsonDocument doc;
    if (!deserializeJson(doc, response))
    {
      tone = doc["tone"] | "info";
      title = doc["title"] | "Result";
      message = doc["message"] | "";
      borrower = doc["borrower"] | "";
      item = doc["item"] | "";
      currentMode = doc["mode"] | currentMode;
      serverOnline = true;
    }
    else
    {
      title = "Bad response";
      message = "Check server JSON";
    }
  }
  else
  {
    serverOnline = false;
    JsonDocument err;
    if (!deserializeJson(err, response) && !err["message"].isNull())
    {
      title = err["title"] | "Net error";
      message = err["message"] | "Try again";
    }
    else if (status == 0)
      message = "No server response";
    else
      message = "HTTP error " + String(status);
  }

  applyScanResult(tone, title, message, borrower, item);
#endif
}

// -------------------- Hardware pin scanner --------------------
void pulsePins(const int *pins, int count, int ms)
{
  for (int i = 0; i < count; i++)
    pinMode(pins[i], OUTPUT);

  unsigned long start = millis();
  while (millis() - start < ms)
  {
    for (int i = 0; i < count; i++)
      digitalWrite(pins[i], HIGH);
    delayMicroseconds(250);
    for (int i = 0; i < count; i++)
      digitalWrite(pins[i], LOW);
    delayMicroseconds(250);
  }
  for (int i = 0; i < count; i++)
    digitalWrite(pins[i], LOW);
}

void testPin(int pin)
{
  pinMode(pin, OUTPUT);
  unsigned long start = millis();
  while (millis() - start < 2000)
  {
    digitalWrite(pin, HIGH);
    delayMicroseconds(250);
    digitalWrite(pin, LOW);
    delayMicroseconds(250);
  }
  digitalWrite(pin, LOW);
  Serial.printf("OK:PIN:%d\n", pin);
}

void testGroup(int group)
{
  const int g1[] = {16, 17, 2};
  const int g2[] = {25, 26, 27};
  const int g3[] = {4, 5, 18, 23};
  const int g4[] = {19, 21, 22};
  const int g5[] = {12, 13, 14};
  const int g6[] = {15, 0, 32, 33};

  switch (group)
  {
    case 1: pulsePins(g1, 3, 2000); break;
    case 2: pulsePins(g2, 3, 2000); break;
    case 3: pulsePins(g3, 4, 2000); break;
    case 4: pulsePins(g4, 3, 2000); break;
    case 5: pulsePins(g5, 3, 2000); break;
    case 6: pulsePins(g6, 4, 2000); break;
    default: Serial.println("ERR:NO_GROUP"); return;
  }
  Serial.printf("OK:GROUP:%d\n", group);
}

// -------------------- Serial commands (USB button) --------------------
void handleSerialCommands()
{
  while (Serial.available() > 0)
  {
    String line = Serial.readStringUntil('\n');
    line.trim();
    if (line.length() == 0)
      continue;

    Serial.println("CMD:" + line);

    if (line == "PING")
      Serial.println("OK:PING");
    else if (line == "INFO")
      Serial.printf("INFO:version=0x%X;reader=%s;ss=%d;rst=%d;sck=18;miso=19;mosi=23\n",
                    readerVersion, readerReady ? "ok" : "error", SS_PIN, RST_PIN);
    else if (line == "PROBE")
    {
      Serial.println(F("PROBE:begin"));
      if (probeReaderPins())
      {
        showMsg("RFID", "Reader found");
        Serial.println(F("PROBE:found"));
      }
      else
      {
        Serial.println(F("PROBE:none"));
        showMsg("RFID ERROR", "Check MFRC522 wiring");
      }
    }
    else if (line == "STATE")
      Serial.println("STATE:mode=" + currentMode +
                     ";borrower=" + (activeBorrower.length() ? activeBorrower : "none") +
                     ";wifi=" + String(WiFi.status() == WL_CONNECTED ? "connected" : "offline") +
                     ";server=" + String(serverOnline ? "online" : "offline"));
    else if (line.startsWith("FEEDBACK:"))
    {
      // FEEDBACK:<ok|fail>|<tone>|<title>|<message>|<borrower>|<item>|<mode>
      String data = line.substring(9);
      int p[6];
      for (int i = 0; i < 6; i++)
        p[i] = data.indexOf('|', i == 0 ? 0 : p[i - 1] + 1);

      if (p[5] < 0)
      {
        Serial.println("ERR:BAD_FEEDBACK");
      }
      else
      {
        String okStr = data.substring(0, p[0]);
        String fbTone = data.substring(p[0] + 1, p[1]);
        String fbTitle = data.substring(p[1] + 1, p[2]);
        String fbMessage = data.substring(p[2] + 1, p[3]);
        String fbBorrower = data.substring(p[3] + 1, p[4]);
        String fbItem = data.substring(p[4] + 1, p[5]);
        String fbMode = data.substring(p[5] + 1);

        bridgePending = false;
        if (fbMode.length())
          currentMode = fbMode;
        if (okStr != "ok")
          fbTone = "error";

        applyScanResult(fbTone, fbTitle, fbMessage, fbBorrower, fbItem);
      }
    }
    else if (line == "TEST:BEEP")
    {
      Serial.println("OK:TEST_BEEP");
      signalResult(true);
    }
    else if (line == "TEST:BEEPD")
    {
      Serial.println("OK:TEST_BEEPD");
      digitalWrite(BUZZER, HIGH);
      delay(500);
      digitalWrite(BUZZER, LOW);
    }
    else if (line.startsWith("TEST:GROUP:"))
    {
      testGroup(line.substring(11).toInt());
    }
    else if (line.startsWith("TEST:PIN:"))
    {
      testPin(line.substring(9).toInt());
    }
    else if (line == "MODE:BORROW" || line == "MODE:RETURN")
      setServerMode(line == "MODE:BORROW" ? "borrow" : "return");
    else if (line.startsWith("SCAN:"))
    {
      String uid = line.substring(5);
      uid.trim();
      if (uid.length())
        handleTag(uid);
      else
        Serial.println("ERR:NO_UID");
    }
    else
      Serial.println("ERR:UNKNOWN_COMMAND");
  }
}

// -------------------- Reader init --------------------
bool isRecognizedReaderVersion(byte version)
{
  // 0x82 is the stable clone ID observed on this kiosk's reader.
  return version == 0x82 || version == 0x88 || version == 0x90 ||
         version == 0x91 || version == 0x92 || version == 0x12;
}

bool readStableReaderVersion(MFRC522 *candidate, byte &version)
{
  byte previous = 0;
  byte consecutiveMatches = 0;

  for (int attempt = 0; attempt < 6; attempt++)
  {
    version = candidate->PCD_ReadRegister(candidate->VersionReg);
    if (!isRecognizedReaderVersion(version))
    {
      previous = 0;
      consecutiveMatches = 0;
    }
    else if (version == previous)
    {
      consecutiveMatches++;
      if (consecutiveMatches >= 3)
        return true;
    }
    else
    {
      previous = version;
      consecutiveMatches = 1;
    }

    delay(50);
  }

  return false;
}

// Try both SS/RST orientations; require a stable version-register response.
bool initReader()
{
  MFRC522 *candidates[2] = { &rfid, &rfidSwap };

  for (int c = 0; c < 2; c++)
  {
    int rstPin = (c == 0) ? RST_PIN : SS_PIN;
    pinMode(rstPin, OUTPUT);
    digitalWrite(rstPin, LOW);
    delay(50);
    digitalWrite(rstPin, HIGH);
    delay(50);

    candidates[c]->PCD_Init();
    const bool versionStable = readStableReaderVersion(candidates[c], readerVersion);

    Serial.printf("MFRC522 candidate %d (SS %d/RST %d) version 0x%X%s\n",
                  c, (c == 0) ? SS_PIN : RST_PIN, rstPin, readerVersion,
                  versionStable ? "" : " (unstable)");

    if (versionStable)
    {
      reader = candidates[c];
      readerReady = true;
      return true;
    }
  }

  readerReady = false;
  return false;
}

// Try an arbitrary SPI pin combination. Used by the PROBE diagnostic to find
// the reader when the jumper wires do not match the documented pin map.
bool initReaderAtPins(int sck, int miso, int mosi, int ss, int rst, const char *tag)
{
  SPI.end();
  pinMode(rst, OUTPUT);
  digitalWrite(rst, LOW);
  delay(30);
  digitalWrite(rst, HIGH);
  delay(50);
  pinMode(ss, OUTPUT);
  digitalWrite(ss, HIGH);

  SPI.begin(sck, miso, mosi, ss);
  SPI.setFrequency(1000000);

  MFRC522 *candidate = new MFRC522(ss, rst);
  candidate->PCD_Init();

  byte version = 0;
  const bool versionStable = readStableReaderVersion(candidate, version);

  Serial.printf("PROBE %s ss=%d rst=%d mosi=%d miso=%d sck=%d ver=0x%X%s\n",
                tag, ss, rst, mosi, miso, sck, version,
                versionStable ? "" : " (unstable)");

  if (versionStable)
  {
    reader = candidate;
    readerVersion = version;
    readerReady = true;
    Serial.println(F("READER_OK"));
    return true;
  }

  delete candidate;
  return false;
}

// Brute-force the likely wiring mistakes: SS/RST on other pins and MOSI/MISO
// swapped. Only runs on demand (PROBE command) because it takes ~30 seconds.
bool probeReaderPins()
{
  // GPIO 21/22 are the OLED's I2C pins, so never probe them; the rest are the
  // pins the reader could plausibly be plugged into.
  // Avoid the onboard LED, status LEDs, and buzzer during pin probing.
  const int ssPins[] = {5, 4, 15, 13, 14, 32, 33};
  const int rstPins[] = {4, 5, 15};
  const int ssCount = sizeof(ssPins) / sizeof(ssPins[0]);
  const int rstCount = sizeof(rstPins) / sizeof(rstPins[0]);

  // Common SPI buses: the documented VSPI mapping (and its MOSI/MISO swap)
  // plus the HSPI mapping some tutorials use.
  const int buses[][3] = {
      {18, 19, 23}, // VSPI: sck, miso, mosi
      {18, 23, 19}, // VSPI with MOSI/MISO swapped
      {14, 12, 13}, // HSPI
      {14, 13, 12}, // HSPI with MOSI/MISO swapped
  };
  const char *tags[] = {"vspi", "vspi-swap", "hspi", "hspi-swap"};
  const int busCount = 4;

  for (int b = 0; b < busCount; b++)
    for (int r = 0; r < rstCount; r++)
      for (int s = 0; s < ssCount; s++)
        if (ssPins[s] != rstPins[r] &&
            initReaderAtPins(buses[b][0], buses[b][1], buses[b][2], ssPins[s], rstPins[r], tags[b]))
          return true;

  return false;
}

// -------------------- Setup --------------------
void setup()
{
  Serial.begin(115200);
  Serial.setTimeout(20); // don't let a half-typed command block the kiosk loop
  delay(100);

  Serial.println();
#if USE_SERIAL_BRIDGE
  Serial.println(F("RFID kiosk booting in serial bridge mode"));
#else
  Serial.println(F("RFID kiosk booting"));
#endif

  pinMode(GREEN_LED, OUTPUT);
  pinMode(RED_LED, OUTPUT);
  pinMode(BUZZER, OUTPUT);
  digitalWrite(GREEN_LED, LOW);
  digitalWrite(RED_LED, LOW);
  digitalWrite(BUZZER, LOW);

  Wire.begin(21, 22);
  if (!display.begin(SSD1306_SWITCHCAPVCC, 0x3C))
    Serial.println(F("OLED not found - check wiring"));
  else
    Serial.println(F("OLED ready"));

  showMsg("RFID", "Booting...");

  SPI.begin(18, 19, 23, 5); // SCK, MISO, MOSI, SS
  SPI.setFrequency(1000000); // slower bus is more tolerant of long jumper wires

  if (!initReader())
  {
    // Keep this message on screen instead of hiding it behind the idle screen.
    showMsg("RFID ERROR", "Check MFRC522 wiring");
    Serial.println(F("READER_ERROR: version register did not respond"));
  }

#if !USE_SERIAL_BRIDGE
  connectWiFi();
#endif
  if (readerReady)
    showIdle();
  Serial.println(F("RFID kiosk ready"));
}

// -------------------- Main loop --------------------
void loop()
{
  handleSerialCommands();

  if (resultDisplayUntil && (long)(millis() - resultDisplayUntil) >= 0)
  {
    resultDisplayUntil = 0;
    showIdle();
  }

#if USE_SERIAL_BRIDGE
  if (bridgePending && millis() - bridgeAt > 5000)
  {
    bridgePending = false;
    applyScanResult("error", "Bridge timeout", "PC service not running", "", "");
  }
#endif

  // Borrower timed out before tapping an item.
  if (currentBorrower >= 0 && millis() - borrowerTime > TAP_TIMEOUT)
  {
    currentBorrower = -1;
    activeBorrower = "";
    clearServerBorrower();
    showIdle();
    Serial.println(F("BORROWER_TIMEOUT"));
  }

#if !USE_SERIAL_BRIDGE
  if (WiFi.status() != WL_CONNECTED)
  {
    connectWiFi();
  }
  else
  {
    wifiAttemptStarted = false;

    if (millis() - lastStatePoll > 15000)
    {
      fetchState();
      lastStatePoll = millis();
    }

    if (millis() - lastHeartbeat > 60000)
    {
      sendHeartbeat();
      lastHeartbeat = millis();
    }
  }
#endif

  // Reader missing: keep retrying so reseating the SPI cable recovers live.
  if (!readerReady)
  {
    if (millis() - lastReaderRetry > 3000)
    {
      lastReaderRetry = millis();
      if (initReader())
      {
        Serial.println(F("READER_OK"));
        showMsg("RFID", "Reader ready");
        delay(700);
        showIdle();
      }
    }
    delay(60);
    return;
  }

  if (!reader->PICC_IsNewCardPresent() || !reader->PICC_ReadCardSerial())
  {
    delay(60);
    return;
  }

  String uid = readUID();
  reader->PICC_HaltA();
  reader->PCD_StopCrypto1();

  // Debounce: ignore the same card held on the reader repeatedly.
  if (uid == lastUid && millis() - lastUidAt < 1800)
  {
    delay(1000);
    return;
  }

  lastUid = uid;
  lastUidAt = millis();

  handleTag(uid);
  delay(1000);
  if (currentBorrower < 0)
    showIdle();
}

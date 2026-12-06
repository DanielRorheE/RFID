# Google Sheets remote log (project documentation requirement)

The ESP32 sends one row per transaction to a Google Apps Script web app, which appends it to a Sheet. The Laravel dashboard remains the source of truth for item status; the Sheet is the remote monitoring log described in the PDF.

## 1. Create the Sheet

1. Create a Google Sheet named **RFID Smart Borrowing Log**.
2. Put these headers in row 1:

   | A | B | C | D |
   | --- | --- | --- | --- |
   | Timestamp | Borrower | Item | Action |

## 2. Add the Apps Script

1. In the Sheet, open **Extensions → Apps Script**.
2. Replace the contents of `Code.gs` with:

```javascript
const SHEET_NAME = 'Sheet1';

function doGet(e) {
  const p = e.parameter || {};
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  const sheet = ss.getSheetByName(SHEET_NAME) || ss.getSheets()[0];

  sheet.appendRow([
    new Date(),
    p.borrower || '',
    p.item || '',
    p.action || ''
  ]);

  return ContentService
    .createTextOutput(JSON.stringify({ ok: true }))
    .setMimeType(ContentService.MimeType.JSON);
}
```

3. Click **Save**.

## 3. Deploy as a web app

1. Click **Deploy → New deployment**.
2. Choose type **Web app**.
3. Set **Execute as: Me** and **Who has access: Anyone**.
4. Click **Deploy** and authorize the permission prompt.
5. Copy the **Web app URL** — it looks like:

   ```
   https://script.google.com/macros/s/AKfycb.../exec
   ```

## 4. Put the URL in the firmware

In `firmware/rfid_kiosk.ino`:

```cpp
const String SCRIPT_URL = "https://script.google.com/macros/s/PASTE_YOUR_ID_HERE/exec";
```

Upload the sketch again. Every borrow/return will append a row with `BORROWED` or `RETURNED` in column D.

## Notes

- `client.setInsecure()` is used because the ESP32 does not validate the Google certificate. This is acceptable for a school prototype; for a production deployment, pin the root CA certificate.
- If the Sheet does not update, check that the deployment is set to **Anyone**, that the URL ends in `/exec`, and that Serial Monitor prints `Log BORROWED -> HTTP 200`.
- Manual checkouts/returns entered in the Laravel dashboard are stored in the dashboard database; the ESP32 only logs taps it reads itself.

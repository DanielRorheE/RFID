/*
 * Generic USB RFID bridge.
 *
 * Supports:
 * - Web Serial readers, including ESP32 firmware and vendor serial terminals.
 * - USB keyboard-wedge readers (captured at the browser input layer).
 * - Raw WebHID readers, where the browser exposes the HID report.
 */

export function initUsbSerial() {
  const panel = document.getElementById('usb-serial-panel');
  if (!panel) return;

  const statusEl = panel.querySelector('[data-usb-status]');
  const logEl = panel.querySelector('[data-usb-log]');
  const serialBtn = panel.querySelector('[data-usb-connect]');
  const hidBtn = panel.querySelector('[data-usb-hid-connect]');
  const disconnectBtn = panel.querySelector('[data-usb-disconnect]');
  const sendForm = panel.querySelector('[data-usb-send-form]');
  const commandInput = panel.querySelector('[data-usb-command]');
  const baudInput = panel.querySelector('[data-usb-baud]');
  const unsupportedSerial = panel.querySelector('[data-usb-serial-unsupported]');
  const unsupportedHid = panel.querySelector('[data-usb-hid-unsupported]');
  const scanUrl = panel.dataset.scanUrl;
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

  let port = null;
  let reader = null;
  let writer = null;
  let hidDevice = null;
  let serialBuffer = '';
  let wedgeBuffer = '';
  let wedgeTimer = null;
  let lastUid = '';
  let lastUidAt = 0;
  let wedgeReaderActive = true;

  function setStatus(text, state = 'idle') {
    const colors = {
      idle: 'bg-slate-100 text-slate-600',
      connecting: 'bg-amber-50 text-amber-700',
      connected: 'bg-emerald-50 text-emerald-700',
      error: 'bg-rose-50 text-rose-700',
    };
    statusEl.textContent = text;
    statusEl.className = 'shrink-0 rounded-full px-3 py-1 text-xs font-bold ' + (colors[state] || colors.idle);
  }

  function addLine(text, kind = 'info') {
    const line = document.createElement('div');
    const colors = {
      info: 'text-slate-300',
      success: 'text-emerald-300',
      error: 'text-rose-300',
      command: 'text-indigo-300',
    };
    line.className = 'font-mono ' + (colors[kind] || colors.info);
    line.textContent = text;
    logEl.appendChild(line);
    while (logEl.childElementCount > 160) logEl.removeChild(logEl.firstChild);
    logEl.scrollTop = logEl.scrollHeight;
  }

  function normalizeUid(raw) {
    return String(raw)
      .trim()
      .replace(/^(UID|TAG|CARD|SCAN)\s*[:=#-]?\s*/i, '')
      .replace(/[^A-Za-z0-9]/g, '')
      .toUpperCase();
  }

  function extractUid(text) {
    if (!text) return null;

    const labeled = text.match(/(?:UID|TAG|CARD|SCAN)\s*[:=#-]?\s*([A-Za-z0-9][A-Za-z0-9:._-]{3,49})/i);
    if (labeled) return normalizeUid(labeled[1]);

    const esp32 = text.match(/Tag\s+read:\s*([A-Za-z0-9][A-Za-z0-9:._-]+)/i);
    if (esp32) return normalizeUid(esp32[1]);

    const raw = normalizeUid(text);
    if (/^[A-F0-9]{4,50}$/.test(raw) || /^\d{4,50}$/.test(raw)) return raw;
    return null;
  }

  async function submitUid(rawUid, source) {
    const uid = normalizeUid(rawUid);
    if (!uid) return;

    const now = Date.now();
    if (uid === lastUid && now - lastUidAt < 600) return;
    lastUid = uid;
    lastUidAt = now;

    addLine(`Tag read (${source}): ${uid}`, 'success');
    setStatus(`Processing ${uid}…`, 'connected');

    try {
      const response = await fetch(scanUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
        },
        body: JSON.stringify({ uid }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'Request rejected');

      const ok = data.ok === true;
      addLine(`${ok ? 'Accepted' : 'Rejected'}: ${data.title} — ${data.message}`, ok ? 'success' : 'error');
      setStatus(ok ? data.title : data.title || 'Tag rejected', ok ? 'connected' : 'error');
    } catch (error) {
      addLine(`Server error: ${error.message}`, 'error');
      setStatus('Server error', 'error');
    }
  }

  function processText(text, source) {
    const uid = extractUid(text);
    if (uid) submitUid(uid, source);
  }

  async function readSerialLoop() {
    const decoder = new TextDecoder();
    try {
      while (port?.readable) {
        reader = port.readable.getReader();
        try {
          while (true) {
            const { value, done } = await reader.read();
            if (done) break;
            serialBuffer += decoder.decode(value, { stream: true });
            const lines = serialBuffer.split(/\r\n|\n|\r/);
            serialBuffer = lines.pop() ?? '';
            lines.filter((line) => line.trim()).forEach((line) => {
              addLine(line);
              processText(line, 'serial');
            });
          }
        } catch (error) {
          addLine(`Serial read stopped: ${error.message}`, 'error');
        } finally {
          reader?.releaseLock();
          reader = null;
        }
        if (!port?.readable) break;
      }
    } finally {
      setStatus('USB device disconnected', 'idle');
    }
  }

  async function openSerial(selectedPort) {
    if (!selectedPort) return;
    if (port === selectedPort) return;

    try {
      setStatus('Opening USB serial reader…', 'connecting');
      const savedBaud = localStorage.getItem('rfid-usb-baud');
      const baudRate = Number(baudInput?.value || savedBaud || 115200);
      if (baudInput) baudInput.value = String(baudRate);
      localStorage.setItem('rfid-usb-baud', String(baudRate));
      await selectedPort.open({ baudRate });
      port = selectedPort;
      writer = port.writable?.getWriter();
      setStatus(`Serial reader connected · ${baudRate} baud`, 'connected');
      addLine(`--- USB serial connected at ${baudRate} baud ---`, 'success');
      readSerialLoop();
    } catch (error) {
      setStatus(`Could not open serial reader: ${error.message}`, 'error');
      addLine(error.message, 'error');
    }
  }

  if (!('serial' in navigator) && serialBtn) {
    serialBtn.disabled = true;
    unsupportedSerial?.classList.remove('hidden');
  }

  serialBtn?.addEventListener('click', async () => {
    try {
      const selected = await navigator.serial.requestPort();
      await openSerial(selected);
    } catch (error) {
      if (error.name !== 'NotFoundError') {
        setStatus('Serial connection cancelled or failed', 'error');
      }
    }
  });

  if (!('hid' in navigator) && hidBtn) {
    hidBtn.disabled = true;
    unsupportedHid?.classList.remove('hidden');
  }

  hidBtn?.addEventListener('click', async () => {
    try {
      const [device] = await navigator.hid.requestDevice({ filters: [] });
      if (!device) return;
      await device.open();
      hidDevice = device;
      setStatus(`HID reader connected · ${device.productName || 'USB RFID'}`, 'connected');
      addLine(`--- HID reader connected: ${device.productName || 'USB RFID'} ---`, 'success');
    } catch (error) {
      setStatus(`Could not open HID reader: ${error.message}`, 'error');
    }
  });

  if ('hid' in navigator) {
    navigator.hid.addEventListener('connect', async (event) => {
      hidDevice = event.device;
      try {
        if (!hidDevice.opened) await hidDevice.open();
        setStatus(`HID reader connected · ${hidDevice.productName || 'USB RFID'}`, 'connected');
        addLine(`--- HID reader detected: ${hidDevice.productName || 'USB RFID'} ---`, 'success');
      } catch (error) {
        addLine(`HID reader reconnect failed: ${error.message}`, 'error');
      }
    });

    navigator.hid.addEventListener('disconnect', (event) => {
      if (hidDevice === event.device) hidDevice = null;
      setStatus('HID reader disconnected', 'idle');
      addLine('--- HID USB reader disconnected ---');
    });

    navigator.hid.addEventListener('inputreport', (event) => {
      hidDevice = hidDevice || event.device;
      const bytes = Array.from(new Uint8Array(event.data.buffer));
      addLine(`HID report: ${bytes.map((byte) => byte.toString(16).padStart(2, '0')).join(' ')}`, 'info');

      const printable = bytes
        .filter((byte) => byte >= 32 && byte <= 126)
        .map((byte) => String.fromCharCode(byte))
        .join('');
      if (printable.length >= 4) {
        processText(printable, 'HID');
        return;
      }

      const keyMap = {
        4:'a',5:'b',6:'c',7:'d',8:'e',9:'f',10:'g',11:'h',12:'i',13:'j',14:'k',15:'l',16:'m',
        17:'n',18:'o',19:'p',20:'q',21:'r',22:'s',23:'t',24:'u',25:'v',26:'w',27:'x',28:'y',29:'z',
        30:'1',31:'2',32:'3',33:'4',34:'5',35:'6',36:'7',37:'8',38:'9',39:'0',44:' ',45:'-',47:'[',
        48:']',51:';',52:"'",54:',',55:'.',56:'/',
      };
      let text = '';
      for (let i = 2; i < bytes.length; i++) {
        if (keyMap[bytes[i]]) text += keyMap[bytes[i]];
      }
      if (text) {
        if (text.length === 1 && /[A-Za-z0-9]/.test(text)) wedgeBuffer += text;
        if (bytes.includes(40) || bytes.includes(88)) {
          processText(wedgeBuffer, 'HID keyboard');
          wedgeBuffer = '';
        }
      }
    });
  }

  disconnectBtn?.addEventListener('click', async () => {
    if (reader) await reader.cancel();
    if (writer) writer.releaseLock();
    if (port) await port.close();
    if (hidDevice) await hidDevice.close();
    port = null;
    writer = null;
    hidDevice = null;
    setStatus('Disconnected', 'idle');
    addLine('--- USB reader disconnected ---');
  });

  sendForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const command = commandInput.value.trim();
    if (!command) return;
    if (!writer) {
      addLine('Connect a serial reader first.', 'error');
      return;
    }
    try {
      await writer.write(new TextEncoder().encode(command + '\n'));
      addLine('> ' + command, 'command');
      commandInput.value = '';
    } catch (error) {
      addLine(`Send failed: ${error.message}`, 'error');
    }
  });

  baudInput?.addEventListener('change', () => {
    localStorage.setItem('rfid-usb-baud', baudInput.value);
  });

  if ('serial' in navigator) {
    navigator.serial.addEventListener('connect', async (event) => {
      addLine('USB serial device detected', 'success');
      await openSerial(event.port);
    });

    navigator.serial.addEventListener('disconnect', (event) => {
      if (port === event.port) {
        port = null;
        writer = null;
        reader = null;
      }
      setStatus('USB serial device disconnected', 'idle');
      addLine('--- USB serial device disconnected ---');
    });
  }

  document.addEventListener('keydown', (event) => {
    if (event.target instanceof HTMLInputElement ||
        event.target instanceof HTMLTextAreaElement ||
        event.target?.isContentEditable) return;

    if (event.key === 'Enter') {
      if (wedgeBuffer.length >= 4) processText(wedgeBuffer, 'keyboard-wedge');
      wedgeBuffer = '';
      clearTimeout(wedgeTimer);
      return;
    }

    if (event.key.length === 1) {
      wedgeBuffer += event.key;
      clearTimeout(wedgeTimer);
      wedgeTimer = setTimeout(() => { wedgeBuffer = ''; }, 250);
    }
  });

  (async () => {
    try {
      const savedBaud = localStorage.getItem('rfid-usb-baud');
      if (baudInput && savedBaud) baudInput.value = savedBaud;

      if ('serial' in navigator) {
        const ports = await navigator.serial.getPorts();
        if (ports.length === 1) await openSerial(ports[0]);
        if (ports.length > 1) {
          addLine(`${ports.length} authorized serial readers found. Use Connect serial to choose.`, 'info');
        }
      }

      if ('hid' in navigator) {
        const devices = await navigator.hid.getDevices();
        const reader = devices.find((device) => device.collections?.length);
        if (reader) {
          await reader.open();
          hidDevice = reader;
          setStatus(`HID reader ready · ${reader.productName || 'USB RFID'}`, 'connected');
          addLine(`--- Authorized HID reader ready: ${reader.productName || 'USB RFID'} ---`, 'success');
        }
      }
    } catch (_) {
      // Browser permission is required before a USB device can be reopened.
    }
  })();
}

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
  const scanToggle = panel.querySelector('[data-scan-toggle]');
  const scanToggleLabel = panel.querySelector('[data-scan-toggle-label]');
  const scanToggleKnob = panel.querySelector('[data-scan-toggle-knob]');
  const scanToggleHint = panel.querySelector('[data-scan-toggle-hint]');
  const scanUrl = panel.dataset.scanUrl;
  const heartbeatUrl = panel.dataset.heartbeatUrl;
  const bridgeUrl = panel.dataset.bridgeStatusUrl;
  const bridgeEl = panel.querySelector('[data-usb-bridge]');
  const bridgeDot = panel.querySelector('[data-usb-bridge-dot]');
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
  let lastScanPromise = null;
  let serialBridgeMode = false;
  let heartbeatInterval = null;
  let scanEnabled = false;
  let bridgeRunning = false;
  let bridgeConnected = false;
  let feedbackWarningShown = false;
  let readerReady = null;

  async function refreshBridgeStatus() {
    if (!bridgeUrl || !bridgeEl) return;

    try {
      const response = await fetch(bridgeUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });

      const data = await response.json();
      const bridge = data.bridge;
      bridgeRunning = Boolean(data.fresh && bridge && (bridge.state === 'connected' || bridge.state === 'waiting'));
      bridgeConnected = Boolean(data.fresh && bridge && bridge.state === 'connected');

      if (bridgeConnected) {
        bridgeEl.textContent = `USB bridge auto-connected · ${bridge.port || 'serial'} — no click needed`;
        bridgeEl.className = 'text-emerald-700';
        bridgeDot.className = 'h-2 w-2 shrink-0 rounded-full bg-emerald-500';
      } else if (data.fresh && bridge && bridge.state === 'waiting') {
        bridgeEl.textContent = 'USB bridge running · waiting for the reader to be plugged in';
        bridgeEl.className = 'text-amber-700';
        bridgeDot.className = 'h-2 w-2 shrink-0 rounded-full bg-amber-400';
      } else {
        bridgeEl.textContent = 'USB bridge not running · run scripts\\start-usb-bridge.ps1, or use Connect serial';
        bridgeEl.className = 'text-slate-600';
        bridgeDot.className = 'h-2 w-2 shrink-0 rounded-full bg-slate-300';
      }

      if (bridgeConnected) {
        setScanEnabled(true);
        setStatus(`RFID reader ready · USB bridge ${bridge.port || 'connected'}`, 'connected');
      }
    } catch (_) {
      bridgeRunning = false;
      bridgeConnected = false;
      bridgeEl.textContent = 'USB bridge status unavailable';
      bridgeEl.className = 'text-slate-600';
      bridgeDot.className = 'h-2 w-2 shrink-0 rounded-full bg-slate-300';
    }
  }

  async function sendBrowserHeartbeat() {
    if (!port || !heartbeatUrl) return;

    try {
      const response = await fetch(heartbeatUrl, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
        },
        cache: 'no-store',
      });
      if (!response.ok) {
        const data = await response.json();
        throw new Error(data.message || `HTTP ${response.status}`);
      }
    } catch (error) {
      addLine(`Reader heartbeat failed: ${error.message}`, 'error');
    }
  }

  function startBrowserHeartbeat() {
    if (heartbeatInterval) clearInterval(heartbeatInterval);
    sendBrowserHeartbeat();
    heartbeatInterval = setInterval(sendBrowserHeartbeat, 30000);
  }

  function stopBrowserHeartbeat() {
    if (heartbeatInterval) clearInterval(heartbeatInterval);
    heartbeatInterval = null;
  }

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

  function updateScanToggle() {
    if (!scanToggle) return;

    scanToggle.setAttribute('aria-checked', String(scanEnabled));
    scanToggle.classList.toggle('bg-emerald-500', scanEnabled);
    scanToggle.classList.toggle('bg-slate-300', !scanEnabled);
    scanToggleKnob?.classList.toggle('translate-x-6', scanEnabled);
    scanToggleKnob?.classList.toggle('translate-x-1', !scanEnabled);
    if (scanToggleLabel) {
      scanToggleLabel.textContent = scanEnabled ? 'On' : 'Off';
      scanToggleLabel.className = 'text-xs font-bold ' + (scanEnabled ? 'text-emerald-700' : 'text-slate-500');
    }
    if (scanToggleHint) {
      scanToggleHint.textContent = scanEnabled
        ? (bridgeConnected
          ? 'USB bridge ready — tap a borrower ID, then item tags.'
          : (bridgeRunning
            ? 'USB bridge is waiting for the reader.'
            : port
          ? (readerReady === true
            ? 'RFID reader ready — tap a borrower ID, then an item tag.'
            : (readerReady === false
              ? 'ESP32 connected, but the MFRC522 is unavailable. Check its power and SPI wiring.'
              : 'ESP32 connected; checking whether the MFRC522 reader is ready.'))
            : 'Enabled — connect the ESP32 if it is not already connected.'))
        : 'Paused — RFID scans will not be recorded.';
    }
  }

  function updateReaderReadiness(ready, message) {
    readerReady = ready;
    updateScanToggle();
    if (message) setStatus(message, ready ? 'connected' : 'error');
  }

  function setScanEnabled(enabled) {
    scanEnabled = enabled;
    localStorage.setItem('rfid-scan-enabled', String(enabled));
    updateScanToggle();
    if (!enabled && port) setStatus('Scanning paused · serial connected', 'idle');
    else if (!enabled && bridgeConnected) setStatus('Scanning paused · USB bridge connected', 'idle');
    else if (enabled && port) {
      setStatus(
        readerReady === true
          ? `MFRC522 ready · ${baudInput?.value || 115200} baud`
          : (readerReady === false ? 'ESP32 connected · MFRC522 unavailable' : 'ESP32 connected · checking MFRC522'),
        readerReady === false ? 'error' : (readerReady === true ? 'connected' : 'connecting'),
      );
    } else if (enabled && bridgeConnected) {
      setStatus('RFID reader ready · USB bridge connected', 'connected');
    }
  }

  function rememberPort(selectedPort) {
    const info = selectedPort.getInfo();
    localStorage.setItem('rfid-usb-port-info', JSON.stringify({
      usbVendorId: info.usbVendorId,
      usbProductId: info.usbProductId,
    }));
  }

  function preferredPort(ports) {
    const saved = localStorage.getItem('rfid-usb-port-info');
    if (saved) {
      try {
        const info = JSON.parse(saved);
        const match = ports.find((candidate) => {
          const candidateInfo = candidate.getInfo();
          return candidateInfo.usbVendorId === info.usbVendorId
            && candidateInfo.usbProductId === info.usbProductId;
        });
        if (match) return match;
      } catch (error) {
        addLine(`Saved USB reader preference is invalid: ${error.message}`, 'error');
        localStorage.removeItem('rfid-usb-port-info');
      }
    }

    return ports.length === 1 ? ports[0] : null;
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

  async function sendSerialFeedback(data) {
    if (!writer) {
      addLine('Cannot reply to ESP32: serial writer is unavailable.', 'error');
      return;
    }

    const clean = (value) => String(value ?? '').replace(/[\r\n|]/g, ' ').trim();
    const success = data?.ok === true;
    const feedback = [
      success ? 'ok' : 'fail',
      clean(success ? data.tone : 'error'),
      clean(data?.title || (success ? 'Scan complete' : 'Scan failed')),
      clean(data?.message || ''),
      clean(data?.borrower || ''),
      clean(data?.item || ''),
      clean(data?.mode || ''),
    ].join('|');

    try {
      await writer.write(new TextEncoder().encode(`FEEDBACK:${feedback}\n`));
    } catch (error) {
      addLine(`Could not reply to ESP32: ${error.message}`, 'error');
    }
  }

  function extractUid(text) {
    if (!text) return null;

    const esp32 = text.match(/Tag\s+read:\s*([A-Za-z0-9][A-Za-z0-9:._-]+)/i);
    if (esp32) return normalizeUid(esp32[1]);

    const labeled = text.match(/(?:UID|TAG|CARD|SCAN)\s*[:=#-]?\s*([A-Za-z0-9][A-Za-z0-9:._-]{3,49})/i);
    if (labeled) return normalizeUid(labeled[1]);

    const raw = normalizeUid(text);
    if (/^[A-F0-9]{4,50}$/.test(raw) || /^\d{4,50}$/.test(raw)) return raw;
    return null;
  }

  async function submitUid(rawUid, source, replyToSerial = false) {
    const uid = normalizeUid(rawUid);
    if (!uid) return;
    if (!scanEnabled) {
      addLine(`Ignored ${source} scan while scanning is paused: ${uid}`, 'info');
      return;
    }

    const now = Date.now();
    if (uid === lastUid && now - lastUidAt < 600) {
      if (replyToSerial && lastScanPromise) {
        await sendSerialFeedback(await lastScanPromise);
      }
      return;
    }
    lastUid = uid;
    lastUidAt = now;

    addLine(`Tag read (${source}): ${uid}`, 'success');
    setStatus(`Processing ${uid}…`, 'connected');

    lastScanPromise = (async () => {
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
        const body = await response.json();
        const data = response.ok ? body : {
          ...body,
          ok: false,
          tone: 'error',
          title: body.message || 'Request rejected',
          message: body.message || 'The dashboard rejected this scan.',
        };

        const ok = data.ok === true;
        addLine(`${ok ? 'Accepted' : 'Rejected'}: ${data.title} — ${data.message}`, ok ? 'success' : 'error');
        if (data.registration_required && data.uid) {
          window.dispatchEvent(new CustomEvent('rfid:register-card', { detail: { uid: data.uid } }));
        }
        setStatus(ok ? data.title : data.title || 'Tag rejected', ok ? 'connected' : 'error');
        return data;
      } catch (error) {
        addLine(`Server error: ${error.message}`, 'error');
        setStatus('Server error', 'error');
        return {
          ok: false,
          tone: 'error',
          title: 'Server error',
          message: error.message,
        };
      }
    })();

    const data = await lastScanPromise;
    const fromBrowserHid = ['HID', 'HID keyboard', 'keyboard-wedge'].includes(source);
    if (replyToSerial || fromBrowserHid) {
      if (writer) {
        feedbackWarningShown = false;
        await sendSerialFeedback(data);
      } else if (fromBrowserHid && !feedbackWarningShown) {
        addLine('ESP32 buzzer feedback unavailable. Connect the ESP32 with Connect ESP32.', 'error');
        feedbackWarningShown = true;
      }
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
              if (/RFID kiosk booting.*serial bridge mode/i.test(line)) {
                serialBridgeMode = true;
              }

              if (/^READER_OK$/i.test(line)) {
                updateReaderReadiness(true, 'MFRC522 reader ready');
              } else if (/^READER_ERROR:/i.test(line)) {
                updateReaderReadiness(false, 'ESP32 connected · MFRC522 unavailable');
              } else {
                const info = line.match(/(?:^|;)reader=(ok|error)(?:;|$)/i);
                if (info) {
                  updateReaderReadiness(info[1].toLowerCase() === 'ok',
                    info[1].toLowerCase() === 'ok'
                      ? 'MFRC522 reader ready'
                      : 'ESP32 connected · MFRC522 unavailable');
                }
              }

              const bridgeScan = line.match(/^SCAN_REQUEST:\s*([A-Za-z0-9][A-Za-z0-9:._-]{3,49})$/i);
              if (bridgeScan) {
                submitUid(bridgeScan[1], 'serial bridge', true);
              } else if (!serialBridgeMode) {
                processText(line, 'serial');
              }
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
    if (!scanEnabled) {
      addLine('Turn automatic scanning on before connecting the serial reader.', 'info');
      return;
    }

    try {
      setStatus('Opening USB serial reader…', 'connecting');
      const savedBaud = localStorage.getItem('rfid-usb-baud');
      const baudRate = Number(baudInput?.value || savedBaud || 115200);
      if (baudInput) baudInput.value = String(baudRate);
      localStorage.setItem('rfid-usb-baud', String(baudRate));
      serialBridgeMode = false;
      await selectedPort.open({ baudRate });
      port = selectedPort;
      rememberPort(selectedPort);
      writer = port.writable?.getWriter();
      readerReady = null;
      setStatus(`Serial connected · checking MFRC522 · ${baudRate} baud`, 'connecting');
      updateScanToggle();
      addLine(`--- USB serial connected at ${baudRate} baud ---`, 'success');
      startBrowserHeartbeat();
      readSerialLoop();
      if (writer) await writer.write(new TextEncoder().encode('INFO\n'));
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
    if (bridgeRunning) {
      setScanEnabled(true);
      setStatus(bridgeConnected ? 'RFID reader ready · USB bridge connected' : 'USB bridge waiting for reader', bridgeConnected ? 'connected' : 'connecting');
      return;
    }

    try {
      const selected = await navigator.serial.requestPort();
      setScanEnabled(true);
      await openSerial(selected);
    } catch (error) {
      if (error.name !== 'NotFoundError') {
        setStatus('Serial connection cancelled or failed', 'error');
      }
    }
  });

  scanToggle?.addEventListener('click', async () => {
    if (scanEnabled) {
      setScanEnabled(false);
      return;
    }

    setScanEnabled(true);
    if (bridgeRunning) {
      setStatus(bridgeConnected ? 'RFID reader ready · USB bridge connected' : 'USB bridge waiting for reader', bridgeConnected ? 'connected' : 'connecting');
      return;
    }
    if (port || !('serial' in navigator)) return;

    try {
      const selected = await navigator.serial.requestPort();
      await openSerial(selected);
    } catch (error) {
      setScanEnabled(false);
      if (error.name !== 'NotFoundError') {
        setStatus(`Could not connect RFID reader: ${error.message}`, 'error');
        addLine(`Could not connect RFID reader: ${error.message}`, 'error');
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
      setScanEnabled(true);
      setStatus(`HID reader connected · ${device.productName || 'USB RFID'}`, 'connected');
      addLine(`--- HID reader connected: ${device.productName || 'USB RFID'} ---`, 'success');
    } catch (error) {
      setStatus(`Could not open HID reader: ${error.message}`, 'error');
    }
  });

  if ('hid' in navigator) {
    navigator.hid.addEventListener('connect', async (event) => {
      if (!scanEnabled) return;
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
      const bytes = Array.from(new Uint8Array(
        event.data.buffer,
        event.data.byteOffset,
        event.data.byteLength,
      ));
      addLine(`HID report: ${bytes.map((byte) => byte.toString(16).padStart(2, '0')).join(' ')}`, 'info');

      const printable = bytes
        .filter((byte) => byte >= 32 && byte <= 126)
        .map((byte) => String.fromCharCode(byte))
        .join('');
      if (printable.length >= 4) {
        processText(printable, 'HID');
        return;
      }

      const decoded = decodeHidKeyboardReport(bytes, wedgeBuffer);
      wedgeBuffer = decoded.buffer;
      if (decoded.scan) {
        processText(decoded.scan, 'HID keyboard');
      }
    });
  }

  disconnectBtn?.addEventListener('click', async () => {
    setScanEnabled(false);
    if (reader) await reader.cancel();
    if (writer) writer.releaseLock();
    if (port) await port.close();
    stopBrowserHeartbeat();
    if (hidDevice) await hidDevice.close();
    port = null;
    writer = null;
    hidDevice = null;
    readerReady = null;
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
      await refreshBridgeStatus();
      if (bridgeRunning) {
        addLine('The background USB bridge is handling this reader automatically.', 'info');
        return;
      }
      if (scanEnabled) await openSerial(event.port);
    });

    navigator.serial.addEventListener('disconnect', (event) => {
      if (port === event.port) {
        port = null;
        writer = null;
        reader = null;
        readerReady = null;
        stopBrowserHeartbeat();
        updateScanToggle();
      }
      setStatus(scanEnabled ? 'Reader disconnected · scanning will reconnect when available' : 'Reader disconnected', 'idle');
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

      await refreshBridgeStatus();

      if ('serial' in navigator) {
        const ports = await navigator.serial.getPorts();
        const savedPreference = localStorage.getItem('rfid-scan-enabled');
        const selected = preferredPort(ports);
        scanEnabled = savedPreference === null
          ? Boolean(selected)
          : savedPreference === 'true';
        localStorage.setItem('rfid-scan-enabled', String(scanEnabled));
        updateScanToggle();

        if (scanEnabled && !bridgeRunning && selected) {
          await openSerial(selected);
        } else if (scanEnabled && ports.length > 1 && !selected) {
          addLine(`${ports.length} authorized serial readers found. Use Connect ESP32 to choose.`, 'info');
        } else if (scanEnabled && !bridgeRunning && !selected) {
          setStatus('Scanning enabled · connect the ESP32 once', 'connecting');
        }
      } else {
        scanEnabled = localStorage.getItem('rfid-scan-enabled') === 'true';
        updateScanToggle();
      }

      if ('hid' in navigator) {
        const devices = await navigator.hid.getDevices();
        const reader = devices.find((device) => device.collections?.length);
        if (reader && scanEnabled) {
          await reader.open();
          hidDevice = reader;
          setStatus(`HID reader ready · ${reader.productName || 'USB RFID'}`, 'connected');
          addLine(`--- Authorized HID reader ready: ${reader.productName || 'USB RFID'} ---`, 'success');
        }
      }
    } catch (error) {
      setStatus(`Reader auto-connect failed: ${error.message}`, 'error');
      addLine(`Reader auto-connect failed: ${error.message}`, 'error');
    }
  })();

  refreshBridgeStatus();
  setInterval(refreshBridgeStatus, 5000);
}

export function decodeHidKeyboardReport(bytes, buffer = '') {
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

  const nextBuffer = text.length === 1 && /[A-Za-z0-9]/.test(text)
    ? buffer + text
    : buffer;
  const enter = bytes.includes(40) || bytes.includes(88);

  return {
    scan: enter && nextBuffer.length >= 4 ? nextBuffer : null,
    buffer: enter ? '' : nextBuffer,
  };
}

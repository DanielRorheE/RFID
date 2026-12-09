<section id="usb-serial-panel"
         data-scan-url="{{ route('devices.simulate', $device) }}"
         data-heartbeat-url="{{ route('devices.heartbeat', $device) }}"
         data-bridge-status-url="{{ route('devices.bridge') }}"
         class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="font-bold text-slate-900">RFID scanning</h2>
            <p class="mt-1 text-xs text-slate-500">Scan a borrower ID to check out one unit from tagless stock; scan that ID again to return it. Tagged items still require their item tag.</p>
        </div>
        <span data-usb-status class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">Checking reader…</span>
    </div>

    <div class="mt-4 flex items-center justify-between gap-4 rounded-xl bg-slate-50 p-4">
        <div>
            <p class="text-sm font-semibold text-slate-800">Automatic scan</p>
            <p data-scan-toggle-hint class="mt-1 text-xs text-slate-500">Scanning is off until the reader is enabled.</p>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <span data-scan-toggle-label class="text-xs font-bold text-slate-500">Off</span>
            <button type="button" data-scan-toggle role="switch" aria-checked="false"
                    class="relative inline-flex h-7 w-12 items-center rounded-full bg-slate-300 transition"
                    aria-label="Toggle automatic RFID scanning">
                <span data-scan-toggle-knob class="inline-block h-5 w-5 translate-x-1 rounded-full bg-white shadow transition"></span>
            </button>
        </div>
    </div>
    <p class="mt-2 text-xs text-slate-500">The dashboard confirms the MFRC522 is ready before reporting scans as available.</p>
    <p class="mt-1 text-xs text-slate-500">For ID-only checkout, add exactly one inventory record with its RFID UID left blank and set its stock quantity. A new borrower card is saved automatically as a guest; update the person's name in Borrowers later.</p>

    <details class="mt-4 border-t border-slate-100 pt-4">
        <summary class="cursor-pointer text-xs font-semibold text-slate-500 hover:text-slate-800">Reader connection and diagnostics</summary>
        <p class="mt-3 text-xs text-slate-500">The USB bridge can connect the ESP32 automatically. If it is not running, connect the reader here and allow the browser once.</p>

        <div class="mt-3 flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs">
            <span data-usb-bridge-dot class="h-2 w-2 shrink-0 rounded-full bg-slate-300"></span>
            <span data-usb-bridge class="text-slate-600">Checking USB auto-connect bridge…</span>
        </div>

        <div data-usb-serial-unsupported class="mt-3 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
            Serial connection requires Chrome or Edge.
        </div>
        <div data-usb-hid-unsupported class="mt-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
            HID connection requires Chrome or Edge.
        </div>

        <div class="mt-3 grid grid-cols-2 gap-2">
            <button type="button" data-usb-connect class="rounded-lg bg-orange-600 px-3 py-2.5 text-sm font-semibold text-white hover:bg-orange-700">Connect ESP32</button>
            <button type="button" data-usb-hid-connect class="rounded-lg border border-slate-200 px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Connect HID</button>
        </div>

        <div class="mt-3 flex items-center justify-between">
            <button type="button" data-usb-disconnect class="text-xs font-semibold text-slate-500 hover:text-slate-800">Disconnect reader</button>
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-500" for="usb-baud">Baud
                <select id="usb-baud" data-usb-baud class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-700">
                    <option value="9600">9600</option>
                    <option value="19200">19200</option>
                    <option value="38400">38400</option>
                    <option value="57600">57600</option>
                    <option value="115200" selected>115200</option>
                </select>
            </label>
        </div>

        <div data-usb-log class="mt-3 h-32 overflow-y-auto rounded-lg bg-slate-950 p-3 text-[11px] leading-5"></div>
        <form data-usb-send-form class="mt-2 flex gap-2">
            <input type="text" data-usb-command placeholder="Serial command"
                   class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 font-mono text-xs outline-none focus:border-orange-500 focus:ring-4 focus:ring-orange-100">
            <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-800">Send</button>
        </form>
    </details>
</section>

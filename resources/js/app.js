import './bootstrap';
import { initUsbSerial } from './usb';

document.addEventListener('DOMContentLoaded', () => {
    initUsbSerial();
});

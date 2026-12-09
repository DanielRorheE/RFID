import './bootstrap';
import { initUsbSerial } from './usb';
import QRCode from 'qrcode';

document.addEventListener('DOMContentLoaded', () => {
    initUsbSerial();

    document.querySelectorAll('[data-qr-code]').forEach((container) => {
        const canvas = container.querySelector('canvas');
        const value = container.dataset.qrValue;

        if (!canvas || !value) return;

        QRCode.toCanvas(canvas, value, {
            width: 220,
            margin: 2,
            color: { dark: '#1e293b', light: '#ffffff' },
        }).catch((error) => {
            console.error('Could not generate the borrower QR code.', error);
            const status = container.querySelector('[data-qr-status]');
            if (status) status.textContent = 'Could not generate the QR code. Check the browser console.';
        });
    });
});

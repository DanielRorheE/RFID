import assert from 'node:assert/strict';
import test from 'node:test';
import { decodeHidKeyboardReport } from '../../resources/js/usb.js';

test('HID keyboard reports submit the buffered UID on Enter', () => {
  let result = decodeHidKeyboardReport([0, 0, 30], '');
  assert.equal(result.buffer, '1');
  assert.equal(result.scan, null);

  result = decodeHidKeyboardReport([0, 0, 31], result.buffer);
  assert.equal(result.buffer, '12');

  result = decodeHidKeyboardReport([0, 0, 32], result.buffer);
  assert.equal(result.buffer, '123');

  result = decodeHidKeyboardReport([0, 0, 33], result.buffer);
  assert.equal(result.buffer, '1234');

  result = decodeHidKeyboardReport([0, 0, 40], result.buffer);
  assert.equal(result.scan, '1234');
  assert.equal(result.buffer, '');
});

test('short HID keyboard input is cleared on Enter without submission', () => {
  const result = decodeHidKeyboardReport([0, 0, 40], '12');

  assert.equal(result.scan, null);
  assert.equal(result.buffer, '');
});

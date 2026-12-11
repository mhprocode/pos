import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

import { parseNominal, formatRupiah } from '../../resources/js/modules/format.js';

const here = dirname(fileURLToPath(import.meta.url));
const fixture = JSON.parse(readFileSync(join(here, '../Dukungan/nominal.json'), 'utf8'));

/**
 * Tester ini menutup lubang yang tidak bisa ditutup tes PHP: parseNominal()
 * dipakai browser untuk menentukan kembalian dan nominal yang dikirim, tapi
 * tidak pernah dieksekusi di server. Tanpa tes di sini, perubahan aturan
 * parsing akan lolos dari CI dan hanya muncul sebagai kembalian salah di
 * layar kasir.
 *
 * Kasus dibaca dari fixture yang sama dengan tes PHP, jadi kedua sisi tidak
 * bisa berbeda diam-diam.
 */
test('parseNominal mengikuti kontrak nominal yang sama dengan PHP', () => {
  for (const { masuk, keluar } of fixture.kasus) {
    const hasil = parseNominal(masuk);
    if (keluar === null) {
      assert.equal(hasil, null, `"${masuk}" seharusnya null, dapat ${JSON.stringify(hasil)}`);
    } else {
      assert.equal(hasil, keluar, `"${masuk}" seharusnya ${keluar}, dapat ${JSON.stringify(hasil)}`);
    }
  }
});

test('parseNominal menolak teks yang bukan angka', () => {
  for (const teks of ['seratus ribu', 'abc', 'Rp', '--', '.']) {
    assert.equal(parseNominal(teks), null, `"${teks}" seharusnya null`);
  }
});

test('parseNominal menerima angka dan null apa adanya', () => {
  assert.equal(parseNominal(50000), 50000);
  assert.equal(parseNominal(null), null);
  assert.equal(parseNominal(undefined), null);
});

/**
 * parseFloat() adalah penyebab bug kembalian: parseFloat("50.000") = 50.
 * Tes ini mengunci alasan kenapa parseNominal() diperlukan, supaya tidak ada
 * yang menggantinya kembali dengan parseFloat().
 */
test('parseFloat tidak bisa dipakai untuk nominal berformat Indonesia', () => {
  assert.equal(parseFloat('50.000'), 50);
  assert.equal(parseNominal('50.000'), 50000);
});

test('formatRupiah dan parseNominal saling bolak', () => {
  for (const nilai of [0, 50000, 1234567.89, 1000000000.99]) {
    const teks = formatRupiah(nilai, false);
    assert.equal(parseNominal(teks), nilai, `"${teks}" tidak kembali menjadi ${nilai}`);
  }
});
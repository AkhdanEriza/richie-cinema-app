## Ringkasan

- Jelaskan perubahan utama dan tujuannya.

## Pengujian

- Jelaskan skenario yang diuji serta hasil pemeriksaan lokal.

## Daftar Periksa

- [ ] Controller tipis; logika bisnis berada di Action (`ES-ARC-01`, `ES-ARC-02`)
- [ ] Input divalidasi lewat `FormRequest` dan hanya `validated()` yang dipakai (`ES-ARC-04`)
- [ ] Otorisasi diperiksa dan pembatasan data per peran diuji (`ES-SEC-01`, `ES-SEC-04`)
- [ ] Tidak ada query mentah tanpa binding; nama kolom urutan dari daftar putih (`ES-DB-02`, `ES-DB-03`)
- [ ] Tidak ada N+1; relasi dimuat di awal; test jumlah query ada untuk halaman kritis (`ES-DB-10`, `ES-DB-18`)
- [ ] Operasi multi-tabel dalam transaksi; konkurensi dan idempotensi dipertimbangkan (`ES-DB-21` sampai `ES-DB-27`)
- [ ] Nominal dan status tidak dipercaya dari klien (`ES-SEC-07`)
- [ ] Props ke frontend hanya field yang dibutuhkan lewat Resource (`ES-SEC-05`)
- [ ] Dependensi domain disuntik lewat constructor (`ES-SOLID-01`)
- [ ] Test baru mencakup jalur sukses dan gagal (`ES-TST-01`)
- [ ] Pint, Larastan, `vp check`, `vue-tsc`, dan seluruh test Pest & Vitest lolos
- [ ] Review lokal CodeRabbit sudah dijalankan pada setiap unit dan temuan valid telah ditangani
- [ ] Dokumen di `docs/` diperbarui bila perilaku berubah

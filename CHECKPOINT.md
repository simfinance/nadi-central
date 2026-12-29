# NADI Central — Checkpoint

Dokumen ini menggunakan metode append-only. Setiap sesi pekerjaan baru harus menambahkan entri di bagian paling bawah dan tidak boleh menimpa atau menghapus checkpoint sebelumnya.

---

## Entry 2026-12-23 — Agent Core-only approval and telemetry lifecycle

**Status:** Implementasi test selesai dan CI Central lulus.

**Waktu pencatatan:** 2026-12-23 09:28 WIB (UTC+07:00)

**Repository:** `simfinance/nadi-central`  
**Branch:** `main`

### Pekerjaan yang diselesaikan

1. Menambahkan feature test `tests/Feature/AgentCoreApprovalTelemetryLifecycleTest.php`.
2. Menguji enrollment Agent Core tanpa Laravel application (`applications=[]`).
3. Memastikan Control Poll mengembalikan status pending untuk Agent Core yang baru terdaftar.
4. Memastikan host telemetry ditolak sebelum approval dan batch tidak disimpan.
5. Menjalankan approval melalui alur administrasi Central.
6. Memastikan Control Poll mengembalikan status approved setelah approval.
7. Memastikan host telemetry diterima langsung oleh Central, termasuk penyimpanan batch dan record dengan `application_id=null`.
8. Memastikan telemetry kembali ditolak setelah Agent Core disuspend.
9. Memperbaiki namespace PHP pada test setelah CI pertama menunjukkan syntax error akibat escaping namespace pada commit awal.

### Commit

- Test lifecycle awal: `4cabb1eb63e92368e2a72a102306ddbf29dec009`.
- Koreksi namespace: `a9a3510f2c5eae3e7568b95032267657d279d9c3`.

### Verifikasi

GitHub Actions — [Central CI run #51188344388](https://github.com/simfinance/nadi-central/actions/runs/51188344388)

**Hasil: success.** Kedua job lulus:

- `php-tests`: seluruh automated tests lulus, termasuk feature test lifecycle Agent Core-only.
- `telemetry-backend-integration`: verifikasi Prometheus Remote Write dan Loki Push lulus.

Run sebelumnya untuk commit test awal gagal hanya karena namespace test tertulis dengan escaping yang keliru. Koreksi sudah dikomit dan run berikutnya lulus.

### Batasan yang masih berlaku

- Test ini membuktikan lifecycle approval dan penerimaan telemetry pada lingkungan CI Central, bukan konektivitas ke deployment Central produksi.
- Belum ada release Agent Core kompatibel yang dipublikasikan.
- Belum dilakukan fresh install/update/uninstall pada host Ubuntu disposable.
- Pengujian operasional Central aktual dan validasi host tetap menjadi release gate sebelum instalasi pengguna.

### Langkah berikutnya

1. Menyelesaikan validasi installer dan release asset Agent Core.
2. Melakukan uji integrasi end-to-end ke Central aktual setelah installer dan binary kompatibel siap.
3. Menjaga approval Agent Core dan approval Laravel application tetap independen.


---

## Entry 2026-12-29 — Agent Core host-stream acceptance coverage

**Status:** Expanded Central lifecycle test and CI passed.

**Waktu pencatatan:** 2026-12-29 (UTC+07:00)

**Repository:** `simfinance/nadi-central`  
**Branch:** `main`

### Pekerjaan yang diselesaikan

1. Memperluas `tests/Feature/AgentCoreApprovalTelemetryLifecycleTest.php` agar batch Agent Core-only berisi dua stream yang benar-benar dikirim runtime Agent Core: `server_metrics` dan `nginx_metrics`.
2. Memastikan kedua record diterima dalam satu batch setelah Agent Core disetujui, dengan `application_id=null`.
3. Mempertahankan verifikasi bahwa batch ditolak sebelum approval dan setelah Agent Core disuspend.
4. Test tetap menggunakan Agent Core tanpa Laravel applications (`applications=[]`), sehingga tidak ada ketergantungan approval aplikasi untuk host telemetry.
5. Mengoreksi assertion test agar hanya memakai kolom yang benar-benar tersedia pada tabel `nadi_telemetry_records`; stream yang tidak didukung tetap akan menyebabkan batch gagal dan test tidak lulus.

### Commit

- Perluasan stream test: `d682b2131718e1b1ba9fba541ed01310080174d8`.
- Koreksi assertion sesuai skema tabel: `b9f735184d4c5c1b86eb17d5e60b36146dda715e`.

### Verifikasi

GitHub Actions — [Central CI run #52443827493](https://github.com/simfinance/nadi-central/actions/runs/52443827493): **success**.

- PHP automated tests: success, termasuk lifecycle Agent Core-only dengan `server_metrics` dan `nginx_metrics`.
- Telemetry backend integration: success.
- Prometheus Remote Write dan Loki Push integration: success.
- Prometheus scrape validation: success.

### Batasan

Ini membuktikan penerimaan stream pada lingkungan integrasi CI Central, bukan koneksi ke deployment Central produksi. Enrollment/approval/telemetry terhadap Central produksi masih harus diuji dengan identitas Agent Core yang memang akan dipakai pada instalasi yang disetujui.


---

## Koreksi append-only — Agent Core-only tampil di daftar approval admin

**Waktu pencatatan:** 2026-12-29 (UTC+07:00)

Feature test diperluas untuk memanggil daftar Agent Core Approval setelah enrollment Agent Core-only. Test memastikan Agent dengan `installation_state=installed` dan `applications_count=0` tetap muncul di daftar yang dapat di-approve oleh administrator. Approval kemudian dilakukan pada Agent Core tanpa memerlukan aplikasi Laravel.

- Commit test: `dd64d22984f15c4167facdbccd2ac0f8de8d9286`.
- GitHub Actions [Central CI #52444065593](https://github.com/simfinance/nadi-central/actions/runs/52444065593): **success**.
- PHP automated tests: success.
- Telemetry backend integration: success.
- Prometheus scrape validation: success.

Hasil ini melengkapi verifikasi alur admin untuk producer Agent Core-only pada lingkungan CI. Aktivasi pada deployment Central produksi tetap memerlukan pengujian operasional tersendiri.

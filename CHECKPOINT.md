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

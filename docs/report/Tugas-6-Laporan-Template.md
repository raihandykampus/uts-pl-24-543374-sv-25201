# Laporan Praktikum Tugas 6: Observabilitas, Logging, dan Health Check

## 1. Identitas Mahasiswa
- **Nama**: [MASUKKAN NAMA ANDA]
- **NIM**: [MASUKKAN NIM ANDA]
- **Kelas**: [MASUKKAN KELAS ANDA]
- **Mata Kuliah**: Evolusi dan Konstruksi Perangkat Lunak
- **Program Studi**: Sarjana Terapan Teknologi Rekayasa Perangkat Lunak
- **Departemen**: Teknik Elektro dan Informatika, Sekolah Vokasi, Universitas Gadjah Mada
- **Tahun**: 2026

---

## 2. Tujuan Pengerjaan
1. Mengonfigurasi mekanisme logging Laravel agar langsung diteruskan ke standard output (`stdout`/`stderr`) container Docker, bukan tersimpan di file lokal container.
2. Mengimplementasikan *structured logging* dengan konteks aktor, aksi, dan alasan (bebas dari data pribadi / sensitif) pada minimal tiga alur penting aplikasi backend.
3. Membuat dan menguji endpoint publik `GET /health` yang melakukan deep check mandiri terhadap konektivitas nyata database (`SELECT 1`) dan operasi cache (`put`, `get`, `forget`), serta mengembalikan kode HTTP 200 saat sehat dan HTTP 503 saat bermasalah.
4. Mengonfigurasi healthcheck pada Docker Compose untuk memastikan status kesiapan (*readiness*) dan kesehatan (*liveness*) container dapat dipantau melalui `docker compose ps`.
5. Melakukan simulasi skenario kegagalan database dan membuktikan pemulihan otomatis layanan saat database pulih.
6. Menerapkan pembatasan ukuran file log (*log rotation*) pada Docker daemon untuk mencegah kehabisan kapasitas media penyimpanan (*disk exhaustion*).

---

## 3. Konfigurasi Laravel Logging ke stdout

### 3.1. Penjelasan Konfigurasi
Sebelum perbaikan, Laravel menggunakan channel default `stack` yang mengarah ke `single`, di mana output ditulis ke file lokal `/app/storage/logs/laravel.log`. Pada arsitektur container, pola ini membuat log sulit diagregasi dan tidak muncul saat menjalankan `docker compose logs`.

Konfigurasi diperbarui pada:
1. **`backend/config/logging.php`**: Menambahkan channel `stdout` dengan handler Monolog `StreamHandler` ke stream `php://stdout`.
2. **`docker-compose.yml`**: Menetapkan environment variable `LOG_CHANNEL: stdout` dan `LOG_LEVEL: debug` pada service backend.
3. **`backend/.env.example`** dan **`backend/.env`**: Menyelaraskan `LOG_CHANNEL=stdout`.

```php
// Cuplikan backend/config/logging.php
'stdout' => [
    'driver' => 'monolog',
    'level' => env('LOG_LEVEL', 'debug'),
    'handler' => StreamHandler::class,
    'formatter' => env('LOG_STDOUT_FORMATTER'),
    'with' => [
        'stream' => 'php://stdout',
    ],
    'processors' => [PsrLogMessageProcessor::class],
],
```

### 3.2. Bukti Log Terbaca via Docker Logs
[MASUKKAN SCREENSHOT/OUTPUT TERMINAL DI SINI]
*(Contoh output `docker compose logs backend` yang membuktikan log aplikasi tampil langsung di konsol).*

---

## 4. Implementasi Structured Logging

### 4.1. Tiga Alur Utama dan Alasan Pemilihan
Tiga alur bisnis kritis dipilih untuk mengamati siklus operasional aplikasi:

1. **Alur 1: Task Berhasil Dibuat (Level: `INFO`)**
   - **Lokasi**: `TaskController::store`
   - **Alasan**: Memberikan jejak audit saat data baru berhasil tersimpan ke sistem, memuat ID entitas yang dihasilkan.
   - **Konteks**:
     - `actor_type`: `authenticated_user`
     - `action`: `task_create`
     - `reason`: `task_created_successfully`
     - `task_id`: ID task baru

2. **Alur 2: Validasi Task Gagal (Level: `WARNING`)**
   - **Lokasi**: `TaskController::store`
   - **Alasan**: Mendeteksi adanya input yang tidak memenuhi kontrak API atau potensi anomali payload dari klien tanpa mencatat data input pengguna yang mungkin sensitif.
   - **Konteks**:
     - `actor_type`: `authenticated_user`
     - `action`: `task_create_validation`
     - `reason`: `validation_failed`
     - `failed_fields`: Daftar nama atribut yang gagal validasi (misal `["title", "status"]`)

3. **Alur 3: Database Tidak Dapat Dihubungi (Level: `ERROR`)**
   - **Lokasi**: `HealthController::check`
   - **Alasan**: Memberikan peringatan kegagalan infrastruktur kritis secara terstruktur tanpa mengekspos credential database, host, query mentah, atau stack trace.
   - **Konteks**:
     - `actor_type`: `system`
     - `action`: `database_health_check`
     - `reason`: `database_unavailable`
     - `service`: `database`

### 4.2. Bukti Structured Log di Konsol Container
[MASUKKAN SCREENSHOT/OUTPUT DI SINI]
*(Tampilkan tangkapan layar output `docker compose logs backend` yang memuat baris log INFO, WARNING, dan ERROR).*

---

## 5. Implementasi dan Pengujian Endpoint `/health`

### 5.1. Logika Pemeriksaan Mandiri
Endpoint publik `GET /health` diimplementasikan pada `HealthController.php` tanpa middleware autentikasi:
- **Pemeriksaan Database**: Mengeksekusi query aktif `DB::select('SELECT 1')`. Pendekatan ini memastikan database engine benar-benar merespons query, bukan sekadar memegang koneksi PDO pasif.
- **Pemeriksaan Cache**: Melakukan operasi tulis `Cache::put()`, baca `Cache::get()`, dan hapus `Cache::forget()` dengan kunci acak unik (`health_probe_*`). Hal ini membuktikan subsistem cache berfungsi penuh.
- **Kontrak HTTP**:
  - Semua layanan beroperasi $\rightarrow$ **HTTP 200 OK** (`status: "healthy"`).
  - Salah satu atau kedua layanan bermasalah $\rightarrow$ **HTTP 503 Service Unavailable** (`status: "unhealthy"`).

### 5.2. Hasil Pengujian Unit / Feature Test
Suite pengujian otomatis dibuat pada `backend/tests/Feature/HealthCheckTest.php`.

[MASUKKAN SCREENSHOT/OUTPUT php artisan test DI SINI]
*(Tampilkan hasil eksekusi `docker compose exec backend php artisan test` yang menunjukkan seluruh test lulus).*

---

## 6. Konfigurasi Docker Compose Healthcheck

### 6.1. Konfigurasi Service
Healthcheck didefinisikan pada `docker-compose.yml`:
- **Service `db`**: Menggunakan utility native `pg_isready` (interval: 5s, timeout: 5s, retries: 5, start_period: 10s).
- **Service `backend`**: Menggunakan `curl -fsS http://127.0.0.1:8000/health || exit 1` (interval: 10s, timeout: 5s, retries: 3, start_period: 15s). Flag `-fsS` memastikan curl gagal jika menerima kode status HTTP 503.
- **Service `frontend`**: Menggunakan `wget -q --spider http://127.0.0.1:80/ || exit 1` (interval: 10s, timeout: 5s, retries: 3, start_period: 5s) dan menunggu backend: `condition: service_healthy`.

---

## 7. Bukti Kondisi Healthy (Normal)

### 7.1. Status Container (`docker compose ps`)
[MASUKKAN SCREENSHOT/OUTPUT DI SINI]
*(Tunjukkan ketiga container berstatus `Up (healthy)`).*

### 7.2. Respons HTTP Endpoint `/health`
[MASUKKAN SCREENSHOT POSTMAN / CURL DI SINI]
*(Tunjukkan respons HTTP 200 OK dengan payload JSON status: "healthy" dan database: "up", cache: "up").*

---

## 8. Bukti Kondisi Database Down dan Backend Unhealthy

### 8.1. Langkah Simulasi
1. Menjalankan perintah penghentian database:
   ```bash
   docker compose stop db
   ```
2. Menunggu 10-15 detik hingga periode healthcheck backend mendeteksi kegagalan koneksi.

### 8.2. Status Container Saat Database Down
[MASUKKAN SCREENSHOT/OUTPUT docker compose ps DI SINI]
*(Tunjukkan service db Exited dan service backend berstatus `Up (unhealthy)`).*

### 8.3. Respons Endpoint `/health` Saat Database Down
[MASUKKAN SCREENSHOT POSTMAN / CURL DI SINI]
*(Tunjukkan respons HTTP 503 Service Unavailable dengan status: "unhealthy" dan database: "down").*

### 8.4. Structured Log Error Saat Database Down
[MASUKKAN SCREENSHOT/OUTPUT docker compose logs backend DI SINI]
*(Tunjukkan log ERROR terstruktur dengan action `database_health_check` dan reason `database_unavailable`).*

---

## 9. Bukti Pemulihan Database dan Backend Kembali Healthy

### 9.1. Langkah Pemulihan
1. Menyalakan kembali database:
   ```bash
   docker compose start db
   ```
2. Menunggu PostgreSQL sehat kembali dan backend memverifikasi koneksi pada interval berikutnya.

### 9.2. Status Container Pasca Pemulihan
[MASUKKAN SCREENSHOT/OUTPUT docker compose ps DI SINI]
*(Tunjukkan seluruh container kembali berstatus `Up (healthy)`).*

### 9.3. Respons Endpoint `/health` Pasca Pemulihan
[MASUKKAN SCREENSHOT POSTMAN / CURL DI SINI]
*(Tunjukkan respons `/health` kembali menghasilkan HTTP 200 OK).*

---

## 10. Konfigurasi Log Rotation (Pembatasan Ukuran Log)

### 10.1. Konfigurasi pada Docker Compose
Untuk menghindari penumpukan log yang dapat memenuhi media penyimpanan (*disk exhaustion*), diterapkan konfigurasi `json-file` logging driver dengan batas maksimal 10MB per file dan rotasi 3 file (maksimal 30MB per container):

```yaml
x-logging: &default-logging
  driver: "json-file"
  options:
    max-size: "10m"
    max-file: "3"

services:
  db:
    ...
    logging: *default-logging
  backend:
    ...
    logging: *default-logging
  frontend:
    ...
    logging: *default-logging
```

### 10.2. Verifikasi Konfigurasi
[MASUKKAN SCREENSHOT/OUTPUT docker compose config DI SINI]
*(Tunjukkan blok logging dengan driver json-file dan opsi max-size/max-file pada hasil render Compose).*

---

## 11. Kesimpulan
1. Praktikum Tugas 6 berhasil mengalihkan seluruh log runtime aplikasi dari file internal container ke standard output (`stdout`), memungkinkan pemantauan terpusat melalui runtime Docker.
2. Penerapan *structured logging* dengan context array pada format JSON/Monolog mempermudah analisis log mesin tanpa mengorbankan privasi data pengguna (*zero PII*).
3. Endpoint `/health` mandiri berbasis query aktif `SELECT 1` dan siklus cache memberikan informasi kesehatan sistem yang akurat dengan kode status HTTP 200/503 yang tepat.
4. Mekanisme healthcheck pada Docker Compose berhasil memantau kesiapan container secara dinamis serta mengonfirmasi transisi status `healthy` $\rightarrow$ `unhealthy` $\rightarrow$ `healthy` saat simulasi kegagalan database dilakukan.
5. Pembatasan log rotation berhasil membatasi kapasitas log Docker pada 10MB x 3 file per container.


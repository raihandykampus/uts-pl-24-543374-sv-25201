# Panduan Pengujian Mandiri — Tugas 6 Observabilitas & Health Check

Dokumen ini berisi panduan langkah demi langkah untuk melakukan pengujian manual menggunakan **Postman** dan **Terminal (Docker Compose)**, serta cara mengambil bukti screenshot untuk penyusunan laporan Tugas 6.

---

## 1. Persiapan Awal

Pastikan stack Docker Compose proyek sedang berjalan:
```bash
docker compose ps
```
Semua container (`uts_task_tracker_db`, `uts_task_tracker_backend`, `uts_task_tracker_frontend`) harus dalam status `Up (healthy)`.

---

## 2. Pengujian Menggunakan Postman

### 2.1. Cara Import Collection & Environment ke Postman
1. Buka aplikasi **Postman**.
2. Klik tombol **Import** di pojok kiri atas (atau tekan `Ctrl+O` / `Cmd+O`).
3. Pilih file dari direktori proyek:
   - Collection: [`docs/postman/Tugas-6-Logging-Healthcheck.postman_collection.json`](file:///Users/reds/Documents/Kuliah/semester%205/Evolusi%20dan%20konstruksi%20perangkat%20lunak/uts-pl-24-543374-sv-25201/docs/postman/Tugas-6-Logging-Healthcheck.postman_collection.json)
   - Environment (opsional): [`docs/postman/Tugas-6-Local.postman_environment.json`](file:///Users/reds/Documents/Kuliah/semester%205/Evolusi%20dan%20konstruksi%20perangkat%20lunak/uts-pl-24-543374-sv-25201/docs/postman/Tugas-6-Local.postman_environment.json)
4. Klik **Import**.

### 2.2. Mengisi Kredensial Pengguna
1. Buka collection **Tugas 6 - Logging & Healthcheck**.
2. Klik tab **Variables** pada Collection (atau Environment jika Anda menggunakannya).
3. Isi nilai pada kolom **Current Value**:
   - `email`: `test@example.com`
   - `password`: `password`
   *(Catatan: Kredensial default ini dibuat oleh DatabaseSeeder)*.
4. Klik **Save** (`Ctrl+S` / `Cmd+S`).

---

### 2.3. Urutan Eksekusi Request Postman

Jalankan request secara berurutan sesuai nomor:

#### Request 1: `1. Health Check (Public - GET /health)`
- **Tujuan**: Memastikan endpoint `/health` dapat diakses tanpa login dan mengembalikan status sehat.
- **Aksi**: Klik **Send**.
- **Hasil yang Diharapkan**:
  - Status: `200 OK`
  - Body Response:
    ```json
    {
      "status": "healthy",
      "timestamp": "...",
      "services": {
        "database": "up",
        "cache": "up"
      }
    }
    ```
  - Tab **Test Results**: `2/2` passed.
- **Dokumentasi**: Ambil tangkapan layar (screenshot) response dan test results untuk Bagian 7.2 Laporan.

#### Request 2: `2. Authentication Login (POST /api/login)`
- **Tujuan**: Mendapatkan Sanctum Bearer Token dan menyimpannya otomatis ke variable `token`.
- **Aksi**: Klik **Send**.
- **Hasil yang Diharapkan**:
  - Status: `200 OK`
  - Body Response memuat properti `token`.
  - Tab **Test Results**: `2/2` passed. Variable `token` otomatis terisi di collection.

#### Request 3: `3. Create Task - Valid (Trigger INFO Log)`
- **Tujuan**: Membuat task valid untuk membuktikan structured log level `INFO`.
- **Aksi**: Klik **Send**.
- **Hasil yang Diharapkan**:
  - Status: `201 Created`
  - Body Response memuat data task baru dengan `id`.
  - Tab **Test Results**: `2/2` passed.

#### Request 4: `4. Create Task - Invalid (Trigger WARNING Log)`
- **Tujuan**: Mengirim payload tanpa `title` dan dengan status tidak valid untuk memicu structured log level `WARNING`.
- **Aksi**: Klik **Send**.
- **Hasil yang Diharapkan**:
  - Status: `422 Unprocessable Entity`
  - Body Response memuat error validasi pada field `title` dan `status`.
  - Tab **Test Results**: `2/2` passed.

#### Request 5: `5. Legacy Health Check (Protected - GET /api/health)`
- **Tujuan**: Membuktikan route health lama yang dilindungi Sanctum tetap berfungsi normal (backward compatibility).
- **Aksi**: Klik **Send**.
- **Hasil yang Diharapkan**:
  - Status: `200 OK`
  - Body Response: `{"status":"ok","message":"UTS Task Tracker Backend is running","database":"connected"}`.
  - Tab **Test Results**: `2/2` passed.

---

## 3. Mengambil Bukti Log di Terminal (Docker Logs)

Setelah menjalankan Request 3 dan 4 di Postman, buka terminal Anda dan jalankan:

```bash
docker compose logs --tail=20 backend
```

**Hasil yang Harus Terlihat:**
```text
[YYYY-MM-DD HH:MM:SS] local.INFO: Task created successfully {"actor_type":"authenticated_user","action":"task_create","reason":"task_created_successfully","task_id":...}
[YYYY-MM-DD HH:MM:SS] local.WARNING: Task creation validation failed {"actor_type":"authenticated_user","action":"task_create_validation","reason":"validation_failed","failed_fields":["title","status"]}
```

- **Dokumentasi**: Ambil tangkapan layar terminal ini untuk Bagian 3.2 dan 4.2 Laporan.

---

## 4. Panduan Simulasi Database Down & Pemulihan (Manual)

Lakukan tahapan berikut secara terkontrol untuk membuktikan resiliensi sistem:

### Tahap 1: Verifikasi Kondisi Awal (Normal)
Di terminal, jalankan:
```bash
docker compose ps
curl -i http://localhost:8000/health
```
- Pastikan ketiga container berstatus `(healthy)` dan curl menghasilkan HTTP 200.
- **Dokumentasi**: Screenshot terminal untuk Bagian 7.1 Laporan.

### Tahap 2: Matikan Database
Di terminal, jalankan:
```bash
docker compose stop db
```
Tunggu sekitar **10-15 detik** agar siklus healthcheck backend berjalan (interval 10s).

Lalu jalankan pengecekan:
```bash
docker compose ps
curl -i http://localhost:8000/health
docker compose logs --tail=10 backend
```
- **Amati Perubahan**:
  1. `docker compose ps`: container `uts_task_tracker_backend` berubah status menjadi **`Up (unhealthy)`**.
  2. `curl`: mengembalikan **`HTTP/1.1 503 Service Unavailable`** dengan payload:
     ```json
     {
       "status": "unhealthy",
       "services": {
         "database": "down",
         "cache": "down"
       }
     }
     ```
  3. `docker compose logs`: mencatat log terstruktur level **`ERROR`**:
     ```text
     local.ERROR: Database health check failed: service unavailable {"actor_type":"system","action":"database_health_check","reason":"database_unavailable","service":"database"}
     ```
- **Dokumentasi**: Ambil screenshot terminal untuk Bagian 8.2, 8.3, dan 8.4 Laporan.

### Tahap 3: Pemulihan Database
Nyalakan kembali database:
```bash
docker compose start db
```
Tunggu sekitar **10-15 detik** hingga container database berstatus `healthy` dan backend kembali melakukan query `SELECT 1`.

Jalankan pengecekan kembali:
```bash
docker compose ps
curl -i http://localhost:8000/health
```
- **Amati Pemulihan**:
  1. `docker compose ps`: container `uts_task_tracker_backend` otomatis pulih menjadi **`Up (healthy)`**.
  2. `curl`: kembali merespons **`HTTP/1.1 200 OK`** (`status: "healthy"`).
- **Dokumentasi**: Ambil screenshot terminal untuk Bagian 9.2 dan 9.3 Laporan.

---

## 5. Mengambil Bukti Log Rotation & Test Suite

### Bukti Log Rotation (Docker Compose Config)
Jalankan:
```bash
docker compose config | grep -A 5 "logging:"
```
- **Dokumentasi**: Screenshot output terminal untuk Bagian 10.2 Laporan.

### Bukti Seluruh Automated Test Lulus
Jalankan:
```bash
docker compose exec backend php artisan test
```
- Output harus menunjukkan `Tests: 18 passed (86 assertions)`.
- **Dokumentasi**: Screenshot terminal untuk Bagian 5.2 Laporan.


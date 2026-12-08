# Rencana Implementasi (TDD Plan) — Tugas 8 Fitur Pin Task

## Aturan Pelaksanaan
- **Branch Aktif:** `feature/frutiger-aero-ui` (jangan menyentuh `main`).
- **Disiplin TDD:** Lima langkah terstruktur dengan **satu commit untuk setiap langkah**.

---

## Langkah 1 — Spesifikasi (1 Commit)
- **File:**
  - `docs/tugas-8/PRD.md`
  - `docs/tugas-8/erd.md`
  - `docs/tugas-8/openapi.yaml`
  - `docs/tugas-8/plan.md`
- **Commit:** `docs: add task pin feature specifications`
- **Kriteria PASS / FAIL:**
  - **PASS:** Keempat dokumen spesifikasi tersedia sebelum ada migration, test baru, maupun kode fitur; `PRD.md` memiliki tepat 4 section utama dan seluruh spesifikasi selaras.
  - **FAIL:** Terdapat migration, test, atau kode fitur yang sudah dibuat sebelum/bersamaan dengan commit ini.

## Langkah 2 — Penulisan Test dan Pembuktian RED (1 Commit)
- **File:**
  - `backend/tests/Feature/TaskPinTest.php`
- **Desain Test pada Tahap RED:**
  - Setup task **hanya** menggunakan `Task::factory()->create(['status' => 'pending'])` atau `'completed'` (hanya memakai kolom skema lama, tanpa mengakses atau mengisi kolom `is_pinned` sebelum migration tersedia).
  - **AC-1:** Membuat 2 task `pending` via factory, memanggil `PATCH /api/tasks/{id}/pin`, mengecek urutan `GET /api/tasks`, dan melepas pin via API.
  - **AC-2:** Membuat 4 task `pending` via factory, mencoba menyiapkan kondisi 3 task pinned melalui request `PATCH /api/tasks/{id}/pin`, menguji pin ulang task yang sudah pinned (idempoten `200`), penolakan task ke-4 (`422`), unpin salah satu (`200`), lalu pin task ke-4 (`200`). Pada tahap RED, request pin pertama berhenti dan gagal pada assertion HTTP (misal expected `200`, actual `404`/`405`) karena route belum tersedia; setelah implementasi Langkah 3, alur berlanjut penuh menguji kuota 3, penolakan ke-4, dan pemulihan slot pasca-unpin.
  - **AC-3:** Membuat 1 task `completed` dan 1 task `pending` via factory, menguji penolakan pin pada task `completed` (`422`), lalu menguji pin task `pending` dilanjutkan `PUT /api/tasks/{id}` ke `completed` dan memverifikasi `is_pinned` menjadi `false`.
  - **AC-4:** Menguji `PATCH /api/tasks/1/pin` tanpa autentikasi (`401`) dan `PATCH /api/tasks/99999/pin` terautentikasi (`404` dengan JSON `{"message": "Task not found"}`).
- **Commit:** `test(tasks): add feature tests for Pin Task acceptance criteria (RED)`
- **Eksekusi Bukti RED:** Jalankan `docker compose exec backend php artisan test`.
- **Kriteria PASS / FAIL (Tahap RED):**
  - **PASS:**
    1. Commit ini hanya berisi `TaskPinTest.php` (tanpa migration maupun kode produksi).
    2. Test yang membutuhkan perilaku baru gagal sebelum implementasi (berhenti secara bersih pada assertion HTTP terhadap response/behavior yang belum tersedia, bukan error database/kolom hilang atau error setup).
    3. Seluruh test lama (`23` tests) tetap lulus.
    *(Catatan: Tidak disyaratkan seluruh test baru harus gagal apabila ada kasus seperti proteksi autentikasi lama yang sudah berjalan oleh middleware sebelumnya).*
  - **FAIL:** Ada migration/kode produksi dalam commit ini, test error karena mengakses kolom `is_pinned` yang belum ada, seluruh test perilaku baru sudah lulus sebelum implementasi, atau test lama mengalami kegagalan.

## Langkah 3 — Implementasi Backend dan Pembuktian GREEN (1 Commit)
- **File:**
  - `backend/database/migrations/<timestamp>_add_is_pinned_to_tasks_table.php`
  - `backend/app/Models/Task.php`
  - `backend/app/Http/Controllers/Api/TaskController.php`
  - `backend/routes/api.php`
- **Aktivitas:**
  1. Membuat migrasi `is_pinned BOOLEAN NOT NULL DEFAULT false` pada `tasks`.
  2. Menambahkan `'is_pinned'` pada `$fillable` dan `'is_pinned' => 'boolean'` pada `casts()` di `Task.php`.
  3. Memperbarui `TaskController::index()` untuk mengurutkan `orderBy('is_pinned', 'desc')->orderBy('created_at', 'desc')`.
  4. Menambahkan `TaskController::pin()` pada `PATCH /api/tasks/{id}/pin` di grup `auth:sanctum` dengan `DB::transaction` (mengambil `pg_advisory_xact_lock` pada `pgsql` sebelum membaca ulang task dan menghitung kuota), respons `404` (`{"message": "Task not found"}`), idempotensi jika task sudah pinned, query kuota `where('status', 'pending')->where('is_pinned', true)->count()`, serta `ValidationException::withMessages` (`422`) untuk kuota 3 pin dan task `completed`.
  5. Memperbarui `TaskController::update()` agar berjalan dalam `DB::transaction` dengan advisory lock yang sama sebelum membaca ulang task saat mengubah status dan otomatis mengatur `is_pinned = false` ketika `status` menjadi `completed`.
  6. Menjalankan `docker compose exec backend php artisan test` **tanpa mengubah atau melonggarkan `TaskPinTest.php`**.
- **Commit:** `feat(tasks): implement Pin Task migration, API endpoint, and business rules (GREEN)`
- **Kriteria PASS / FAIL:**
  - **PASS:** Seluruh test lama (`23` tests) dan seluruh test baru di `TaskPinTest.php` lulus (`GREEN`) tanpa mengubah atau melonggarkan satu pun test dari Langkah 2.
  - **FAIL:** Ada test yang masih gagal, atau `TaskPinTest.php` diubah/dilonggarkan agar implementasi lulus.

## Langkah 4 — Integrasi Frontend (1 Commit)
- **File:**
  - `frontend/src/api.js`
  - `frontend/src/App.vue`
  - `frontend/src/style.css`
- **Aktivitas:**
  1. Menambah `pinTask(id, isPinned)` pada `frontend/src/api.js` ke `PATCH /api/tasks/${id}/pin`.
  2. Menambah tombol Pin/Unpin, badge `📌 Disematkan`, refresh daftar setelah pin/unpin/toggle status, serta menampilkan pesan error `422` dari backend pada toast di `frontend/src/App.vue` dan styling di `frontend/src/style.css`.
  3. Menjalankan migrasi database container (`docker compose exec backend php artisan migrate`), membangun frontend (`docker compose up -d --build frontend`), dan menguji alur Pin/Unpin end-to-end di browser tanpa merusak CRUD lama, Pomodoro Timer, maupun monitoring Tugas 7.
- **Commit:** `feat(ui): integrate Pin Task toggle, badge, and validation handling in frontend`
- **Kriteria PASS / FAIL:**
  - **PASS:** Frontend build (`npm run build`) dan container `frontend` berjalan sehat; migrasi PostgreSQL berhasil tanpa kehilangan data; UI menampilkan task pinned di atas, menampilkan error `422` saat kuota 3 penuh, dan melepas pin otomatis saat task diselesaikan; seluruh automated test backend tetap lulus.
  - **FAIL:** Frontend gagal build, migrasi belum dijalankan di container, atau fitur lama/monitoring terganggu.

## Langkah 5 — Dokumentasi dan Verifikasi Akhir (1 Commit)
- **File:**
  - `docs/report/Panduan-Pengujian-Tugas-8.md`
  - `docs/report/Tugas-8-Laporan-Template.md`
- **Aktivitas:** Menyusun panduan pengujian manual serta template laporan Tugas 8 yang merekam riwayat 5 commit TDD pada `feature/frutiger-aero-ui`, bukti terminal **RED → GREEN**, dan daftar screenshot uji coba di Docker Compose.
- **Commit:** `docs(tugas-8): add verification guide and report template`
- **Kriteria PASS / FAIL:**
  - **PASS:** Kedua dokumen konsisten dengan riwayat 5 commit di Git, bebas dari screenshot/output palsu, dan seluruh automated test Laravel lulus setelah semua langkah selesai.
  - **FAIL:** Urutan commit tidak cocok dengan `plan.md`, atau working tree belum bersih setelah checkpoint akhir.

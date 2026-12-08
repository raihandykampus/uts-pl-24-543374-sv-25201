# PRD — Fitur Pin Task (UTS Task Tracker)

## 1. Problem
Pada UTS Task Tracker saat ini, `GET /api/tasks` mengurutkan seluruh task hanya berdasarkan `created_at DESC`. Ketika jumlah task bertambah, task aktif yang penting namun dibuat lebih lama akan terdorong ke bawah daftar sehingga menyulitkan pemantauan dan pemilihan task untuk sesi fokus Pomodoro.

Aplikasi membutuhkan mekanisme **Pin Task** agar pengguna dapat menyematkan task penting ke posisi paling atas daftar, dengan **kuota maksimal tiga task `pending` yang di-pin secara global**. Karena tabel `tasks` tidak memiliki `user_id`, seluruh task berada dalam **daftar bersama (*shared task list*)**, sehingga kuota maksimal tiga task `pending` yang di-pin berlaku secara global di seluruh tabel `tasks`.

## 2. Users
- **Pengguna Terautentikasi (`auth:sanctum`):** Pengguna yang telah login ke UTS Task Tracker (mahasiswa/pengembang). Setiap pengguna terautentikasi dapat melihat, menyematkan (*pin*), dan melepas sematan (*unpin*) task pada daftar bersama tersebut untuk menandai prioritas kerja utama.

## 3. Out of scope
- Kepemilikan task per pengguna (`user_id`) maupun kuota pin per pengguna.
- Pembuatan tabel baru atau relasi foreign key baru.
- Pengaturan urutan manual (*drag-and-drop*) antar sesama task yang di-pin.
- Perubahan logika `PomodoroTimer.vue` atau endpoint observabilitas (`/health`, `/api/health`, `/metrics`).

## 4. Acceptance criteria

### AC-1: Pin, Unpin, dan Pengurutan Daftar
- **Kondisi Awal:** Pengguna terautentikasi. Terdapat Task A (dibuat lebih lama) dan Task B (dibuat lebih baru), keduanya berstatus `pending` dan belum di-pin.
- **Tindakan:** Pengguna mengirim `PATCH /api/tasks/{id_task_A}/pin` dengan `{"is_pinned": true}`, memanggil `GET /api/tasks`, lalu mengirim `PATCH /api/tasks/{id_task_A}/pin` dengan `{"is_pinned": false}`.
- **Hasil:** Request pin mengembalikan `200` dengan `data.is_pinned === true`; `GET /api/tasks` menampilkan Task A sebelum Task B; dan request unpin mengembalikan `200` dengan `data.is_pinned === false` dan tersimpan di database.

### AC-2: Kuota Maksimal Tiga Task `pending` Pinned Secara Global
- **Kondisi Awal:** Pengguna terautentikasi. Terdapat 4 task berstatus `pending` pada daftar bersama.
- **Tindakan:** Pengguna mem-pin Task 1–3 melalui API, mengirim `PATCH /api/tasks/{id_task_1}/pin` (`{"is_pinned": true}`) ulang pada task yang sudah pinned, mengirim `PATCH /api/tasks/{id_task_4}/pin` (`{"is_pinned": true}`), melepas pin Task 1 (`{"is_pinned": false}`), lalu mengirim ulang `PATCH /api/tasks/{id_task_4}/pin` (`{"is_pinned": true}`).
- **Hasil:** Pin ulang terhadap Task 1 yang sudah pinned bersifat **idempoten** (mengembalikan `200` dan tidak dihitung sebagai pin baru). Upaya mem-pin Task 4 saat kuota maksimal tiga task `pending` yang di-pin secara global sudah penuh ditolak dengan `422` (`errors.is_pinned`). Setelah Task 1 di-unpin (`200`), pin terhadap Task 4 berhasil (`200`, `data.is_pinned === true`).

### AC-3: Task `completed` Tidak Dapat Di-pin dan Auto-Unpin Saat Diselesaikan
- **Kondisi Awal:** Pengguna terautentikasi. Terdapat Task X berstatus `completed` dan Task Y berstatus `pending`.
- **Tindakan:** Pengguna mem-pin Task X (`PATCH /api/tasks/{id_task_X}/pin`, `{"is_pinned": true}`), lalu mem-pin Task Y dan mengubah status Task Y menjadi `completed` melalui `PUT /api/tasks/{id_task_Y}` (`{"status": "completed"}`).
- **Hasil:** Pin terhadap Task X ditolak dengan `422` (`errors.is_pinned`). Perubahan status Task Y menjadi `completed` berhasil (`200`) dan `data.is_pinned` pada Task Y otomatis menjadi `false` di respons dan database.

### AC-4: Autentikasi dan Penanganan Task Tidak Ditemukan
- **Kondisi Awal:** Request tanpa Bearer token dan request terautentikasi ke ID task `99999` yang tidak ada.
- **Tindakan:** Mengirim `PATCH /api/tasks/1/pin` (`{"is_pinned": true}`) tanpa autentikasi, serta mengirim `PATCH /api/tasks/99999/pin` (`{"is_pinned": true}`) dengan autentikasi valid.
- **Hasil:** Request tanpa autentikasi mengembalikan `401` (`{"message": "Unauthenticated."}`), sedangkan ID task yang tidak ditemukan mengembalikan `404` (`{"message": "Task not found"}`).

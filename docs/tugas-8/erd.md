# ERD & Desain Skema Database — Fitur Pin Task

## 1. Gambaran Umum Perubahan Skema
Fitur **Pin Task** menambahkan satu kolom boolean pada tabel `tasks` yang sudah ada. Tidak ada penambahan tabel baru maupun relasi foreign key (`user_id`), karena seluruh pengguna terautentikasi mengelola daftar task bersama.

## 2. Diagram Entitas (Mermaid)

```mermaid
erDiagram
    TASKS {
        bigint id PK
        string title
        text description
        string status "default: pending (pending | completed)"
        date due_date
        boolean is_pinned "NOT NULL DEFAULT false"
        timestamp created_at
        timestamp updated_at
    }
```

*Catatan: Entitas `users` tidak digambarkan memiliki relasi dengan `tasks` karena secara aktual tabel `tasks` tidak memiliki kolom foreign key `user_id`.*

## 3. Spesifikasi Kolom Baru
- **Migrasi:** `add_is_pinned_to_tasks_table`
- **Definisi Kolom:** `is_pinned BOOLEAN NOT NULL DEFAULT false`
- **Model (`backend/app/Models/Task.php`):** Menambahkan `'is_pinned'` ke `$fillable` dan `'is_pinned' => 'boolean'` ke `casts()`.
- **Pengurutan Query (`TaskController::index()`):** `orderBy('is_pinned', 'desc')->orderBy('created_at', 'desc')`.

## 4. Evaluasi Teknis Kuota Maksimal 3 Pin, Konsistensi Update, & Keterbatasan Pengujian
1. **Penegakan oleh Logika Aplikasi & Query Kuota yang Tepat:**
   - Constraint SQL standar (`NOT NULL`, `DEFAULT`, `CHECK` per baris, `UNIQUE`) tidak dapat membatasi jumlah baris maksimal sebanyak 3 secara portabel di PostgreSQL maupun SQLite. Oleh karena itu, aturan kuota ditegakkan oleh logika aplikasi di `TaskController` di dalam `DB::transaction(...)`.
   - Query penghitungan kuota aktif hanya menghitung task `pending` yang sedang pinned:
     ```php
     $pinnedCount = Task::where('status', 'pending')
         ->where('is_pinned', true)
         ->count();
     ```
   - Sebelum memeriksa `$pinnedCount >= 3`, controller mengecek apakah aksi benar-benar menambah pin baru (`$isPinned && ! $task->is_pinned`). Dengan demikian, **mengirim ulang `is_pinned: true` pada task yang sudah pinned tidak dihitung sebagai pin baru** (bersifat idempoten dan tetap berhasil `200 OK`).

2. **Urutan Lock-Lalu-Baca pada `pin()` dan `update()` (PostgreSQL):**
   - Seluruh operasi yang mengubah atau bergantung pada nilai `is_pinned`—baik `TaskController::pin()` maupun `TaskController::update()` (khususnya saat mengubah status task menjadi `completed`)—wajib berjalan di dalam `DB::transaction(...)` dengan urutan berikut:
     1. **Ambil lock terlebih dahulu** di awal transaksi menggunakan key yang sama (`self::PIN_LOCK_KEY`) saat driver adalah `pgsql`:
        ```php
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::PIN_LOCK_KEY]);
        }
        ```
     2. **Setelah lock diperoleh, baru baca ulang data task target (`Task::find($id)`) dan hitung ulang kuota `$pinnedCount`**, lalu jalankan validasi dan pembaruan (`is_pinned` / `status`).
   - Mengambil advisory lock **sebelum** membaca ulang task dan menghitung kuota sangat penting pada mode isolasi `READ COMMITTED` PostgreSQL: transaksi kedua dipaksa menunggu transaksi pertama selesai commit sebelum membaca state `task` (`status`, `is_pinned`) dan kuota terkini, sehingga tidak membaca snapshot usang (*stale read*) maupun meloloskan pin ke-4 atau task `completed` yang masih pinned. Lock otomatis dilepas saat transaksi selesai.

3. **Keterbatasan SQLite Testing & Constraint Database:**
   - Automated test Laravel memakai SQLite `:memory:` (`backend/phpunit.xml`), yang tidak mendukung `pg_advisory_xact_lock`, sehingga pemanggilan advisory lock dilewati ketika driver bukan `pgsql`.
   - Oleh karena itu, **automated test SQLite hanya memverifikasi logika fungsional validasi, kuota, dan auto-unpin, dan tidak membuktikan keamanan konkurensi PostgreSQL**.
   - Perubahan data langsung di tabel `tasks` melalui SQL manual di luar API Laravel tidak dibatasi oleh constraint database.

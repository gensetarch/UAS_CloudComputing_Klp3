# Aplikasi Daftar Tugas (To-Do List) Berbasis Web dengan Docker Compose

Proyek kelompok mata kuliah Pengembangan Aplikasi Berbasis Container, Kelas PTIK A, Kelompok 3.

Mahasiswa sering lupa tugas dan tenggat karena catatan tersebar di chat, buku, dan catatan ponsel. Aplikasi ini menyediakan satu halaman web untuk mencatat tugas, memantau tenggat, dan menandai tugas yang sudah selesai. Seluruh sistem dijalankan dengan satu perintah memakai Docker Compose.

## Anggota Kelompok

| Nama | NIM | Peran |
|---|---|---|
| Arini | 240209500007 | Aplikasi dan database |
| Indah Amaliah | 240209500021 | Deployment (Dockerfile, Compose, `.env`) |
| Andi Nurhalisa Dwiani | 240209500080 | Pengujian |
| Nadine Patulak | 240209501085 | Dokumentasi |

## Fitur

| No | Fitur | Keterangan |
|---|---|---|
| F1 | Tambah tugas | Judul, deskripsi (opsional), tenggat, dan lampiran (opsional). Input divalidasi sebelum disimpan. |
| F2 | Lihat daftar tugas | Diurutkan dari tenggat terdekat, lengkap dengan status. Tugas yang lewat tenggat diberi label **Terlambat**, yang jatuh tempo hari ini diberi label **Hari ini**. |
| F3 | Tandai selesai / belum | Status tugas dapat dibolak-balik. |
| F4 | Hapus tugas | Menghapus tugas beserta lampirannya. |
| Tambahan | Lampiran file | Unggah pdf, png, jpg, jpeg, docx, atau txt (maksimal 5 MB) ke object storage. Link unduhan berlaku 15 menit. |
| Tambahan | Ringkasan progres | Total tugas, belum selesai, selesai, dan progress bar. |

Versi awal tidak memakai login (satu peran pengguna: mahasiswa).

## Arsitektur

Sistem terdiri dari tiga layanan dalam jaringan Compose `todo_net`.

```mermaid
flowchart LR
    U["Pengguna<br/>(Browser)"]
    subgraph H["Host Docker: Windows + Docker Desktop"]
        subgraph N["Jaringan Compose: todo_net"]
            W["web<br/>php:8.2-apache<br/>:80"]
            D["db<br/>mysql:8.0<br/>:3306"]
            S["storage<br/>SeaweedFS (S3)<br/>:8333, :8888"]
        end
        V1[("volume<br/>todo_db_data")]
        V2[("volume<br/>storage_data")]
    end
    U -- "HTTP 8080:80" --> W
    U -. "unduh lampiran 8333" .-> S
    W -- "TCP 3306 (DB_HOST=db)" --> D
    W -- "S3 API (S3_ENDPOINT)" --> S
    D --- V1
    S --- V2
```

| Layanan | Image | Fungsi | Port di host |
|---|---|---|---|
| `web` | `php:8.2-apache` (build dari `web/Dockerfile`) | Menampilkan form dan daftar, memvalidasi input, menjalankan query, mengunggah lampiran | 8080 |
| `db` | `mysql:8.0` | Menyimpan tabel `tugas`. Tidak dipublikasikan ke host. | tidak ada |
| `storage` | `chrislusf/seaweedfs` | Object storage kompatibel S3 untuk lampiran | 8333 (API S3), 8888 (filer) |

Volume `todo_db_data` (data MySQL) dan `storage_data` (file lampiran) menjaga data tetap ada saat container dibuat ulang.

## Struktur Folder

```
aplikasi-daftar-tugas-todo-list/
├── .env                  # kredensial (jangan di-commit; gunakan .env.example)
├── docker-compose.yml    # definisi 3 layanan, jaringan, dan volume
├── db/
│   └── init.sql          # skema tabel tugas (jalan otomatis di volume kosong)
└── web/
    ├── Dockerfile
    └── src/
        ├── composer.json # dependensi: aws/aws-sdk-php
        └── index.php     # seluruh logika dan tampilan aplikasi
```

## Prasyarat

- Windows 10/11 dengan Docker Desktop (sudah termasuk Docker Engine 24.x+ dan Docker Compose v2)
- Port 8080, 8333, dan 8888 di host dalam keadaan bebas

Periksa dengan:

```powershell
docker version
docker compose version
```

## Cara Menjalankan

1. Salin berkas contoh konfigurasi, lalu sesuaikan isinya bila perlu:

   ```powershell
   copy .env.example .env
   ```

2. Bangun dan jalankan seluruh layanan:

   ```powershell
   docker compose up -d --build
   ```

3. Pastikan semua layanan berstatus `Up` (database harus `healthy`):

   ```powershell
   docker compose ps
   ```

4. Buka **http://localhost:8080** di browser.

Menghentikan aplikasi:

```powershell
docker compose down        # data tetap tersimpan di volume
docker compose down -v     # HAPUS semua data (database dan lampiran)
```

## Skema Database

Tabel `tugas`:

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | INT, auto increment, PK | ID tugas |
| `judul` | VARCHAR(150), wajib | Judul tugas |
| `deskripsi` | TEXT | Catatan tambahan |
| `tenggat` | DATE, wajib | Tanggal tenggat |
| `status` | ENUM('belum','selesai'), default `belum` | Status tugas |
| `lampiran` | VARCHAR(255), boleh kosong | Nama kunci file di object storage |
| `created_at` | TIMESTAMP | Waktu dibuat |
| `updated_at` | TIMESTAMP | Waktu terakhir diubah |

## Alur Transaksi: Tambah Tugas

1. Mahasiswa membuka `http://localhost:8080` dan mengisi form.
2. Browser mengirim HTTP POST ke port 8080 host, lalu Docker meneruskannya ke port 80 container `web`.
3. PHP memvalidasi input: judul tidak kosong, tenggat berformat tanggal yang valid, dan (jika ada) lampiran sesuai ukuran dan tipe.
4. Jika ada lampiran, PHP mengunggahnya ke `storage` lewat API S3 dengan nama acak yang unik.
5. PHP menyambung ke `db:3306` (nama `db` diterjemahkan oleh DNS internal Docker) dan menjalankan `INSERT` dengan prepared statement.
6. MySQL menulis data ke `/var/lib/mysql` pada volume `todo_db_data`.
7. Aplikasi mengalihkan (redirect) ke halaman utama, dan `SELECT ... ORDER BY tenggat` menampilkan tugas baru.

## Pengujian

| ID | Skenario | Langkah singkat | Hasil yang diharapkan |
|---|---|---|---|
| U1 | Tambah tugas valid (F1) | Isi judul dan tenggat, kirim | Tugas tersimpan dan muncul di daftar |
| U2 | Validasi input (F1) | Kirim dengan judul kosong atau tanggal tidak valid | Ditolak dengan pesan kesalahan, tidak ada data baru |
| U3 | Lihat daftar (F2) | Buka halaman utama | Tugas terurut berdasarkan tenggat |
| U4 | Tandai selesai (F3) | Tandai selesai, lalu kembalikan ke belum | Status berubah dan tersimpan |
| U5 | Hapus tugas (F4) | Hapus satu tugas | Tugas hilang dari daftar dan tabel |
| U6 | Koneksi antar service | `docker compose exec web getent hosts db` | Nama `db` terselesaikan ke IP container |
| U7 | Persistensi data | Catat isi daftar, `docker compose down`, `docker compose up -d`, buka daftar | Data sama seperti sebelumnya |
| U8 | Lampiran | Tambah tugas dengan lampiran valid, lalu coba file `.exe` atau lebih dari 5 MB | File valid bisa dibuka lewat link. File tidak valid ditolak dengan pesan. |

Panduan langkah demi langkah ada di [DEMO.md](DEMO.md). Hasil uji (lulus/gagal), tangkapan layar, dan keluaran perintah dilampirkan pada laporan akhir.

## Pemecahan Masalah

| Masalah | Penyebab dan solusi |
|---|---|
| Port 8080 sudah dipakai | Cek dengan `netstat -ano \| findstr :8080`. Ganti pemetaan menjadi `8081:80` di `docker-compose.yml`, lalu buka `http://localhost:8081`. |
| Web gagal terhubung ke database | Pastikan `DB_HOST=db` (bukan `localhost`). Periksa `docker compose logs db`. |
| Tabel `tugas` tidak terbentuk | `init.sql` hanya berjalan pada volume yang masih kosong. Untuk mengulang dari awal: `docker compose down -v`, lalu `docker compose up -d`. |
| Data hilang setelah container dibuat ulang | Jangan gunakan opsi `-v` pada `docker compose down` saat menguji persistensi. |
| Lampiran gagal diunggah atau link tidak terbuka | Pastikan layanan `storage` berstatus `Up` dan port 8333 bebas. Periksa `docker compose logs storage`. |

## Catatan Keamanan

Proyek ini ditujukan untuk pembelajaran. Sebelum dipakai di luar lingkungan lokal:

- Ganti semua kata sandi di `.env`, dan jangan meng-commit `.env` ke repositori.
- Tambahkan sistem login (saat ini siapa pun yang membuka aplikasi dapat mengubah semua tugas).
- Kunci versi image `chrislusf/seaweedfs` (saat ini memakai tag `latest`).

## Catatan Kontribusi

Riwayat kontribusi diambil dari git log:

```powershell
git shortlog -sn --no-merges
git log --pretty=format:"%h | %an | %ad | %s" --date=short
```

| Anggota | Area pekerjaan | Jumlah commit | Contoh commit |
|---|---|---|---|
| Arini | `web/src/`, `db/init.sql` | _isi dari git log_ | _isi_ |
| Indah Amaliah | `Dockerfile`, `docker-compose.yml`, `.env.example` | _isi dari git log_ | _isi_ |
| Andi Nurhalisa Dwiani | tabel uji, bukti pengujian | _isi dari git log_ | _isi_ |
| Nadine Patulak | `README.md`, `DEMO.md`, diagram | _isi dari git log_ | _isi_ |

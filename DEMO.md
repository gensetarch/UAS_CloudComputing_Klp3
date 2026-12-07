# Skrip Demo: Aplikasi Daftar Tugas (To-Do List)

Perkiraan durasi: 8 sampai 10 menit. Semua perintah dijalankan di PowerShell pada folder proyek.

## Persiapan sebelum demo (lakukan 15 menit sebelumnya)

- [ ] Docker Desktop sudah berjalan
- [ ] Port 8080, 8333, dan 8888 bebas
- [ ] Mulai dari kondisi bersih: `docker compose down -v`
- [ ] Siapkan 2 file contoh: `contoh.pdf` (kecil) dan `besar.pdf` (lebih dari 5 MB) atau `virus.exe`
- [ ] Buka terminal dan browser berdampingan; perbesar font terminal

## Skenario demo

### 1. Pengantar (1 menit)
**Ucapkan:** masalah mahasiswa yang lupa tugas dan tenggat, lalu tampilkan diagram arsitektur dari README (3 layanan: web, db, storage).

### 2. Menjalankan stack (1 menit)
```powershell
docker compose up -d --build
docker compose ps
```
**Tunjukkan:** `web`, `db` (healthy), dan `storage` berstatus `Up`. Jelaskan bahwa `web` menunggu `db` sehat (`depends_on` + `healthcheck`).

### 3. Membuka aplikasi (30 detik)
Buka **http://localhost:8080**. Tunjukkan tampilan kosong ("Belum ada tugas") dan ringkasan 0%.

### 4. U1 dan U2: tambah tugas dan validasi (2 menit)
1. Tambah tugas: judul `Laporan Praktikum Docker`, tenggat besok. Tugas muncul.
2. Tambah tugas kedua dengan tenggat kemarin (muncul label **Terlambat**) dan ketiga dengan tenggat hari ini (label **Hari ini**).
3. Uji validasi: kosongkan judul. Jika browser menahan lewat `required`, jelaskan bahwa PHP tetap memvalidasi di sisi server.
4. Tunjukkan daftar terurut dari tenggat terdekat (U3).

### 5. U8: lampiran (1 menit)
1. Tambah tugas dengan `contoh.pdf`, lalu klik link **Lampiran** (terbuka di tab baru).
2. Coba unggah `besar.pdf` atau `virus.exe`. Pesan penolakan muncul.

### 6. U4 dan U5: status dan hapus (1 menit)
1. Klik **✓ Selesai** pada satu tugas. Statusnya berubah, judul tercoret, progress bar naik. Klik **↩ Batal** untuk mengembalikan (U4).
2. Klik **🗑 Hapus**, konfirmasi dialog. Tugas hilang dari daftar (U5).

### 7. Bukti data di database (1 menit)
```powershell
docker compose exec db mysql -u todo_user -prahasia123 todo_db -e "SELECT id, judul, tenggat, status FROM tugas;"
```
**Tunjukkan:** isi tabel sama dengan yang tampil di browser.

### 8. U6: koneksi antar layanan (30 detik)
```powershell
docker compose exec web getent hosts db
```
**Jelaskan:** nama `db` diterjemahkan oleh DNS internal Docker ke IP container `db`. Port 3306 tidak dibuka ke host.

### 9. U7: persistensi data (1,5 menit)
```powershell
docker compose down
docker compose up -d
```
Muat ulang `http://localhost:8080`. **Tunjukkan:** data (dan lampiran) masih ada karena volume `todo_db_data` dan `storage_data` tidak dihapus.

> Jangan memakai `down -v` pada langkah ini, karena akan menghapus data.

### 10. Penutup (30 detik)
Ringkas: satu perintah `docker compose up -d` menjalankan seluruh sistem, data aman di volume, dan semua skenario uji U1 sampai U8 lulus.

## Rencana cadangan

| Masalah saat demo | Tindakan cepat |
|---|---|
| Port 8080 terpakai | Ubah ke `8081:80`, jalankan `docker compose up -d`, buka `localhost:8081` |
| Web error koneksi DB | Tunggu 10 sampai 20 detik (MySQL masih inisialisasi), lalu `docker compose logs db` |
| Tabel kosong/tidak ada | `docker compose down -v` lalu `docker compose up -d` (init.sql berjalan ulang) |
| Link lampiran tidak terbuka | Cek `docker compose ps` untuk `storage`; pastikan port 8333 bebas |
| Internet lambat saat build | Siapkan lebih dulu dengan `docker compose build` sebelum demo |

## Pembagian peran saat demo (saran)

| Bagian | Pembicara |
|---|---|
| Pengantar dan arsitektur | Nadine Patulak |
| Aplikasi dan fitur (langkah 3 sampai 6) | Arini |
| Compose, volume, jaringan (langkah 2, 8, 9) | Indah Amaliah |
| Hasil pengujian dan bukti (langkah 7 dan tabel U1 sampai U8) | Andi Nurhalisa Dwiani |

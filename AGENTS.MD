# AGENTS.md — Panduan AI Coding untuk Project Vending Machine

Dokumen ini adalah aturan kerja utama untuk ChatGPT, Codex, atau coding agent lain saat membantu repository **Sistem Perangkat Lunak Mesin Makanan Panas Otomatis**.

## 1. Tujuan project

Membangun backend dan perangkat lunak pendukung mesin vending makanan panas berbasis IoT. Backend mengelola katalog, stok/slot mesin, pesanan yang perlu diproses, status mesin, serta komunikasi dengan simulator/perangkat melalui MQTT.

## 2. Stack dan struktur

- Backend: Laravel 12 dan PHP.
- Database: gunakan database yang sudah dikonfigurasi dalam repository. Jangan mengganti MySQL/PostgreSQL atau konfigurasi database tanpa permintaan eksplisit.
- API authentication: Laravel Sanctum sudah pernah dipasang pada project; verifikasi kondisi aktual di `composer.json`, `User.php`, migration, dan `bootstrap/app.php` sebelum mengubahnya.
- Frontend admin: Blade/Tailwind CSS/Vite sesuai implementasi yang sudah ada. Jangan memperkenalkan Livewire.
- Simulator: Python, Paho MQTT, dan Mosquitto.
- Integrasi perangkat: MQTT untuk telemetry, status, dan perintah dispensing.
- Docker: pertahankan dukungan Docker yang sudah tersedia/diminta dalam project. Jangan menghapusnya hanya demi mempermudah development lokal.

Ikuti struktur yang ditemukan di repository. Jangan membuat ulang struktur secara besar-besaran jika tidak diperlukan.

## 3. Batas scope

### Termasuk scope utama

- CRUD katalog produk dan pengaturan slot mesin sesuai desain yang sudah ada.
- Stok yang konsisten antara database, API, dan simulator/perangkat.
- Alur dispensing dan state machine.
- Endpoint status mesin dan dispensing.
- Simulator Python + MQTT, termasuk suhu, slot, status, dan event dispensing.
- Dashboard monitoring mesin untuk Admin, Teknisi, dan Operator.
- Authentication, authorization, validasi request, pengujian, dan dokumentasi API.

### Di luar scope implementasi utama

- Payment gateway atau implementasi proses pembayaran milik kelompok lain.
- Fitur AI nutrisi/analisis nutrisi yang menjadi bagian kelompok lain.
- Sistem frontend kiosk milik kelompok lain, selain kontrak API yang diperlukan untuk integrasi.

Backend boleh menerima/mengecek status pembayaran dari sistem eksternal melalui kontrak yang disepakati. Jangan membuat payment gateway sendiri atau menganggap pembayaran berhasil hanya karena kiosk mengirim request dispensing.

## 4. Aturan paling penting: database adalah sumber kebenaran stok

- Jangan menanam angka stok tetap (hard-coded) di Python, firmware, API response, maupun frontend.
- Backend/database adalah sumber kebenaran stok. Simulator membaca/menerima stok dari backend dan tidak boleh mengubah stok bisnis secara mandiri.
- Tentukan satu sumber stok operasional yang otoritatif. Jika stok fisik dikelola per slot, gunakan stok slot sebagai sumber utama; jangan menyimpan angka stok yang sama di beberapa tabel tanpa aturan sinkronisasi yang jelas.
- Setelah pembayaran terkonfirmasi sukses, backend memvalidasi pesanan dan ketersediaan stok, lalu mengurangi/memesan stok tepat satu kali dalam transaksi database sebelum memicu dispensing, sesuai alur transaksi project.
- Gunakan transaksi database, row lock bila relevan, dan mekanisme idempotensi agar callback pembayaran, permintaan, atau pesan MQTT yang terkirim ulang tidak mengurangi stok dua kali.
- Pesan MQTT bukan sumber kebenaran stok. Pesan MQTT adalah instruksi atau laporan perangkat.
- Simpan status proses dan korelasikan event berdasarkan `order_id`, `machine_id`, `slot_id`, dan/atau `command_id` yang konsisten.
- Jika dispensing gagal atau hasilnya tidak pasti, jangan otomatis menambah stok kembali tanpa bukti bahwa produk tidak keluar. Tandai kegagalan/rekonsiliasi dan ikuti kebijakan yang sudah disepakati.

## 5. State machine

Gunakan state machine eksplisit dan konsisten. Alur logis minimum:

`IDLE → VALIDATING → DISPENSING → DONE → IDLE`

Tambahkan state `FAILED` atau `ERROR` bila diperlukan dan sesuai model yang ada. Mesin memantau suhu secara berkelanjutan; jangan menambahkan state pemanasan pada setiap order karena pemanas diasumsikan bekerja terus-menerus. Suhu adalah telemetry/kondisi mesin, dengan validasi batas aman mengikuti konfigurasi yang ada.

Jangan menganggap perintah terkirim berarti produk sudah berhasil keluar. Bedakan status perintah, status mesin, dan hasil dispensing bila perangkat/simulator dapat melaporkannya.

## 6. Aturan sebelum mengedit kode

1. Baca file yang berkaitan sebelum mengubahnya; cek route, controller, model, migration, test, konfigurasi, dan dokumentasi terkait.
2. Jalankan `git status --short` (jika Git tersedia) agar perubahan pengguna tidak tertimpa.
3. Periksa pola yang sudah digunakan project dan gunakan pola tersebut.
4. Buat rencana singkat untuk perubahan lintas file atau perubahan skema.
5. Ubah sesedikit mungkin file untuk menyelesaikan kebutuhan.
6. Jangan menimpa atau menghapus `app/Models/Machine.php`, `docs/CODEX_INSPECTION.md`, atau dokumentasi penting tanpa membaca dan memahami isinya terlebih dahulu.
7. Jangan menghapus route, migration, seeder, middleware, test, atau konfigurasi yang sudah ada hanya karena tampak tidak dipakai.
8. Jangan menambahkan dependency baru, framework baru, atau service baru tanpa alasan jelas dan persetujuan.
9. Jangan menjalankan perintah destruktif terhadap database/data nyata. Jangan menjalankan `migrate:fresh`, `db:wipe`, atau reset sejenis kecuali diminta secara eksplisit dan dipastikan aman.
10. Jangan mengubah file `.env` atau memasukkan secret/token/password ke Git.
11. **Jangan pernah membuat `git commit` (maupun `git push`) tanpa perintah eksplisit dari pengguna.** Biarkan perubahan tetap di working tree sampai pengguna secara eksplisit meminta commit.

## 7. Aturan implementasi

- Validasi input di server; jangan hanya mengandalkan validasi frontend.
- Gunakan Form Request bila sesuai pola project, authorization/policy/middleware untuk akses, dan API Resource bila pola tersebut sudah dipakai.
- Gunakan transaksi database untuk perubahan stok dan status order yang harus atomik.
- Tangani error dengan respons HTTP yang sesuai dan pesan yang tidak membocorkan secret/stack trace.
- Gunakan konfigurasi/environment untuk host broker MQTT, port, credential, timeout, dan batas suhu; hindari hard-code secret.
- Validasi payload MQTT, JSON, identitas mesin, tipe data, dan nilai numerik sebelum memproses telemetry/event.
- Pisahkan tanggung jawab controller, service/action, model, dan client MQTT secara wajar. Jangan melakukan refactor besar hanya demi gaya.
- Jaga kompatibilitas API kelompok kiosk. Jika mengubah field/path/status, update spesifikasi dan beri catatan breaking change.
- Semua timestamp mengikuti standar dan timezone project. Simpan waktu dengan konsisten; jangan mencampur format tanpa aturan.

## 8. Testing dan verifikasi

Setelah perubahan, jalankan pemeriksaan relevan, misalnya:

- `php artisan route:list --path=api`
- `php artisan test`
- `php artisan migrate:status`
- `php artisan config:clear` hanya bila dibutuhkan untuk konfigurasi yang berubah
- Simulator: aktifkan virtual environment, lalu jalankan test/unit test atau script yang relevan.
- Uji alur sukses, stok kosong, pembayaran belum sukses, request duplikat, mesin offline, payload MQTT tidak valid, dan dispensing gagal.

Jangan menyatakan test lulus jika tidak benar-benar dijalankan. Bila environment tidak tersedia, sebutkan perintah yang belum dapat diverifikasi.

## 9. Cara bekerja untuk vibecoding

Untuk setiap task:

1. Pahami permintaan dan scope.
2. Inspeksi implementasi yang ada dan cari sumber kebenaran aktual.
3. Sebutkan asumsi atau ketidakpastian yang berdampak pada desain.
4. Usulkan perubahan minimal, lalu implementasikan.
5. Jalankan test/pemeriksaan yang sesuai.
6. Ringkas file yang diubah, keputusan penting, hasil test, dan langkah manual berikutnya.

Jangan mengarang isi file, hasil test, nama kolom, route, atau perilaku perangkat yang belum diverifikasi. Jika spesifikasi di dokumen berbeda dari kode aktual, laporkan perbedaannya terlebih dahulu; jangan melakukan migrasi besar diam-diam.

## 10. Prioritas keputusan

Jika ada konflik, ikuti urutan ini:

1. Instruksi terbaru pengguna yang eksplisit.
2. Implementasi dan test aktual di repository (setelah diperiksa), kecuali pengguna meminta perubahan.
3. Dokumen project yang disepakati.
4. Konvensi framework yang paling sederhana dan aman.

Tetap jaga batas scope dan hindari penggunaan Codex untuk pekerjaan yang bisa diselesaikan dengan perubahan kecil yang jelas.

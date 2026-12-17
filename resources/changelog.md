# Pembaruan aplikasi

Daftar ini dibaca admin di menu Admin → What's new. Satu entri per pembaruan yang terlihat oleh
pengguna, ditulis dengan bahasa sehari-hari. Format entri:

    ## 2026-12-03 10:00 Judul pembaruan
    Link: Buka Feed | /admin/feed-purchases
    - Satu poin.

Tanggal dan jam (WIB) menentukan apa yang masih baru bagi admin. Baris Link boleh dihilangkan.

## 2026-12-17 19:00 Warna hijau dan daftar anggota yang ringkas
Link: Buka Members | /admin/users
- Aplikasi sekarang bernuansa hijau kebun: tombol, tombol Action, dan latar belakang yang lembut.
- Halaman Members satu baris per anggota, dengan inisial berwarna. Label hanya muncul bila perlu: Admin, No shifts, Morning/Evening only, Away, dan No real email (anggota yang belum mengganti email).
- Tab Active / Inactive menggantikan filter. Ketuk baris untuk mengubah data anggota.

## 2026-12-17 11:00 Tombol Action, butuh pengganti, dan pilihan sesi
Link: Buka Schedule | /admin/schedule
- Menu bawah punya tombol bulat **Action** di tengah. Saat sesi anggota berjalan, tombol ini langsung membuka laporan; di luar itu menampilkan sesi berikutnya dan siapa yang bertugas hari ini.
- Anggota bisa menekan **Need a backup** (ikon tanda tanya) pada sesinya, atau mengisi **Away from / until** di Profile. Semua anggota diberi tahu lewat email dan aplikasi, dan Dashboard menampilkan kotak kuning dengan tombol **Cover** dan **Swap**.
- Di Profile (dan form anggota untuk admin) ada pilihan **Morning only / Evening only**. Berlaku saat jadwal bulan berikutnya dibuat, jumlah tugas tetap sama. Hari Away juga dilewati.
- Tugas **Memberi Makan dan Minum Ayam** wajib dan tampil paling atas. **Menyiram Tanaman** dan tugas baru **Cuci Tempat Pakan dan Minum Ayam** boleh dilewati (misalnya saat hujan).
- Halaman **Backups** yang error di server sudah diperbaiki.

## 2026-12-05 18:00 Jumlah telur otomatis 6
Link: Buka Settings | /admin/manage-settings
- Saat mencatat telur untuk keluarga (form Distribute eggs maupun ketuk nama di batch), jumlahnya sudah terisi 6. Tinggal ubah kalau berbeda.
- Angka 6 bisa diganti di Settings, bagian Eggs.

## 2026-12-05 17:00 Batch telur bisa diketuk untuk mengisi telur
Link: Buka Eggs | /admin/egg-distributions
- Di halaman Eggs, riwayat distribusi tidak lagi ditampilkan. Yang tampil: stok, daftar batch, dan koreksi stok.
- Admin cukup mengetuk nama anggota di batch yang berjalan untuk mengisi jumlah telur atau memilih Skip. Ketuk lagi untuk mengubah atau menghapus.
- Satu keluarga hanya bisa punya satu catatan per batch, jadi telur tidak tercatat dua kali. Tombol Distribute eggs tetap ada sebagai cadangan. Excel pindah ke atas halaman.

## 2026-12-05 14:00 Reports ringkas, lewati keluarga di telur, dan cadangan shift
Link: Buka Schedule | /admin/schedule
- Halaman Reports sekarang satu baris per laporan, jadi tidak perlu banyak scroll di HP. Ketuk baris untuk membuka laporan.
- Distribusi telur punya switch "Skip this family" untuk keluarga yang tidak menerima (misalnya di luar kota). Tersimpan 0 telur dan tampil "Skipped" di daftar batch, tanpa email.
- Di Schedule, anggota mana pun bisa menjadi cadangan (ikon tangan) untuk shift anggota lain yang berhalangan. Pemilik shift tetap tercatat, keduanya diberi tahu, dan admin bisa menunjuk cadangan.

## 2026-12-05 11:00 Email kedua untuk setiap anggota
Link: Buka Users | /admin/users
- Setiap anggota bisa mengisi email kedua (misalnya milik istri) di Profile, di jendela pengaturan akun, atau lewat form anggota oleh admin.
- Semua email (jadwal, pengingat, tukar jadwal, telur) dikirim ke kedua alamat. Email kedua tidak dipakai untuk masuk.
- Alamat sementara @kebunkomunal.com ditolak, dan tidak pernah dikirimi email.

## 2026-12-05 09:00 Tambah jadwal ke kalender
Link: Buka Schedule | /admin/schedule
- Semua anggota bisa memasukkan jadwal sebulan ke kalender HP dengan satu tombol, **Add to calendar**, di halaman Schedule.
- Hasilnya adalah salinan satu kali. Kalau ada tukar jadwal setelahnya, kalender tidak ikut berubah dan perlu diunduh ulang.
- Link yang sama ada di email jadwal bulanan.

## 2026-12-04 09:00 Daftar pembaruan untuk admin
Link: Buka What's new | /admin/whats-new
- Admin mendapat banner di Dashboard dan satu notifikasi lonceng setiap ada pembaruan aplikasi.
- Isi pembaruan dibaca di menu Admin → What's new. Setelah dibuka, banner hilang.

## 2026-12-03 12:00 Catatan pakan ayam
Link: Buka Feed | /admin/feed-purchases
- Admin mencatat pembelian pakan (tanggal, kg, harga, catatan), lalu menandai kapan mulai dipakai dan kapan habis.
- Aplikasi menghitung berapa hari pakan bertahan dan memperkirakan kapan pakan berikutnya habis.
- Semua anggota melihat berapa lama pakan bertahan. Jumlah kg, harga, biaya per hari, dan biaya per butir telur hanya terlihat oleh admin.
- Admin mendapat peringatan (banner dan notifikasi) saat pakan diperkirakan habis dalam 5 hari. Batasnya bisa diatur di Settings.

## 2026-12-02 09:00 Batch telur
Link: Buka Eggs | /admin/egg-distributions
- Pembagian telur sekarang dicatat per batch (Batch 8, Batch 9, dan seterusnya).
- Halaman Eggs menampilkan semua anggota, termasuk Pak Muflih, dengan tanda siapa yang sudah menerima telur di batch itu.
- Admin memulai batch baru dengan tombol Start new batch. Batch lama hanya menampilkan tanggal.

## 2026-12-01 21:30 Email dan notifikasi berbahasa Indonesia
- Semua email dan notifikasi ke anggota memakai Bahasa Indonesia yang akrab.
- Email pengingat tugas mengajak membaca Bismillah sebelum memberi pakan dan Alhamdulillah setelah selesai.
- Tombol dan menu di layar aplikasi masih berbahasa Inggris.

## 2026-12-01 13:00 Banner untuk melengkapi akun
- Anggota yang belum mengisi email asli dan kata sandi sendiri melihat banner "Set up your account" di Dashboard. Banner ini tetap ada sampai akun diatur.

## 2026-12-01 12:00 Tombol Remind dan email dummy
Link: Buka Schedule | /admin/schedule
- Siapa pun bisa mengingatkan petugas yang belum melapor lewat tombol lonceng di Schedule dan Dashboard. Satu sesi bisa diingatkan satu kali per jam.
- Anggota yang emailnya masih @kebunkomunal.com tidak dikirimi email, hanya notifikasi lonceng.

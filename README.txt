CAMPrent UAP - Panduan singkat

1. Ekstrak folder CampRent_UAP_Lengkap ke C:\xampp2\htdocs\CampRent_UAP\
2. Pastikan folder proyek berada di C:\xampp2\htdocs\CampRent_UAP\CampRent_UAP_Lengkap
   atau ubah nama folder CampRent_UAP_Lengkap menjadi camprent agar URL lama tetap sama.
3. Buka phpMyAdmin, import database.sql satu kali.
4. Buka config/config.php. Isi API key OmniRoute secara lokal. Model sudah diset ke bansos.v1.prodi.mi.
   Jangan kirim API key ke chat atau ikut mengumpulkannya.
5. Buka http://localhost/CampRent_UAP/CampRent_UAP_Lengkap/setup.php
6. Login admin: admin / admin123. Hapus setup.php setelah setup.
7. Endpoint API:
   GET  api/index.php/equipment
   POST api/index.php/equipment
   GET  api/index.php/rentals?phone=...
   POST api/index.php/rentals
   PATCH api/index.php/rentals/{id}/status
   POST api/index.php/ai-recommendation

Catatan:
- Pastikan Apache, MySQL, dan ekstensi PHP cURL aktif.
- AI hanya memberi rekomendasi untuk ditinjau admin; transaksi tetap dicatat manual.
- Stok diperiksa terhadap penyewaan aktif yang tanggalnya bertumpang tindih.
- Status batal/kembali tidak lagi mengurangi stok tersedia.
- Ganti password awal admin setelah login pertama.

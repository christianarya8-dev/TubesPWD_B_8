# Tubes PWD B_8 — CampusSpace
## Struktur Database

Database memiliki enam tabel:
- pengguna
- gedung
- ruangan
- fasilitas
- fasilitas_ruangan
- peminjaman

## Fitur
- Registrasi dan login
- Profil pengguna
- Daftar ruangan
- Pengajuan peminjaman
- Riwayat peminjaman
- Edit dan pembatalan peminjaman
- Pengelolaan ruangan oleh admin
- Persetujuan dan penolakan peminjaman

TubesPWD_B_8/
├── config/
│   ├── database.php             # Konfigurasi koneksi PDO ke MySQL
│   └── admin_guard.php          # Middleware pembatas akses khusus Admin
├── CSS/                         # File stylesheet terpisah untuk setiap halaman
├── database/
│   └── campusspace_siap_import.sql  # Skema & data awal database MySQL
├── images/                      # Aset gambar statis aplikasi
├── JS/
│   ├── auth.js                  # Validasi form & cek ketersediaan email real-time
│   ├── index.js                 # Interaksi antarmuka umum
│   ├── konfirmasi.js            # Dialog konfirmasi aksi (Approve, Reject, Logout) & filter tabel
│   └── ruangan.js               # Interaksi halaman daftar & manajemen ruangan
├── uploads/
│   └── profil/                  # Direktori penyimpanan foto profil pengguna
├── index.php                    # Halaman utama / pengalihan awal
├── login.php & login.xhtml      # Halaman masuk pengguna
├── register.php & register.xhtml# Halaman pendaftaran akun baru
├── cek_email.php                # Endpoint JSON pengecekan duplikasi email
├── dashboard.php & .xhtml       # Halaman utama setelah login
├── profil.php & profil.xhtml    # Pengelolaan profil, kata sandi, dan foto profil
├── daftar_ruangan.php & .xhtml  # Katalog ruangan kampus
├── tambah_ruangan.php & .xhtml  # Form tambah ruangan (Admin)
├── edit_ruangan.php & .xhtml    # Form ubah data ruangan (Admin)
├── hapus_ruangan.php            # Proses hapus ruangan (Admin)
├── pinjam_ruangan.php & .xhtml  # Form pengajuan peminjaman ruangan
├── riwayat_peminjaman.php & .xhtml # Riwayat peminjaman pengguna
├── edit_peminjaman.php & .xhtml # Form ubah pengajuan peminjaman
├── batalkan_peminjaman.php & .xhtml # Konfirmasi pembatalan peminjaman
├── admin_peminjaman.php & .xhtml# Panel persetujuan peminjaman (Admin)
└── logout.php & logout.xhtml    # Proses keluar sesi pengguna
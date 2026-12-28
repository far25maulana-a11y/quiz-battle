# FurqQuiz

Aplikasi kuis kompetisi untuk kelas. Guru mengendalikan permainan dari komputer, siswa menjawab dari HP lewat browser.

Dibuat dengan PHP native, MySQL (PDO), Bootstrap 5, dan JavaScript biasa. Tidak memakai framework, Node.js, npm, atau proses build. Bootstrap, ikon, dan font sudah ikut di dalam folder, jadi permainan tetap berjalan tanpa internet.

## Kebutuhan

- XAMPP dengan PHP 8.1 atau lebih baru (disarankan XAMPP 8.2.12)
- Browser terbaru di komputer dan HP

## Pemasangan

1. Salin folder `quiz-battle` ke `C:\xampp\htdocs\` sehingga menjadi `C:\xampp\htdocs\quiz-battle`.
2. Buka XAMPP Control Panel, lalu tekan **Start** pada **Apache** dan **MySQL**.
3. Buka <http://localhost/phpmyadmin>, pilih tab **Import**, pilih file `C:\xampp\htdocs\quiz-battle\database\quiz_battle.sql`, lalu tekan **Go**. Database `quiz_battle` dibuat otomatis.
4. Buka <http://localhost/quiz-battle/admin/login.php>.
5. Login dengan username `admin` dan password `admin123`. Aplikasi langsung meminta password baru.

Kalau MySQL Anda memakai password atau port lain, ubah `config/database.php`.

## Mencoba permainan pertama

1. Di menu **Kuis**, tekan **Mainkan** pada "Jelajah Tata Surya".
2. Layar menampilkan kode enam angka, alamat, dan kode QR.
3. Di HP yang memakai Wi-Fi yang sama, pindai QR atau buka alamat itu. Untuk mencoba di satu komputer, buka <http://localhost/quiz-battle> di jendela penyamaran.
4. Setelah nama siswa muncul, tekan **Mulai**.

## Musik

Menu **Musik** dipakai untuk mengunggah lagu (MP3, OGG, WAV, atau M4A, maksimal 20 MB) dan memilih musik untuk ruang tunggu, saat soal, dan pengumuman juara. Lagu berulang otomatis sampai tahapnya berganti. Suaranya keluar dari komputer guru, bukan dari HP siswa. Tombol **Musik** dan pengatur volume ada di layar permainan.

Kalau tombolnya bertuliskan "Klik untuk menyalakan musik", browser sedang menunggu satu klik di halaman itu sebelum mengizinkan suara.

Tiga musik bawaan di `assets/audio` dibuat khusus untuk aplikasi ini dan bebas dipakai.

## HP siswa tidak bisa membuka alamatnya

- Pastikan HP dan komputer memakai Wi-Fi yang sama, dan Wi-Fi itu tidak memisahkan antarperangkat (sering terjadi di Wi-Fi tamu).
- Saat Windows Firewall bertanya tentang Apache HTTP Server, pilih **Allow access**. Kalau dulu terlanjur ditolak: Windows Security > Firewall & network protection > Allow an app through firewall > centang Apache HTTP Server untuk jaringan Private.
- Kalau alamat IP yang tampil salah (misalnya milik VirtualBox atau VPN), jalankan `ipconfig`, lihat IPv4 Address, lalu isi `APP_LAN_URL` di `config/app.php`.

## Pesan error yang umum

| Pesan | Perbaikan |
|---|---|
| MySQL belum menyala | Tekan Start pada MySQL di XAMPP Control Panel |
| Database quiz_battle belum lengkap | Impor `database/quiz_battle.sql` lewat phpMyAdmin |
| Username atau password MySQL salah | Sesuaikan `DB_USER` dan `DB_PASS` di `config/database.php` |
| Terjadi kesalahan di server | Buka `C:\xampp\apache\logs\error.log`, cari baris `[quiz-battle]`. Untuk menampilkan detail di layar, ubah `APP_DEBUG` di `config/app.php` menjadi `true`, lalu kembalikan setelah selesai |

## Struktur folder

```
quiz-battle/
├── index.php            pintu masuk siswa
├── admin/               halaman guru
│   ├── login.php, register.php, logout.php, account.php
│   ├── dashboard.php
│   ├── quizzes.php, quiz-form.php
│   ├── questions.php, question-form.php
│   ├── game.php         layar permainan (diproyeksikan)
│   ├── winners.php      pengumuman juara
│   ├── participants.php, reports.php, instagram.php, music.php
├── student/             halaman siswa
│   ├── index.php, lobby.php, play.php, result.php
│   ├── review.php       pembahasan
│   └── instagram-challenge.php
├── api/                 jawaban JSON untuk fetch()
│   ├── join-game.php, game-status.php, get-question.php, submit-answer.php, leaderboard.php
│   ├── start-game.php, game-control.php, host-status.php
│   └── instagram-preview.php, instagram-claim.php
├── includes/            fungsi bersama (tidak bisa dibuka dari browser)
│   ├── functions.php    error, CSRF, validasi, upload, batas percobaan
│   ├── auth.php         login guru dan pemeriksaan kepemilikan
│   ├── student.php      identitas siswa dan proses bergabung
│   ├── game_engine.php  tahap permainan, pengacakan, penilaian, peringkat
│   ├── quiz.php         simpan, salin, dan hapus kuis atau soal
│   ├── instagram.php    data postingan target
│   ├── meta_oembed.php  modul resmi Meta, terpisah
│   ├── music.php        data musik dan pemeriksaan file lagu
│   ├── music-player.php tombol dan volume musik
│   └── header.php, footer.php, podium.php, board.php
├── config/              database.php dan app.php
├── database/            quiz_battle.sql, musik.sql
├── assets/              css, js, img, audio, vendor, uploads
└── docs/                panduan per tahap
```

Penjelasan setiap tahap pembuatan ada di `docs/PANDUAN-TAHAP.md`.

## Aturan nilai

- Jawaban benar mendapat poin soal itu. Jawaban salah mendapat 0, atau dikurangi bila guru mengisi "Pengurangan saat salah". Skor tidak pernah turun di bawah nol.
- Bonus kecepatan = bonus paling besar × sisa waktu ÷ durasi soal. Contoh: bonus 50, durasi 20 detik, dijawab pada detik ke-10, bonusnya 25.
- Soal dengan lebih dari satu jawaban harus dipilih tepat semua.
- Peringkat: skor tertinggi, lalu total waktu tercepat. Soal yang tidak dijawab dihitung memakai waktu penuh.

## Batas yang perlu diketahui

- **Instagram:** aplikasi tidak bisa mengetahui siapa yang benar-benar memberi like, karena Instagram tidak menyediakan data itu. "Saya Sudah Like" hanya pengakuan siswa dan tidak memengaruhi skor.
- **Pratinjau Instagram** memakai Meta oEmbed resmi dan membutuhkan internet. Akun privat, Story, dan akun yang mematikan embed tidak bisa dipratinjau. Siswa tetap melihat kartu dan tombol link.
- **Jumlah siswa:** satu ruang dibatasi 100 siswa (kolom `max_participants`).
- **Ekstensi GD:** XAMPP Windows sering mematikannya. Upload tetap berjalan, tetapi gambar tidak diperkecil otomatis. Untuk mengaktifkannya, buka `C:\xampp\php\php.ini`, hapus tanda `;` di depan `extension=gd`, lalu nyalakan ulang Apache.
- Paket ini dibuat untuk jaringan lokal. Sebelum dipasang di internet, gunakan HTTPS, buat user MySQL khusus dengan password, dan pastikan file `.htaccess` berfungsi.

## Lisensi pihak ketiga

Bootstrap, Bootstrap Icons, dan QR Code Generator memakai lisensi MIT. Font Unbounded dan Onest memakai SIL Open Font License. Salinan lisensinya ada di `assets/vendor/`.

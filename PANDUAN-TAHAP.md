# Panduan per tahap

Tiap bagian berisi file yang terlibat, cara kerjanya, dan cara mengetesnya di XAMPP. Kode lengkapnya ada di file yang disebut; lokasinya selalu di dalam `C:\xampp\htdocs\quiz-battle\`.

## Tahap 1. Analisis dan struktur folder

Ada dua jenis pengguna. Guru punya akun dan memakai folder `admin/`. Siswa tidak punya akun, hanya kode dan nama, dan memakai folder `student/`. Keduanya bertukar data lewat folder `api/` yang selalu menjawab dalam bentuk JSON.

Alur satu pertandingan:

```
waiting  ->  question  ->  reveal  ->  question  ->  ...  ->  finished
(tunggu)     (soal)        (hasil)
```

File: `.htaccess`, `index.php`, dan `.htaccess` di dalam `config`, `includes`, `database`, `docs`, dan `assets/uploads`.

**Tes:** buka `http://localhost/quiz-battle/config/database.php`. Hasil yang benar adalah "Access forbidden".

## Tahap 2. Database

File: `database/quiz_battle.sql`

Sepuluh tabel yang diminta, ditambah dua tabel pendukung:

- `game_questions` menyimpan salinan soal untuk tiap pertandingan. Karena itu mengedit atau menghapus soal tidak merusak riwayat lama.
- `rate_limits` menghitung percobaan login dan tebakan kode.

Kunci pentingnya ada di `participant_answers`: pasangan siswa dan soal harus unik (`uq_answers_once`). Kiriman kedua ditolak langsung oleh MySQL, walaupun datang pada saat yang sama.

**Tes:** impor lewat phpMyAdmin. Database `quiz_battle` harus berisi 12 tabel, dan tabel `questions` berisi 5 baris contoh.

## Tahap 3. Koneksi PDO

File: `config/database.php`, `config/app.php`, `includes/functions.php`

`db()` membuka satu koneksi lalu memakainya bersama. `ATTR_EMULATE_PREPARES` dimatikan supaya prepared statement benar-benar diproses MySQL.

**Tes:** matikan MySQL di XAMPP, lalu coba login. Halaman harus menjelaskan bahwa MySQL belum menyala. Nyalakan lagi setelahnya.

## Tahap 4. Login guru

File: `includes/auth.php`, `admin/login.php`, `admin/logout.php`, `admin/account.php`

Password disimpan sebagai hash. Id session diganti setelah login. Lima kali salah berarti menunggu lima menit. Admin bisa menambah akun guru, dan tiap guru hanya melihat miliknya sendiri.

**Tes:** login dengan `admin` / `admin123`. Anda harus diarahkan ke halaman ganti password. Setelah logout, buka `admin/dashboard.php`; Anda harus kembali ke halaman login.

## Tahap 5. Dashboard

File: `admin/dashboard.php`, `includes/header.php`, `includes/footer.php`, `assets/css/app.css`, `assets/js/app.js`

Menampilkan jumlah kuis, soal, permainan, dan peserta; permainan yang sedang berjalan; grafik peserta 14 hari; dan lima permainan terakhir.

**Tes:** kecilkan lebar browser. Menu samping harus berubah menjadi tombol menu di kanan atas.

## Tahap 6. Kuis dan pertanyaan

File: `includes/quiz.php`, `admin/quizzes.php`, `admin/quiz-form.php`, `admin/questions.php`, `admin/question-form.php`, `assets/js/forms.js`

Satu kuis boleh mencampur kelima jenis soal. Tebak gambar bisa memakai pilihan atau jawaban ketik. Soal yang belum lengkap tidak bisa disimpan. Jenis file gambar diperiksa dari isinya, bukan dari namanya.

**Tes:** buat kuis, tambah satu soal dari tiap jenis, ubah urutannya, lalu duplikasi kuisnya. Coba unggah file `.txt` yang diganti namanya menjadi `.jpg`; harus ditolak.

## Tahap 7. Siswa masuk dan ruang tunggu

File: `includes/student.php`, `student/index.php`, `student/lobby.php`, `api/join-game.php`, `api/game-status.php`, `assets/js/join.js`, `assets/js/lobby.js`

Setelah bergabung, browser siswa menyimpan token acak di cookie. Kalau halaman tertutup, siswa tinggal membuka alamatnya lagi dan menekan "Lanjutkan bermain".

**Tes:** mainkan kuis, lalu bergabung dari HP dan dari jendela penyamaran. Kedua nama harus muncul di layar guru dalam sekitar dua detik. Nama yang sama harus ditolak.

## Tahap 8. Permainan, pengacakan, dan penilaian

File: `includes/game_engine.php`, `admin/game.php`, `student/play.php`, `assets/js/host.js`, `assets/js/play.js`, `api/start-game.php`, `api/game-control.php`, `api/host-status.php`, `api/get-question.php`, `api/submit-answer.php`

**Pengacakan** (`option_orders`): tempat jawaban benar diundi lebih dulu, baru pilihan lain diacak dengan Fisher-Yates. Tempat yang sudah dua kali berturut-turut dipakai tidak ikut diundi. Tiap siswa mendapat urutan berbeda, tetapi urutan milik satu siswa tetap sama walaupun halaman dimuat ulang.

**Kunci jawaban:** selama soal terbuka, browser siswa hanya menerima teks pilihan. Kunci, benar atau salah, dan skor baru dikirim setelah soal ditutup. Layar guru juga begitu, karena biasanya diproyeksikan.

**Polling:** 2 detik di ruang tunggu dan 1,5 detik saat bermain. Jedanya melambat bila tab disembunyikan atau koneksi putus, dan berhenti saat permainan selesai.

**Tes:** tekan F12 di browser siswa, buka tab Network, lalu lihat jawaban `get-question.php` saat soal terbuka. Tidak boleh ada kunci di dalamnya.

## Tahap 9. Peringkat dan juara

File: `api/leaderboard.php`, `includes/board.php`, `includes/podium.php`, `admin/winners.php`, `student/result.php`, `student/review.php`, `admin/reports.php`, `admin/participants.php`, `assets/js/confetti.js`

Podium muncul berurutan dari juara ketiga sampai pertama, lalu konfeti. Teks kemenangan diubah di pengaturan kuis; `[NAMA]` dan `[SKOR]` diisi otomatis.

**Tes:** selesaikan satu permainan, lalu buka "Lihat pembahasan" di HP dan "Unduh CSV" di menu Riwayat dan statistik.

## Tahap 10. Instagram Challenge

File: `includes/instagram.php`, `includes/meta_oembed.php`, `admin/instagram.php`, `student/instagram-challenge.php`, `api/instagram-preview.php`, `api/instagram-claim.php`, `assets/js/instagram.js`

Urutan postingan yang dipakai: pilihan pada permainan, lalu pilihan pada kuis, lalu target utama. Postingan bisa diganti kapan saja, termasuk setelah permainan selesai.

Tidak ada bot, scraping, klik otomatis, atau permintaan password. Like tidak diberi poin.

**Tes:** tambahkan link postingan publik di menu Instagram, tekan "Lihat pratinjau", lalu selesaikan satu permainan dan buka Instagram Challenge di HP.

## Tahap 11. Pengujian

Sebelum dipakai di kelas, coba dulu satu permainan dengan dua atau tiga HP di Wi-Fi sekolah. Itu cara tercepat menemukan masalah firewall atau Wi-Fi yang memisahkan perangkat.

## Tambahan: musik

File: `admin/music.php`, `includes/music.php`, `includes/music-player.php`, `assets/js/music.js`, `assets/js/music-page.js`, `assets/audio/`, `database/musik.sql`

Tahap yang belum diatur memakai musik bawaan. Tabel `music_tracks` dan `music_choices` dibuat otomatis bila belum ada. Jenis lagu diperiksa dari isi filenya, dan nama filenya diganti acak. Saat jawaban dibahas, musik soal tetap berputar dengan volume lebih kecil.

**Tes:** unggah satu MP3 di menu Musik, mainkan kuis, lalu tunggu sampai lagunya habis; lagu harus mulai lagi sendiri.

## Tambahan: halaman login

File: `admin/login.php`, `assets/css/login.css`, `assets/js/login.js`, `includes/header.php` (variabel `$styles`)

Kotak jawaban melayang di belakang logo, dan cahaya berekor mengikuti kursor. Kotak yang tersentuh cahaya berbalik menjadi centang emas. Jumlah kotak serta panjang dan tebal ekor diatur di bagian atas `assets/js/login.js`.

**Tes:** buka `admin/login.php`, gerakkan kursor melewati kotak, lalu login seperti biasa.

## Tambahan: daftar akun

File: `admin/register.php`, `includes/auth.php`, `admin/account.php`, `admin/login.php`, `student/index.php`, `assets/js/password.js`, `config/app.php`

Tombol **Login akun** dan **Daftar akun** ada di halaman awal. Akun yang mendaftar selalu berperan guru, tidak pernah admin, dan hanya melihat kuisnya sendiri. Cara kerja pendaftaran diatur `REGISTRATION_MODE` di `config/app.php`: `'langsung'`, `'persetujuan'`, atau `'tutup'`.

**Tes:** buka halaman awal, tekan **Daftar akun**, isi formulirnya, dan tekan tombol mata untuk melihat password. Akun baru langsung masuk ke dashboard yang masih kosong.

## Tambahan: karakter berfoto dan balapan

File: `includes/avatar.php`, `includes/race.php`, `includes/avatar-picker.php`, `assets/js/avatar-picker.js`, `assets/js/avatar.js`, `assets/js/race.js`, `assets/css/avatar.css`, `assets/css/race.css`, `assets/img/karakter/`, `database/avatar.sql`

Siswa memilih satu dari 12 karakter di halaman masuk dan boleh memasang foto wajahnya. Foto dikecilkan di HP siswa, diperiksa server, lalu disimpan di `assets/uploads/avatars` dengan nama acak. Foto terhapus saat siswa dikeluarkan, saat riwayat permainannya dihapus, dan otomatis setelah 7 hari (`PHOTO_KEEP_DAYS` di `includes/avatar.php`). Tabel `participant_avatars` dibuat otomatis bila belum ada.

Setelah soal ditutup, guru menekan **Lihat balapan**. Jauhnya lari mengikuti poin, jadi jawaban yang benar dan cepat membawa karakter lebih jauh, dan urutannya sama dengan papan peringkat. Pada soal terakhir juara menyentuh garis finis. Posisi balapan baru dikirim setelah soal ditutup, supaya tidak membocorkan siapa yang benar.

**Tes:** masuk dari dua HP dengan foto berbeda, jawab satu soal dengan benar dan satu dengan salah, lalu tekan **Lihat balapan** di layar guru.

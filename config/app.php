<?php
/** Pengaturan umum aplikasi. */
declare(strict_types=1);

const APP_NAME     = 'FurqQuiz';
const APP_TIMEZONE = 'Asia/Jakarta';

/**
 * Alamat situs di internet. Bila aplikasi dibuka lewat alamat ini, databasenya
 * memakai bagian HOSTING di config/database.php. Selain itu: XAMPP di laptop.
 */
const HOSTING_DOMAIN = 'furqonquiz.infinityfree.io';
define('IS_HOSTING', str_ends_with(strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')), HOSTING_DOMAIN));

/** true = tampilkan detail error di layar. Pakai hanya saat mencari bug. */
const APP_DEBUG = false;

/**
 * Alamat yang dibuka HP siswa, contoh: 'http://192.168.1.10/quiz-battle'.
 * Biarkan kosong: aplikasi mendeteksi IP komputer guru sendiri.
 * Isi hanya kalau alamat yang tampil di ruang tunggu salah.
 */
const APP_LAN_URL = '';

/** Pratinjau postingan lewat Meta oEmbed resmi. false = tampilkan kartu tautan saja. */
const INSTAGRAM_OEMBED_ENABLED = true;

/**
 * Pendaftaran akun guru dari halaman awal:
 *   'langsung'     akun baru bisa langsung dipakai
 *   'persetujuan'  akun baru menunggu admin menekan Aktifkan di menu Akun
 *   'tutup'        tombol dan halaman daftar dimatikan
 * Nilai pertama untuk situs di internet, nilai kedua untuk XAMPP di laptop.
 */
const REGISTRATION_MODE = IS_HOSTING ? 'persetujuan' : 'langsung';

const UPLOAD_MAX_BYTES  = 5 * 1024 * 1024;  // 5 MB
const UPLOAD_MAX_PIXELS = 25_000_000;       // 25 megapiksel
const UPLOAD_MAX_SIDE   = 1600;             // sisi terpanjang setelah diperkecil

const GAME_CODE_HOURS       = 12;    // masa berlaku kode permainan
const GAME_COUNTDOWN_MS     = 3500;  // hitung mundur sebelum tiap soal
const GAME_ANSWER_GRACE_MS  = 1500;  // toleransi jaringan setelah waktu habis
const GAME_AUTO_REVEAL_MS   = 13000; // lama jawaban + balapan pada mode lanjut otomatis

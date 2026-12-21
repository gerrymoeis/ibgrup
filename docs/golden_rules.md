# GOLDEN RULES — Aturan Emas Pengembangan (IB Grup & Lintas Proyek)

> **Tanggal**: 21 Desember 2026
> **Status**: DISUSUN ULANG dari dokumen rules yang sebelumnya terpisah-pisah
> (doc11 §11, doc15 §1, doc18 §6, doc53/54/55/56 §Protokol pelaksanaan,
> catatan sesi bizponsel) + **2 aturan BARU** dari arahan user 21 Des 2026.
> **Berlaku untuk**: proyek **ibgrup** (codebase baru) dan seluruh proyek
> lanjutannya; aturan lama yang masih relevan tetap berlaku.
> **Sumber lengkap** ada di `docs/catatan_project/` (tidak ikut commit).

---

## §1 SIKAP & ALUR KERJA

1. **Teliti, cermat, hati-hati** dalam setiap pekerjaan — cek ulang asumsi,
   baca kode sebelum mengubah, verifikasi sebelum menyatakan selesai.
2. **LAPOR (plan detail) → APPROVE → eksekusi** untuk keputusan BESAR:
   arsitektur, penghapusan data/file, rilis ke produksi, perubahan env/migrasi
   DB, pembelian/keputusan biaya, dan perubahan kontrak antar-sistem.
3. **Eksekusi langsung tanpa menunggu approve** hanya untuk pekerjaan
   **inkremental kecil yang terverifikasi** (lihat §3) — lalu **lapor hasilnya**
   di akhir. Bila ragu termasuk kategori besar → tanyakan dulu.
4. **Satu hal dalam satu waktu**: jangan menggabungkan banyak perubahan
   tidak berhubungan dalam satu commit/perubahan.

## §2 SKALA PRIORITAS (aturan BARU — 21 Des 2026)

Saat ada pertimbangan/ trade-off, urutan prioritas dari **paling atas**:

| # | Prioritas | Makna |
|---|---|---|
| **1** | **Validitas & kelengkapan data** | Data yang tersimpan harus benar, utuh, konsisten, tidak duplikat, tidak hilang. Rekonsiliasi & integritas mengalahkan segalanya. |
| **2** | **Keamanan sistem & celah bisnis** | Keamanan teknis (akun, sesi, secret, enkripsi) **DAN** keamanan dari gap/ celah bisnis, fraud, atau abuse oleh pihak terkait: **admin toko, member/user, proyek, kompetitor**, dsb. |
| **3** | **Performa & kecepatan** | Waktu respon, latensi, waktu proses. |
| **4** | **Efisiensi memori & size** | Konsumsi memori, ukuran artefak/bundle/tabel. |
| **5** | **Minimalis & clean code** | Kode sedikit, rapi, mudah dibaca & dipelihara. |

**Aturan resolusi konflik**: bila dua pertimbangan bertabrakan, **nomor yang
lebih kecil MENANG**. Contoh: kode yang lebih pendek (5) tidak boleh mengorbankan
keamanan (2) atau validitas data (1).

## §3 PENDEKATAN INKREMENAL (aturan BARU — 21 Des 2026)

1. **Satu hal sedikit demi sedikit** — pecah pekerjaan besar menjadi langkah
   kecil yang selesai dan terverifikasi satu per satu; **jangan big bang**.
2. **Terus diverifikasi** setiap langkah (test/manual check) sebelum lanjut ke
   langkah berikutnya.
3. **Terus disempurnakan** — temuan dari verifikasi langsung diperbaiki pada
   langkah itu juga (bukan ditumpuk jadi daftar utang teknis besar).
4. Urutan kerja tiap langkah: **rencana kecil → kerjakan → verifikasi →
   catat → lanjut**.

## §4 KUALITAS & PENGUJIAN

1. **TDD adalah pilar** (ditetapkan 6 Okt 2026): setiap penambahan/perubahan
   fitur wajib didahului & didukung test yang sesuai dan valid — test ditulis
   dulu (**merah**) → implementasi (**hijau**) → refactor. **Tanpa test valid =
   fitur belum selesai.**
2. **Full suite sebelum commit: 0 gagal** (tanpa test pending yang
   disengaja). Jumlah suite yang berubah harus tercatat alasannya.
3. **Review diff seluruh perubahan** sebelum commit; hanya file yang
   memang terkait yang di-`git add` (jangan file asing/ekstra).
4. Verifikasi akhir: jalankan ulang suite + cek perilaku nyata (bukan hanya
   asersi hijau).

## §5 KEAMANAN DATA & SECRET

1. **Secret tidak pernah ke git/chat/repo**: `.env`, APP_KEY, token, password,
   dump database, data pribadi (email/hash/no HP) — jangan commit, jangan
   dikirim lewat chat.
2. **Enkripsi diterapkan sedini dan seproper mungkin** (arahan 21 Des 2026):
   data sensitif (no HP, alamat, dll) dikunci sejak awal penyimpanan, bukan
   menyusul — daripada harus migrasi/rewrite nanti.
3. **Pesan/teks yang dilihat pengguna akhir** tidak boleh membocorkan detail
   internal (nama sistem pihak ketiga, path, teknis) — pesan error generik
   anti-enumerasi untuk alur auth.
4. Alur auth sensitif wajib: rate limit + cooldown + hash (bukan plaintext)
   + sekali pakai + kadaluarsa + audit log (tanpa mencatat password/token).
5. **Tanpa rotasi `APP_KEY`** dan tanpa perubahan env/migrasi DB tanpa izin
   eksplisit (aturan operasional lama yang tetap berlaku).

## §6 GIT & DOKUMENTASI

1. **Docs catatan TIDAK ikut commit**: `docs/catatan_project/` (proyek lama)
   dan `ibgrup/docs/dev_notes/` (sudah masuk `.gitignore`) = catatan kerja.
   File yang memang dirancang ikut commit: `ibgrup/docs/01_.md` (konteks
   proyek), `ibgrup/docs/02_.md` (panduan teknis karyawan) — dan
   `ibgrup/docs/golden_rules.md` ini.
2. **Commit granular** dengan pesan jelas (jenis + ruang lingkup + alasan).
3. Tanpa tool formatter otomatis (**tanpa Pint**) kecuali diminta.
4. Arsip dulu sebelum menghapus: **tanpa backup/arsip, tidak ada yang dihapus**.

## §7 PRODUKSI & RILIS

1. **Backup dulu sebelum rilis/migrasi** (dump DB via prosedur yang tercatat).
2. Rilis = zip/FTP/manual sesuai prosedur + **verifikasi setelah upload**
   (pemeriksaan halaman nyata, bukan asumsi).
3. Rilis terpisah per fitur/lingkup — jangan digabung jadi satu paket besar.

## §8 CATATAN KONTEKS IB GRUP

- **bizponsel = SELESAI** (web katalog + integrasi DB indobismar sudah cukup);
  **ibgrup** = web membership baru yang menaungi seluruh toko retail indobismar.
- Referensi kode & UI boleh dipakai dari `public_html-bizponsel/`, tetapi
  proyek baru dibangun di folder `ibgrup/` (repo git terpisah:
  `github.com/gerrymoeis/ibgrup`).
- Dokumen konteks & panduan penggunaan disiapkan di `ibgrup/docs/01_.md`
  dan `ibgrup/docs/02_.md` (ikut commit; `02_` akan dibuat juga versi PDF
  berisi gambar/screenshot panduan untuk karyawan).

---

## §9 DAFTAR SUMBER (dokumen rules lama yang dikonsolidasikan)

| Sumber | Isi yang diambil |
|---|---|
| `catatan_project/indobismar/current/11-gateway-api-dan-keselarasan-data.md` §11 | larangan sentuh repo tanpa izin, dump tak boleh commit, TDD pilar, backup sebelum rilis |
| `catatan_project/indobismar/current/15-panduan-pembersihan-kelas-c.md` §1 | prinsip emas pembersihan kode (bukti → approve → commit granular) |
| `catatan_project/indobismar/current/18-glosarium-fase-dan-penomoran.md` §6 | alur wajib LAPOR→APPROVE, TDD, rilis zip+verifikasi, docs tak di-commit, secret tak ke chat |
| `catatan_project/bizponsel/current/53/54/55/56` §Protokol pelaksanaan | test merah→hijau, suite 0 gagal, review diff, tanpa Pint/rotasi APP_KEY/env/migrasi |
| `catatan_project/bizponsel/current/51-audit-keamanan-akun-…` | standar hardening auth (rate limit, hash, fail-closed, audit log) |
| Sesi bizponsel (Des 2026) | teliti-cermat-hati-hati, jangan `git add` file asing, suite dijaga, teks pengguna tak boleh menyebut pihak ketiga |
| **Arahan user 21 Des 2026** | **§2 skala prioritas 1–5** + **§3 pendekatan inkremental** (2 aturan baru) |

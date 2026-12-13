# Deployment — Dashboard Kurikulum UNG

## Phase 14H.1 — acuan rilis gabungan

Status produksi **NO-GO**. Untuk kandidat gabungan gunakan [identitas, batasan dan aset](PHASE-14H-COMBINED-RELEASE-READINESS.md), [inspeksi cPanel 14H.2](PRODUCTION-PREFLIGHT-RUNBOOK.md), [urutan Phase 16](PRODUCTION-DEPLOYMENT-RUNBOOK.md) dan [backup serta pemulihan](PRODUCTION-RECOVERY-RUNBOOK.md). Prosedur ini menggantikan contoh instalasi dan cron lama untuk rilis ini. Akses produksi dan eksekusi memerlukan persetujuan terpisah.

## Persiapan kandidat gabungan Phase 15G

Kandidat R1 memakai Laravel 13.46.0 dan tetap memerlukan PHP `^8.3`, tanpa tambahan ekstensi wajib pada lock produksi. Gunakan Composer 2 yang masih memperoleh pembaruan keamanan dan instal dari `composer.lock`. Verifikasi requirement dengan PHP CLI akun hosting dan periksa PHP web cPanel secara terpisah, termasuk driver PDO MySQL untuk MariaDB. Jalankan discovery dan peninjauan aset di staging terisolasi. Hasil lokal PHP 8.3.25 menjadi bukti kandidat. Konfigurasi efektif hosting tetap perlu diperiksa pada fase yang diotorisasi. [Bukti Composer R1](PHASE-15G-R1-SECURITY-REMEDIATION.md)

Cadangkan seluruh disk dokumen privat termasuk RPS draft yang telah dilepas. Takar pertumbuhan berdasarkan ukuran dan jumlah penggantian, ruang temporer untuk unggah, kapasitas backup, dan hasil restore. Gunakan inventaris path, ukuran, dan checksum. Pemulihan dokumen historis mengikuti verifikasi bukti asli dan lingkup akses. [Prosedur verifikasi](PHASE-15G-VALIDATION.md#recovering-a-missing-historical-file)

Pada Phase 14H yang diotorisasi, ukur batas pada PHP web untuk domain. Pertimbangkan `upload_max_filesize=10M`, `post_max_size=72M` untuk payload Monev 60 MiB ditambah multipart, dan `max_file_uploads` sekurangnya 6. Cocokkan batas proxy dan web server dengan ukuran permintaan tersebut. Ukur kebutuhan memori untuk konfigurasi aktual, gunakan `memory_limit` di atas batas POST, dan ukur `max_input_time` serta `max_execution_time` pada unggahan sintetis dari koneksi lambat. Periksa kapasitas, hak tulis, dan isolasi direktori temporer. Batas aplikasi tetap 10 MiB per PDF dan maksimal lima lampiran Monev selain berkas utama. [PHP upload limits](https://www.php.net/manual/en/features.file-upload.common-pitfalls.php) · [cPanel MultiPHP INI Editor](https://docs.cpanel.net/cpanel/software/multiphp-ini-editor-for-cpanel/)

Siapkan hanya aset yang dimiliki rilis pada staging. Cocokkan hash dan setiap referensi manifest Vite dan manifest font, lalu pertahankan aset hash lama selama cutover diperlukan. Pertahankan `index.php` produksi yang dikustomisasi, `.htaccess`, `.user.ini`, handler PHP dan pemisahan aplikasi Laravel dari `public_html`. Uji route dan status aset dari entry point hosting yang akan digunakan. [Rehearsal gabungan](PHASE-15G-UPGRADE-REHEARSAL.md)

Rehearsal aset lokal R3 memverifikasi kedua manifest, sembilan aset ber-hash, penolakan saat aset hilang, dan preservasi berkas konfigurasi hosting sintetis. Pemeriksaan efektif PHP web, batas proxy, kapasitas, dan pemulihan produksi tetap menjadi bagian dari Phase 14H yang terpisah. [Bukti kandidat R3](PHASE-15G-R3-FINAL-CANDIDATE-VALIDATION.md)

## Persiapan verifikasi Phase 15F

Pada validasi rilis yang diotorisasi, verifikasi POST Keluar dan redirect ke Beranda menggunakan akun uji tiap role. Periksa cookie, driver sesi, konfigurasi cache, terminasi HTTPS/proxy, header HTML internal, penolakan sesi lama, dan navigasi Back/Forward. Catat akar laporan produksi setelah ada bukti. Tinjau kasus Approved yang belum memiliki Tahun Berlaku melalui pemilik proses. Pertahankan data sumber dan persetujuan historis, serta gabungkan uji upgrade/pemulihan dengan kandidat Phase 14 dan Phase 15. Phase 15F tidak menambah migrasi dan hanya diotorisasi untuk pengembangan lokal.

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## Persiapan penampil PDF Phase 15E

Kandidat Phase 15E memakai disk lokal privat yang sudah dikonfigurasi dan tidak menambah migrasi. Dalam uji rilis gabungan yang disetujui, pastikan root dokumen berada di luar document root. Periksa konfigurasi framing, CSP, cache, kompresi dan buffering pada PHP, Apache/cPanel, serta proxy jika ada. Uji streaming 10 MiB, HEAD, GET dengan Range, dan respons setelah logout. Lakukan QA pembacaan PDF di perangkat target sebelum menandatangani rilis. Phase 15E hanya diotorisasi untuk pengembangan lokal.

[Validasi Phase 15E](PHASE-15E-VALIDATION.md)

## Persiapan upgrade RPS Phase 15D

Gunakan basis data dan penyimpanan disposable untuk rehearsals. Kandidat menambah `rps_documents` dan subdirektori `rps/` pada disk privat `documents`. Sertakan basis data, audit dan seluruh disk privat dalam rencana backup dan restore. Verifikasi PHP `upload_max_filesize`, `post_max_size` dan batas web server dapat menerima satu RPS 10 MiB beserta overhead formulir. Sebelum ada unggahan, rollback migrasi dapat diuji pada salinan terisolasi. Setelah ada RPS, pemulihan perlu mengoordinasikan backup dan restore basis data dan berkas. Phase 15D berlaku untuk pengembangan lokal.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Phase 15C ? Persiapan upgrade gabungan

Klasifikasi dan repositori merupakan perubahan antara pengembangan lokal. Sebelum kandidat gabungan dipertimbangkan, inventaris kompatibilitas harus meninjau arsip tanpa bukti terbit, unit nonaktif, path tidak aman, kepemilikan ganda, dan metadata yang berkasnya hilang. Ambil backup database dan disk dokumen berpasangan, lalu uji pemulihan dengan skema Phase 15B. Rollback kolom menghapus keputusan klasifikasi dan kode Phase 15B akan menerapkan kembali aturan unduhan lama. Batasi layanan bila perlu saat pemulihan dan gunakan rancangan cutover yang disetujui LPMPP.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Phase 14G — Recovery point and public assets

Before an approved cutover, pause web writes, workers and cron. Record the current application identity, then produce and verify one matched backup of the old application, SQL dump, private storage, public assets and encrypted environment configuration. Restore the set to a disposable location and test old-release reads and private downloads. If a migration fails, keep writers paused and check the migration log, foreign keys, and table state before retrying or restoring. Preserve all accepted post-cutover writes and their files before any recovery that uses the pre-cutover snapshot. [Upgrade rehearsal](PHASE-14G-UPGRADE-REHEARSAL.md)

For a separate cPanel `public_html`, stage the candidate `public/build/` tree with both manifests and their referenced files. Check every manifest reference and file checksum before promotion. Publish the hashed assets first, then promote the manifests as a set. Sync these release-owned static files from the same candidate: `brand.css`, `internal.css`, `internal.js`, `public.css`, `public.js`, `robots.txt`, `favicon.ico` and `images/ung-logo.png`. Keep the hosting-specific `index.php`, `.htaccess`, `.user.ini` and PHP handler. Keep the previous compatible build available for recovery and verify asset HTTP responses before reopening writes. The PHP runtime serves built output and needs no Node or Multiplex service.

## Phase 14F — Persiapan peralihan scheduler

Dalam jendela rilis yang disetujui, hentikan worker penulisan dan cron sebelum migrasi. Siapkan backup DB, konfigurasi, dan berkas privat yang sepadan. Verifikasi skema delivery, lalu telaah Prodi tanpa acuan historis dan notifikasi lama yang belum dapat dipetakan. Setelah kode dan migrasi selaras, verifikasi satu jadwal 08.00 WITA dengan `schedule:list`, lalu aktifkan kembali satu cron `schedule:run`. Catat jumlah pengingat tertahan dari keluaran perintah. Rekonsiliasi bukti yang ambigu bersama LPMPP sebelum mengubah kebijakan pengiriman.

LPMPP menetapkan siklus pertama melalui form resolusi ketika SK dan riwayat publikasi mendukung tanggal pasti. Pertahankan kasus tanpa bukti aman dalam status perlu resolusi. Setelah bukti pengiriman ditulis, gunakan perbaikan maju atau pemulihan serentak dengan backup yang sesuai. Fase ini memberi bukti pengujian lokal. Peralihan produksi memerlukan persetujuan rilis dan verifikasi kapasitas unggah pada SAPI web cPanel. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Batas unggah laporan sebelum rilis

BR-14-19 menetapkan satu PDF utama, maksimal lima lampiran, 10 MiB per PDF dan 60 MiB total konten berkas. Pada Phase 14H, ukur pengaturan efektif pada permintaan HTTPS melalui PHP SAPI web cPanel. Periksa `upload_max_filesize` dan kapasitas body `post_max_size`, web server serta proxy di seluruh jalur, termasuk overhead multipart di atas 60 MiB. Periksa `max_file_uploads` agar PHP meneruskan setidaknya tujuh bagian berkas sehingga aplikasi dapat menolak lampiran keenam, serta `max_multipart_body_parts` bila aktif. Ukur `memory_limit`, `max_input_time`, `max_execution_time`, batas request proxy, ruang tulis dan kapasitas temp untuk permintaan bersamaan, kuota akun dan disk privat. Uji penerimaan enam PDF dengan total 60 MiB, penolakan berkas di atas batas, jumlah berlebih, badan terlalu besar dan unggahan parsial. Hasil PHP CLI hanya bukti untuk CLI. [Validasi Phase 14G](PHASE-14G-VALIDATION.md)

Phase 14D adds persistent cycles and obligations for local development. Production remains on the approved release pending verified reports, reminder cutover, rehearsal and release approval. Rehearse additive migration, legacy classification and private file reconciliation on disposable data. [Phase 14D validation](PHASE-14D-VALIDATION.md)

Phase 11 menambah migration nullable ratified_at dan external_document_url pada
curricula. Jalankan migrate --force sesuai prosedur backup/maintenance di bawah
sebelum mengaktifkan kode Phase 11; tidak ada backfill dari approved_at. Data lama
tetap null dan ditampilkan aman. Down migration menghapus metadata monitoring:
jangan rollback tanpa backup. Tidak ada dependency atau konfigurasi storage baru.

Panduan ini untuk operator dengan akses terminal terkontrol. Tidak ada deployment
remote yang dilakukan dalam Phase 10. Sesuaikan hosting; jangan menjalankan test,
composer setup, composer update, demo seeder atau migrate:fresh di production.

## Environment dan provisioning

Gunakan PHP 8.3+ dengan ekstensi sesuai composer.lock, Composer 2 dan database
terpisah. Jalankan `composer check-platform-reqs --no-dev` pada target. Buat database
dan akun aplikasi dengan hak minimum yang diperlukan; migrasi memerlukan hak DDL.
MySQL harus memakai konfigurasi strict/utf8mb4 yang tersedia di config/database.php.
Uji release di staging dengan engine/version yang sama seperti production.

Web root **harus project/public**, bukan root repository. Blok akses .env, source,
vendor, storage, dotfiles dan backup. Konfigurasikan routing Laravel ke index.php.
HTTPS wajib. Reverse proxy/SSL termination memerlukan trusted proxy dan forwarded
header yang tepat berdasarkan jaringan hosting; tidak ada wildcard proxy baru
pada aplikasi ini. Jangan mengubah trust policy tanpa informasi infrastructure.

Buat .env dari .env.example pada server (atau secret manager). Template adalah
konfigurasi lokal; set minimal:

```dotenv
APP_NAME="Dashboard Kurikulum UNG"
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Makassar
APP_URL=https://kurikulum.example.invalid
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=dashboard_kurikulum_ung
DB_USERNAME=kurikulum_app
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
LOG_CHANNEL=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14
```

Ganti host/URL/user dengan nilai nyata; isi DB_PASSWORD melalui kanal rahasia.
APP_KEY tidak disediakan di repository. Untuk instalasi baru saja jalankan
`php artisan key:generate --force --no-interaction`. Jangan regenerate key pada
upgrade: pertahankan serta backup key secara terenkripsi di luar source control.
DB_URL, bila diatur, dapat mengoverride konfigurasi DB individual; periksa tanpa
mencetak credential ke log. .env tidak boleh dapat dibaca publik.

Session, cache/cache_locks dan jobs/failed_jobs memiliki migrasi. Redis tidak
wajib. Gunakan cache/prefix khusus aplikasi; limiter login memerlukan cache yang
persisten dan shared bila multi-instance. Session domain default null cocok untuk
host tunggal. Sesuaikan cookie/domain/proxy sebelum pengujian HTTPS.

Notifikasi workflow saat ini ditulis sinkron ke database; tidak memerlukan mail
atau queue worker. MAIL_MAILER=log bukan pengiriman email production; jangan
menganggap reset email tersedia. Jika pekerjaan queue ditambahkan kelak, siapkan
worker terkelola dan restart worker saat release. Tidak ada worker baru di fase ini.

Timezone operasional adalah `APP_TIMEZONE=Asia/Makassar` (WITA, UTC+08:00),
sekaligus default `config/app.php`. Set eksplisit di environment deployment;
periksa override lama `APP_TIMEZONE=UTC` sebelum `php artisan config:cache`.
Restart proses aplikasi/scheduler yang berjalan lama setelah perubahan konfigurasi.
APP_LOCALE default en, tetapi teks aplikasi/Form Request berbahasa Indonesia.

Penyimpanan timestamp tetap mengikuti konvensi Eloquent existing: waktu aplikasi
berformat `Y-m-d H:i:s` tanpa offset. Write baru memakai WITA; tidak ada migration,
rewrite, atau konversi otomatis timestamp lama yang ditulis saat aplikasi memakai
UTC. Nilai historis tanpa offset tetap ditampilkan sebagai wall-clock tersimpan,
bukan diklaim telah dikonversi dari UTC. Catat waktu cutover saat deployment dan
periksa timezone session database/server (terutama kolom TIMESTAMP MySQL).
Jangan menganggap seluruh data historis memiliki zona waktu yang sama atau
melakukan koreksi massal tanpa audit terpisah. Tanggal pengesahan adalah DATE;
perhitungan Monev tetap berdasarkan tanggal lokal, bukan durasi jam.

## Storage, permissions dan upload

Disk `documents`: local, private, serve=false, throw=true;
root **storage/app/private-documents**. Path PDF dibuat server dengan UUID.
Nama display/download disanitasi; path internal bukan public URL.

Persist storage antar release. Buat folder private-documents dan beri service user
PHP hak baca/tulis/traverse yang diperlukan. storage/ dan bootstrap/cache/ juga
harus writable. Gunakan ownership/group/ACL sesuai hosting, **bukan chmod 777**.
CLI deployment dan PHP worker harus bisa mengakses file satu sama lain.

Tidak perlu `storage:link` untuk PDF kurikulum. Jangan expose private-documents
melalui alias/symlink web server. Download aplikasi memeriksa scope/status dan
nested ownership, termasuk pada akses publik published/archived.

Batas per berkas adalah 10 MiB. Untuk kandidat Monev, verifikasi `upload_max_filesize`,
`post_max_size` dan batas request body menggunakan enam berkas dan overhead multipart
sesuai BR-14-19. Periksa timeout dan kuota disk pada jalur HTTPS.

Database/filesystem bukan satu transaksi atomic. Upload memiliki cleanup bila
DB/audit gagal. Delete melakukan mutation + audit dalam transaksi DB, lalu
menghapus file pada afterCommit. Bila penghapusan fisik gagal, record sudah
terhapus, file tetap privat dan kegagalan dicatat pada log untuk cleanup operator.
Jangan menganggap rollback DB dapat memulihkan file atau membatalkan afterCommit.
Backup/restore harus memulihkan DB dan file sebagai pasangan konsisten, bukan DB saja.

## Urutan instalasi / upgrade

1. Ambil release yang telah lulus QA. Pada upgrade, backup DB, private PDF dan
   rahasia konfigurasi/key; verifikasi restore pada lingkungan terisolasi.
2. Siapkan maintenance window (`php artisan down --no-interaction` pada aplikasi
   existing) dan hentikan writer lain selama migrasi. Jangan hapus storage release lama.
3. Install dari lock: `composer install --no-dev --optimize-autoloader --no-interaction`.
   `composer check-platform-reqs --no-dev` harus lulus pada server.
4. Siapkan .env, key untuk instalasi baru, storage persistent dan permissions.
   Bersihkan cache konfigurasi lama sebelum memakai environment baru:
   `php artisan optimize:clear --except=cache --no-interaction`.
5. Tinjau `php artisan migrate:status --no-interaction`, lalu
   `php artisan migrate --force --no-interaction`. --force melewati konfirmasi
   production, bukan mengizinkan penghapusan data. Jangan memakai --seed.
6. Buat admin pertama dengan prosedur berikut hanya bila belum ada admin resmi.
7. Bila cache aplikasi khusus release ini boleh dihapus, jalankan
   `php artisan optimize:clear --no-interaction`. Perintah ini juga flush cache
   aplikasi (termasuk limiter); jangan jalankan pada shared cache sembarangan.
   Gunakan --except=cache bila flush tidak diinginkan.
8. Jalankan `php artisan config:cache --no-interaction`,
   `php artisan route:cache --no-interaction`, dan
   `php artisan view:cache --no-interaction`. Semua harus exit 0.
9. Aktifkan release dengan web root public/ dan HTTPS. Pada upgrade jalankan
   `php artisan up --no-interaction`; lakukan smoke test checklist.
10. Monitor log/error/disk dan catat release identifier serta hasil QA.

Layout production memakai asset statis dalam public; tidak memerlukan npm build.
Deploy brand.css/public.css/internal.css dan public.js/internal.js bersama Blade.
Font Inter berasal dari fonts.bunny.net, dengan fallback system font; verifikasi
kebijakan outbound/CSP hosting. Jangan hapus package-lock atau mengganti dependency.

## Initial University Admin (terminal operator saja)

Tidak ada registrasi web atau command bootstrap khusus. Jangan gunakan demo seeder.
Gunakan terminal privat, `php artisan tinker`, lalu tempel closure berikut. Password
diminta lewat hidden prompt, bukan argumen shell/source/history. Jangan aktifkan
session recording yang merekam input rahasia. Validasi gagal harus diperbaiki lalu
ulang; jangan simpan credential literal dalam snippet.

```php
(function (): void {
    $name = \Laravel\Prompts\text('Nama admin', required: true);
    $email = strtolower(trim(\Laravel\Prompts\text('Email admin', required: true)));
    $password = \Laravel\Prompts\password('Password baru (minimal 12 karakter)', required: true);
    $confirmation = \Laravel\Prompts\password('Konfirmasi password', required: true);
    \Illuminate\Support\Facades\Validator::make([
        'name' => $name, 'email' => $email,
        'password' => $password, 'password_confirmation' => $confirmation,
    ], [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(12)],
    ])->validate();
    \App\Models\User::query()->create([
        'name' => $name, 'email' => $email, 'password' => $password,
        'role' => \App\Enums\UserRole::UNIVERSITY_ADMIN,
        'faculty_id' => null, 'study_program_id' => null, 'is_active' => true,
    ]);
    echo "Admin dibuat. Verifikasi login melalui HTTPS.\n";
})();
```

User password memakai cast hashed existing. Jangan mencetak model/password.
Akun bootstrap ini dibuat langsung, bukan melalui UserService, sehingga catat
pelaksana/waktu pada log perubahan operator tanpa credential. Pengguna berikutnya
dikelola melalui Manajemen Pengguna dengan audit normal. Jangan gunakan factory.

## Migration, rollback dan integrity

Tidak ada migration baru pada Phase 10. FK/unique existing melindungi slug
Fakultas/Prodi, (study_program_id, code), (curriculum_id, semester_number) dan
attachment Course per Curriculum. Beberapa FK memakai cascade; jangan hard-delete
master data melalui SQL. Scope nullable pada user tidak memberi akses global.

Snapshot migration backfill course_code/course_name lalu memberlakukan NOT NULL.
Data sumber hilang/tidak valid dapat menghentikan migrasi; lakukan preflight pada
salinan DB, backup dan hentikan writer sepanjang kedua tahap. DDL MySQL dapat
implicit commit. Jangan menganggap seluruh deployment transactional. Down snapshot
migration menghapus identitas historis; jangan menjalankan rollback membabi buta.

Satu published per Prodi dijaga service dengan lock parent dan transaksi, bukan
unique index. Suite SQLite menguji behavior/stale state; kontensi concurrency
MySQL nyata harus diverifikasi pada staging. Rollback release memerlukan strategi
kompatibilitas kode/schema; bila harus restore, pulihkan DB dan file dari backup
konsisten sambil menahan writer. Jangan menimpa history published/archived.

## Logging, security dan release gate

APP_DEBUG=false wajib; detail exception hanya untuk operator pada log terbatas
akses. daily/warning dengan retensi adalah rekomendasi, bukan perubahan config
lokal. Hindari password/token/PDF pada log; pantau kapasitas serta akses log.

Jangan jalankan test di production. CI/development memakai SQLite :memory: dan
RefreshDatabase, dengan config cache dibersihkan dahulu. PHPUnit override env
bukan perlindungan terhadap cached config dari lingkungan lain.

Periksa source control dan history untuk secret sebelum push/release. Audit Phase
10 pada workspace tanpa .git tidak dapat membuktikan isi commit/history. .env.*, DB
SQLite, runtime private uploads, logs/cache dan dependency artifacts harus tetap
ignored. Jika secret pernah committed, hapus dari distribusi dan rotasi credential.

Lakukan checklist release dan manual QA. Visual browser dan load benchmark belum
terverifikasi otomatis; engineering complete tidak berarti telah deployed.

## Homepage monitoring / SK / Monev reminder release

Backup database and `storage/app/private-documents` together before migration.
Deploy the additive document_type migration in maintenance mode before serving new
code. Existing files are not moved; existing rows default to curriculum documents.
No migrate:fresh on development/production. Test migrations on an isolated database.
Legacy curricula remain readable; editable versions must complete ratified_at,
HTTP/HTTPS URL and SK before save/submission. Never fabricate legacy SK or dates.
SK is internal-only; no storage:link or public storage URL is needed.

Upload SK uses PDF content/MIME + extension validation, maximum 10 MiB (10,240 KB).
For individual SK uploads, verify the effective per-file limit and allow multipart
overhead. Apply the larger BR-14-19 request limits to the Monev candidate. DB mutation/audit rollback
compensates a new file using DocumentService. DB/filesystem are not one atomic
transaction: crashes or cleanup failure require operator reconciliation of private
orphan files. Errors are logged; no public URL is created.

Configure the Laravel scheduler on the server; it is not configured by deployment
of this source alone. Example Linux cron (replace paths and runtime user):

```cron
* * * * * cd /var/www/simkur && /usr/bin/php artisan schedule:run >> /var/log/simkur-scheduler.log 2>&1
```

The command `php artisan curriculum:send-monev-reminders` is registered daily at 08:00 Asia/Makassar (00:00 UTC) with overlap protection. Verify
`php artisan schedule:list` on the target after config:cache. The server cron
continues invoking schedule:run every minute regardless of server timezone.
Use an application-owned cache store for scheduler locks.
Monitor scheduler exit/logs; no emails, queue worker, or external messaging needed.

A manual run is supported and creates real notifications: run it only deliberately.
A missed run catches up on due open obligations without reports. Existing deliveries protect each recipient and obligation across version changes. A failure rolls back the affected Prodi transaction. Keep delivery evidence and notification history in the same backup set.

Rollback to code without SK visibility checks is unsafe while SK records exist.
Keep access closed and restore a consistent backup or retain the protection.

## Runbook upgrade instalasi cPanel existing (Phase 12D)

Tidak ada akses hosting/deployment dari audit ini. MySQL adalah target dalam
technical spec; engine/version hosting harus dibuktikan operator. Hasil lokal
MySQL 8.0.30 tidak mengesahkan MariaDB atau versi hosting lain.

1. Tutup release gate dependency pada [laporan Phase 12D](PHASE-12D-VALIDATION.md).
   Jangan menjalankan composer update di hosting. Build/test artifact dari lockfile
   yang sudah disetujui pada CI/local, dengan Node 24 dan `npm ci && npm run build`.
2. Catat commit/release yang berjalan, versi PHP CLI/FPM, engine/version database,
   lokasi document root, private storage, cron existing, konfigurasi efektif dan
   `php artisan migrate:status`. Jangan mencetak password/APP_KEY ke tiket/log.
3. Tetapkan maintenance window dan hentikan writer aplikasi/scheduler sesuai
   prosedur operator. Buat backup konsisten database + semua PDF/SK privat +
   konfigurasi termasuk APP_KEY existing, disimpan terenkripsi di luar web root.
   Uji restore backup ke lingkungan disposable, cocokkan jumlah/fingerprint data
   dan hash file serta download terotorisasi sebelum menyatakan backup valid.
4. Siapkan release code/vendor/asset; `composer install --no-dev --prefer-dist
   --optimize-autoloader` dari lockfile, `composer check-platform-reqs --no-dev`.
   Jangan copy `.env` lokal, SQLite, akun demo, storage QA atau PDF demo.
   Jangan run seeder atau key:generate: **APP_KEY produksi existing harus tetap**.
5. Pertahankan storage production antar release. Public document root harus
   `project/public` atau arrangement ekuivalen yang benar-benar diverifikasi.
   Tidak perlu storage:link untuk PDF; `storage/app/private-documents` tidak boleh
   mendapat alias HTTP. storage dan bootstrap/cache writable tanpa chmod 777.
6. Verifikasi APP_ENV=production, APP_DEBUG=false, APP_URL HTTPS benar,
   APP_TIMEZONE=Asia/Makassar, koneksi DB/DB_URL, session/cookie dan cache shared.
   Verifikasi batas PDF 10 MiB per berkas, 60 MiB konten Monev, dan overhead multipart
   pada PHP web serta seluruh proxy. Pertahankan interpretasi zona timestamp lama.
7. Rehearse migration pending pada clone backup, termasuk migration snapshot,
   nullable metadata dan `documents.document_type`; periksa record lama/FK/file.
   Baru dengan approval operator jalankan `php artisan migrate --force --no-interaction`
   pada maintenance. Jangan migrate:fresh, db:wipe, rollback otomatis atau backfill
   SK/tanggal palsu. Legacy approved dapat terlihat namun publication diblokir
   readiness; perlu tindak lanjut operator, bukan bypass Policy/state.
8. Pada release yang benar jalankan `config:cache`, `route:cache`, `view:cache`.
   `optimize:clear` dapat menghapus cache/locks aplikasi: koordinasikan dengan
   scheduler, limiter dan traffic; jangan flush shared cache aplikasi lain.
   Restart proses persisten bila ada, verifikasi konfigurasi dan `schedule:list`.
9. Periksa cPanel Cron Jobs **sebelum** menambahkan entri: jangan duplicate.
   Satu entry setiap menit `cd /path/app && /path/php artisan schedule:run >>
   /private/path/scheduler.log 2>&1`, PHP CLI sesuai versi aplikasi dan user tepat.
   Periksa next execution 08:00 WITA (00:00 UTC), cache locks dan log write access.
   Pantau eksekusi alami dan notifikasi pada target; command Monev manual membuat
   notifikasi nyata, jangan menjalankannya sebagai probe tanpa persetujuan.
10. Smoke test login/logout, empat role/scope, read-only publik, approval/publication,
    private PDF, public ordinary PDF, larangan public SK, Notification Center dan
    cooldown. Periksa log tanpa menampilkan trace ke pengguna. Buka traffic setelah
    operator menyetujui. Tidak ada langkah ini dijalankan pada hosting oleh agent.

### Rollback terkoordinasi

- Code: kembali ke artifact commit known-good yang kompatibel dengan schema/data.
  Jangan kembali ke kode yang dapat mengekspos SK atau memberi Kaprodi hak publish.
- Asset: pulihkan asset/manifest dari release code yang sama, bukan campuran versi.
- Konfigurasi: pulihkan konfigurasi aman dan APP_KEY yang sama; rebuild config cache.
- Database: Git revert tidak membatalkan schema/data. Additive schema dapat tetap
  dipertahankan bila kompatibel. Jangan migrate:rollback tanpa penilaian kehilangan
  metadata. Restore backup hanya dengan approval, writer dihentikan, dan dampak
  kehilangan write setelah backup disepakati.
- Private storage: restore pasangan DB/PDF konsisten; cocokkan file referensi dan
  hash. Reconcile orphan secara terbatas, jangan menghapus file massal berdasarkan
  asumsi. DB/filesystem tidak memiliki satu transaksi atomic.

Rollback rehearsal lokal pada database disposable bukan bukti backup hosting sudah
bisa dipulihkan. Simpan checklist/operator/timestamp aktual di tiket deployment.

## Phase 12D recovery gate

Browser QA must use tests/browser-qa-server.php with a pre-created canonical
storage/logs/qa-runs directory and its isolated DB/private files/temp/session/cache.
Do not rely on LARAVEL_STORAGE_PATH alone with PHP built-in server (GPCS).
Keep incident evidence and the two authorized quarantined PDFs; do not delete them.
The approved Phase 12D lockfile includes Laravel 13.44.1. The 4 December audits
on that lockfile found zero advisories with and without development packages.
See PHASE-12D-VALIDATION.md for the advisory ranges and regression evidence.
Hosting-specific backup, migration and smoke-test approval remain required.

Caution: `schedule:list` is NOT read-only when scheduler mutexes use database cache.
It can acquire/release cache_locks and change the physical SQLite file even with
identical rows before/after. During QA, isolate the console database AND cache
before application bootstrap; the browser launcher does not guard arbitrary CLI
commands. A non-persistent cache checks registration only, not real runtime locks.
Production lock inspection must be included in the operator-approved procedure.
The 29 November recovery comparison FAILED for this reason. The separately authorized
post-quarantine comparison on 4 December PASSED, with its original baseline preserved.

Use `php tests/qa-console.php <absolute-QA-run> schedule:list` (or route:list /
package:discover) for local inspections. Its allowlist rejects schedule:run. Composer
security updates must use --no-scripts, followed by isolated discovery and review of
required asset publication; do not invoke composer setup/test scripts against local
data. Run PHPUnit suites sequentially unless independently isolated filesystem roots
are supplied; concurrent Storage::fake directories collide. Recheck current advisory
feeds at release time, even when a previous audit was clean. Hosting database version,
backup restore rehearsal and live smoke testing remain operator release gates.

# DEVELOPMENT-PLAN --- Dashboard Kurikulum UNG

## Phase 14H.1 — persiapan lokal selesai

[Persiapan rilis gabungan](PHASE-14H-COMBINED-RELEASE-READINESS.md) mencakup catatan rilis, inspeksi, deployment dan pemulihan. Phase 14A–14G dan 15A–15G selesai sesuai penerimaan lokal. Phase 15E dan 15G berstatus COMPLETE WITH DOCUMENTED LIMITATION. Phase 14H.2 menunggu izin inspeksi pemilik. Phase 16 memerlukan keputusan terpisah.

## Phase 15G - integrasi dan validasi

Aturan BR-15-13 sampai BR-15-20 berlaku pada kandidat lokal. Validasi memakai basis data sekali pakai, berkas sintetis, dan baseline SQLite pengembangan pascamigrasi yang dicatat oleh pemilik. Penerimaan perangkat mengikuti keputusan R2 dan R3. [Validasi Phase 15G](PHASE-15G-VALIDATION.md)

## Phase 15F - penyempurnaan alur internal

Kandidat lokal mencakup perlindungan HTML internal setelah Keluar, Tahun Berlaku wajib untuk pekerjaan akademik baru, dan navigasi Semester sesuai versi. Persyaratan verifikasi dan hasil aktual dicatat terpisah. Android Chrome lulus 14/14 menurut pemilik. iOS Safari belum diuji karena perangkat tidak tersedia.

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## Phase 15D RPS dan versi kurikulum

Phase 15D menambahkan lampiran RPS PDF opsional pada penempatan mata kuliah, repositori terlingkup, unduhan, audit dan penyalinan mandiri saat pembaruan. Penampil PDF masuk Phase 15E dan memerlukan persetujuan terpisah. Validasi fase ini berlaku pada lingkungan lokal terisolasi.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Phase 15C ? Klasifikasi & Repositori

Perubahan lokal menambah klasifikasi PDF biasa, kompatibilitas riwayat, repositori publik dan internal, serta unduhan berdasarkan kebijakan bersama. Phase 15D memerlukan persetujuan terpisah. Validasi dan keputusan terbuka dicatat dalam laporan fase.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Phase 14G — Aturan final dan rehearsal upgrade

Pengembangan lokal mencakup pembatalan verifikasi, rekonsiliasi pengingat lama dan aturan publikasi Rekonstruksi setelah Minor selesai. Rehearsal dari `v1.3.0-workflow` memverifikasi backup sepadan, pemulihan dan upgrade dengan data sintetis. Phase 14H memerlukan persetujuan tersendiri dan verifikasi hosting. [Validasi Phase 14G](PHASE-14G-VALIDATION.md) · [Rehearsal upgrade](PHASE-14G-UPGRADE-REHEARSAL.md)

## Phase 14F — Pengingat dan pemantauan progres

Pengingat memakai kewajiban, bukti pengiriman atomik, dan kompatibilitas notifikasi lama. Progres internal, publik, dan inisialisasi historis LPMPP memakai siklus persisten. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Laporan, verifikasi dan publikasi

Implementasi lokal mencakup PDF privat, riwayat pengajuan dan keputusan, resolusi kaitan draf lama, penyelesaian Minor, serta publikasi dan pergantian siklus Rekonstruksi. Aturan BR-14-13 menetapkan penyelesaian Minor sebagai syarat publikasi Rekonstruksi. [Validasi Phase 14E](PHASE-14E-VALIDATION.md)

## Phase 14D — Siklus dan kewajiban

Phase 14D menambahkan siklus dengan tanggal pasti, kewajiban persisten, backfill konservatif, jadwal dalam ruang kerja, dan penjagaan publikasi berklasifikasi. Phase 14E menghubungkan verifikasi laporan dan penyelesaian siklus. Phase 14F mengalihkan pembaca jadwal dan pengiriman pengingat ke kewajiban. [Validasi Phase 14D](PHASE-14D-VALIDATION.md)

## Phase 14C — Pembaruan Kurikulum

Draft pembaruan, penyalinan akademik dan PDF privat, serta penggunaan kembali alur review dan publikasi dicatat di [validasi Phase 14C](PHASE-14C-VALIDATION.md). [Rencana Phase 14](PHASE-14-IMPLEMENTATION-PLAN.md) menetapkan tahap lanjutan sebelum rilis.

## Phase 12D - Final integration/readiness: BLOCKED

4 December 2026: authorized quarantine completed for the exact two incident PDFs;
41 legitimate private files remain. Eight approved security package updates applied;
composer.json unchanged. Original 15 advisory IDs resolved, but fresh audit reports
14 different production advisories for Laravel 13.40.0. Additional 13.43.0 update
requires approval; dry-run changes only that package. CLI inspection now uses a
guarded QA entry point; MySQL 8.0.30 contention/migration/rollback rerun PASS.
Full suite 817 tests / 8,913 assertions PASS; targeted 239 / 2,851 PASS.
Final SQLite/table/schema/41 private files/2 quarantined PDFs match the baseline.
Pint and diff check PASS; security remains the blocker.
No commit, push, merge, tag, hosting access or deployment performed.
Evidence, exact limits and next actions: [PHASE-12D-VALIDATION.md](PHASE-12D-VALIDATION.md).


## Phase 12C - Faculty Manual Curriculum Reminder Notifications

Implementasi pengingat internal manual pada branch phase12c-faculty-reminder-notifications:
form/POST, penerima berscope, shared readiness, cooldown24h, audit dispatch history,
Notification Center serta safe target resolver. Tidak ada migration/dependency,
email/WhatsApp/SMS, perubahan workflow/public monitoring/Monev otomatis.
Database testing tetap SQLite :memory: fail-fast sebelum provider/migration.
Browser QA wajib memakai salinan SQLite terpisah; database development/tabel dan
private PDF dibandingkan hash sebelum/sesudah. testing-best-practices tidak tersedia;
konvensi PHPUnit existing digunakan sesuai izin pengguna.


Validasi 28 November 2026: targeted Phase 12C 36 tests / 236 assertions PASS;
regresi terkait 170 tests / 1.488 assertions PASS (sebelum tiga tambahan test
boundary/form); full suite final 800 tests / 8.530 assertions PASS. Pint dan
`git diff --check` PASS. Test PublicFaculty diperbaiki agar expected title escaped
benar dan memakai fixture berapostrof deterministik, bukan mengubah output aman.
Browser Chrome headless: 1440/1024/768/390/360, form/validation/send/cooldown/history,
Notification Center dan named target, cross-Faculty403, duplicate POST422. Semua
mutasi browser pada salinan SQLite QA. Development DB SHA-256 tetap
`8f58e679e804b345ec875ad99a6d8dcc27fb9210de6020baf0ba703aa7cf5644`;
seluruh fingerprint tabel dan 35 file privat sama. Tidak ada aset frontend berubah,
sehingga build tidak diperlukan. Concurrency engine produksi belum diuji; tests
SQLite tidak membuktikan perilaku row locks produksi. Tidak commit/push/merge/deploy.

## Phase 12B - Faculty Curriculum Completeness Monitoring

Faculty completeness monitoring tersedia pada route existing dan detail Prodi
read-only. Shared readiness, representatif deterministik, semua versi pengembangan,
summary distinct Prodi, pagination, scope dan document security dipertahankan.
Tidak ada schema/dependency/workflow mutation baru. Phase 12C dilanjutkan pada kontrak di atas.
Database safety guard Phase 12A tetap wajib sebelum tests; QA browser memakai
salinan SQLite privat, development tidak diseed/mutasi.

Validasi 28 November 2026: Phase 12B 25 tests / 268 assertions PASS; regresi
terarah 199 tests / 2.549 assertions PASS sebelum perbaikan encoding/check scope
terakhir; full suite final 764 tests / 8.294 assertions PASS (baseline 739/8.024).
Pint, git diff --check dan npm build Node 24.22.3 PASS. Warning fontaine optional
existing tidak memerlukan dependency baru. Headless Chrome memeriksa
1440/1024/768/390/360, ringkasan, tabel scroll internal, filter, empty state,
metadata/checklist dan catatan panjang pada salinan SQLite privat. Tidak ada
overflow halaman. Scope silang menghasilkan 403.

Guard isolation tetap aktif; 6 guard tests / 27 assertions PASS sebelum testing.
Fingerprint semua tabel dan hash 35 file privat tidak berubah setelah tests/QA.
SHA-256 database development sebelum/sesudah:
8f58e679e804b345ec875ad99a6d8dcc27fb9210de6020baf0ba703aa7cf5644.
Tidak ada reseed/migration pada development. Query growth diuji pada 1 vs 15 Prodi
serta lebih dari 200 versi. Ini bukan load test database production.
Testing-best-practices tidak tersedia; memakai conventions PHPUnit existing
sesuai izin pengguna. Tidak ada commit/push/merge atau implementasi Phase 12C.



## Phase 12A - Kontrak aktif

Phase 12A memindahkan publikasi dari Kaprodi ke Admin Universitas, menambah
antrean/detail read-only, revision notes, status labels dan notifikasi terkait.
Reuse status/schema, readiness, transaction, mutex StudyProgram dan DocumentService.
Approved lama masuk antrean, subject to readiness; published/archived dan aktor
historis tidak direwrite. Tidak ada migration atau publikasi otomatis. Data legacy
incomplete memerlukan tindak lanjut terpisah; tidak ada unlock baru dalam fase ini.
Phase 12B monitoring completeness tersedia; Phase 12C manual reminder mengikuti kontrak di atas.

Ketentuan ini menggantikan publikasi oleh Kaprodi pada uraian historis Phase 7H.



## Phase 11 — Curriculum Monitoring Revision — COMPLETE

Revisi dosen diizinkan setelah engineering completion Phase 1–10. Branch kerja:
phase-11-monitoring-revision, tanpa merge ke main. Monitoring publik read-only
tersedia pada /monitoring-kurikulum. Satu baris per Prodi aktif di Faculty aktif,
current published saja; archived tetap melalui halaman versi/detail existing.
Tabel enam kolom dipakai juga pada dashboard Faculty sesuai scope, dengan status
versi terbaru tambahan dan pagination 15 agar seluruh Prodi dapat dimonitor.

year dipakai kembali sebagai tahun versi/perbaikan. Migration additive nullable
ratified_at DATE dan external_document_url VARCHAR(2048) mempertahankan data lama.
approved_at tetap timestamp workflow; pengesahan resmi tidak diinfer darinya.
Monev dihitung +2/+4 tahun, date-only inklusif, leap-day tanpa overflow. URL hanya
HTTP/HTTPS, diperiksa saat input dan render, escaped dengan noopener noreferrer.
Dokumen tetap private dan download memakai route terkontrol existing.

Form metadata Admin Prodi, audit/transaction/lock dan Policy existing dipakai ulang.
Edit hanya own-Prodi draft/revision; public/role lain tidak mendapat mutation baru.
Tidak ada reminder, status workflow baru, job, analytics, API atau fitur Phase 12.

Validasi 11 November 2026: Phase 11 40 tests / 267 assertions PASS; regresi terkait
246 tests / 2.859 assertions PASS; full suite 637 tests / 5.900 assertions PASS
(baseline 597 / 5.632). Pint dan syntax public.js PASS. Migration diverifikasi
melalui RefreshDatabase pada SQLite :memory:, tidak dijalankan ke DB lokal.
Test ikhtisar Faculty yang sebelumnya membatasi 10 row diperbarui secara eksplisit
untuk pagination 15; assertion scope dan jumlah query konstan dipertahankan.

Visual browser QA belum dilakukan karena capability browser lokal tidak tersedia.
Tabel memakai scroll wrapper dan teks wrapping; menu publik beralih pada 1200px.
Sebelum deploy lakukan backup DB/PDF, migration normal dan smoke/visual QA sesuai
DEPLOYMENT.md. Mengisi metadata monitoring pada published/archived yang sudah
terkunci tidak disediakan; koreksi historis memerlukan keputusan terpisah.

## Catatan urutan implementasi aktual

Daftar fase di bawah adalah rancangan awal, bukan status pelaksanaan aktual.
Urutan pengembangan yang disepakati kemudian: Phase 1–4 foundation/policies/workflow,
Phase 5A–5D authentication/authorization/shell/dashboard, Phase 6A–6E master data
dan snapshot historis, Phase 7A–7I pengelolaan/workflow/history Curriculum,
serta Phase 8A–8H portal publik dan integrasi/hardening.

Phase 8A–8H telah diimplementasikan: homepage, Faculty/Prodi directory/detail,
versi/detail Curriculum, struktur snapshot Semester/Course, private-storage mediated
public PDF download dan search/filter snapshot. Integrasi dibuktikan feature tests;
visual desktop/mobile belum diverifikasi karena capability browser tidak tersedia.
Route production dan batas visibilitas kanonis tercatat di SITEMAP/TECHNICAL-SPEC.
Phase 9/10 engineering COMPLETE; hasil dan batas verifikasi tercatat di bawah.
Standalone Course master public detail,
notification center, comparison, Excel, API, analytics, advanced search serta
CPL/CPMK tetap ditunda. Phase 15D menyediakan RPS opsional, dan penampil PDF berada pada Phase 15E. Butir roadmap lama tidak otomatis menjadi fitur selesai.

## Phase 0 --- Foundation

1.  Pastikan Laravel 13 berjalan.
2.  Buat folder `docs/`.
3.  Simpan seluruh dokumentasi sebagai source of truth.
4.  Siapkan `.env` dan MySQL.
5.  Konfigurasi authentication.
6.  Buat enum role/status/course type.

## Phase 1 --- Database

1.  Migration faculties
2.  Migration study_programs
3.  Migration users
4.  Migration curricula
5.  Migration semesters
6.  Migration courses
7.  Migration curriculum_courses
8.  Migration documents
9.  Migration curriculum_reviews
10. Migration notifications
11. Migration audit_logs
12. Foreign keys/index/constraints

## Phase 2 --- Models

Buat model dan relationship: - Faculty - StudyProgram - User -
Curriculum - Semester - Course - CurriculumCourse - Document -
CurriculumReview - Notification - AuditLog

## Phase 3 --- Authorization

1.  UserRole enum
2.  Policies
3.  Role middleware jika diperlukan
4.  Scope helper/query scopes
5.  Feature tests authorization

## Phase 4 --- Public Portal

Urutan: 1. layout/navbar/footer 2. homepage 3. faculty list/detail 4.
prodi list/detail 5. curriculum detail 6. semester detail 7. course
detail 8. search 9. document download 10. history

## Phase 5 --- Admin Prodi

1.  dashboard
2.  curriculum list
3.  create/edit
4.  semester management
5.  course management
6.  document management
7.  submit validation
8.  pengajuan
9.  history
10. notification

## Phase 6 --- Kaprodi

1.  dashboard
2.  submission list
3.  review detail
4.  revision
5.  approve & request publication (publikasi oleh Admin Universitas sejak Phase 12A)
6.  history
7.  notifications

## Phase 7 --- Faculty Admin

1.  dashboard
2.  prodi list
3.  curriculum monitoring
4.  history

## Phase 8 --- University Admin

1.  dashboard
2.  faculty CRUD
3.  prodi CRUD
4.  users CRUD
5.  global monitoring
6.  audit
7.  settings

## Phase 9 --- Hardening

-   file security
-   validation
-   authorization audit
-   transaction audit
-   error handling
-   responsive QA
-   accessibility QA
-   performance review

## Phase 10 --- Testing

Run: - unit tests - feature tests - authorization tests - workflow
tests - upload/download tests - public visibility tests - publication
uniqueness tests

## Definition of Done

Feature dianggap selesai jika: - sesuai PRD - sesuai permissions -
sesuai UI-SPEC - business rule bekerja - test relevan lulus - tidak
menambah scope tanpa persetujuan - dokumentasi diperbarui jika ada
perubahan arsitektur

## Phase 9 aktual — COMPLETE

Primary brand publik/internal/login berubah ke maroon melalui shared brand.css.
Semantic info/success/warning/danger tetap terpisah. Perbaikan mencakup action
hapus/review, flash success, wrapping kontrol, error-field association dan pending
form recovery saat pageshow. Tidak ada perubahan domain, migration atau dependency.
Validasi akhir: 591 tests / 5.603 assertions PASS; Pint PASS; syntax JS PASS.
Baseline sebelumnya: 586 tests / 5.553 assertions. Verifikasi visual desktop/mobile
belum dilakukan karena capability browser tidak tersedia; source/HTTP tests bukan
visual verification. Hasil Phase 10 dicatat pada bagian berikut.

## Phase 10 aktual — COMPLETE (engineering / release preparation)

Validasi 8 Oktober 2026: baseline 591 tests / 5.603 assertions; final **597 tests /
5.632 assertions PASS**. ReleaseReadinessTest: 6 tests / 29 assertions PASS.
Critical regression: 589 tests / 5.601 assertions PASS, termasuk internal,
authorization, workflow, snapshot, public portal dan Phase 9 UI. Pint PASS;
node --check public/internal.js dan public/public.js PASS.

README diganti dengan panduan proyek. DEPLOYMENT.md dan RELEASE-CHECKLIST.md
mencakup environment production, initial admin via hidden terminal prompts,
storage private, backup, upload limits, migration, release dan manual QA.
Seeder demo menolak production/staging sebelum write. phpunit.xml memaksa
testing/SQLite :memory: serta cache/session array; tests tidak untuk production.
.env.example tidak mengandung credential nyata; .env.* di-ignore kecuali template.
Runtime private documents telah dicakup storage/app/.gitignore.

config:cache, route:cache, view:cache dan optimize:clear PASS. Verifikasi memakai
CACHE_STORE=array sementara agar tidak flush cache database lokal. Config/route
cache dibersihkan kembali. Tidak ada perubahan .env lokal, schema, dependency,
authorization atau workflow. Route audit: 78 route, tanpa duplicate names,
duplicate method/URI/domain atau debug/test endpoint. Runtime debug call tidak
ditemukan. Scan source/config/docs yang tersedia tidak menemukan credential
produksi literal; credential contoh hanya demo/factory yang dibatasi penggunaannya.

Status proyek: **ENGINEERING COMPLETE**, bukan klaim sudah deployed. Workspace
tidak memiliki metadata Git: audit tracked files/history belum dapat dilakukan.
Browser capability tidak tersedia; visual desktop/mobile QA menjadi checklist
operator. Hosting/HTTPS/permissions/backup restore, engine database production,
concurrency nyata dan load testing harus diverifikasi di lingkungan tujuan.
Tidak ada remote deployment atau fitur post-MVP yang dikerjakan.

## Phase 11.1: Curriculum Management UI Restructure

Revisi navigasi Admin Prodi: tabel sepuluh kolom dengan tanggal pengesahan dan Monev existing, tombol Semester/Dokumen terpisah, assignment melalui semester, serta penghapusan semester kosong dari halaman edit dengan konfirmasi. Sidebar master Course dipertahankan; tautan beranda sidebar dan Reset daftar kurikulum dihapus.

Tidak ada migration, dependency, perubahan Policy, workflow, visibilitas publik, atau rumus Monev. Filter semester pada route assignment existing dibatasi pada curriculum yang telah diotorisasi. Pengujian mencakup posisi aksi, semester terpilih, penolakan lintas kurikulum, navigasi read-only status terkunci, dan halaman publik tanpa kontrol mutation. Verifikasi visual desktop/mobile masih memerlukan browser.


## Revisi disetujui: homepage monitoring, SK dan reminder Monev

Kontrak ini menggantikan ketentuan fase sebelumnya mengenai metadata opsional,
dokumen tanpa jenis, dan belum adanya reminder. Homepage menampilkan monitoring
current published per Prodi aktif/Faculty aktif, dengan pagination dan kolom Fakultas.
Route monitoring lama dipertahankan untuk kompatibilitas, tanpa menu navbar.
Tanggal pengesahan dan URL HTTP/HTTPS wajib saat create/edit; data lama tetap nullable.
SK PDF privat wajib pada create/edit tanpa SK, dan pada submission bersama dokumen
kurikulum biasa serta semua prasyarat existing. SK tidak dipublikasikan.
Reminder in-app harian +2/+4 tahun ditujukan kepada Admin Prodi, Kaprodi dan Admin
Fakultas aktif terkait. Hanya current published di unit aktif; dua milestone dikirim
masing-masing sekali, termasuk catch-up. Tidak ada perubahan status workflow.

### Validation monitoring revision ? 19 November 2026

Implemented homepage monitoring, required date/URL, internal SK document type,
private transactional upload with rollback compensation, and daily in-app Monev
reminders. No status transition or role permission changes. Compatibility URL
retained. Tests use existing PHPUnit conventions because testing-best-practices
skill is unavailable and the user explicitly authorized this fallback.

Targeted public/metadata/reminder/notification/readiness suite: 100 tests, 748
assertions. Full suite: 709 tests, 6,854 assertions. Pint and Node 24 frontend build
pass. Headless Chrome QA covers homepage widths 1440/1024/768/390/360, internal
form and notifications at 1440/390, and server-rendered validation errors.
No page-level overflow; narrow monitoring tables scroll internally.

Migration verified on isolated test/QA SQLite only, not development DB. Server
scheduler installation and production-engine concurrency validation remain
operator deployment checks. No commit, push or merge performed by this task.

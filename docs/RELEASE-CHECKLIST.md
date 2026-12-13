# Release checklist dan manual QA

## Phase 14H.1 — keputusan rilis gabungan

- [x] Identitas kandidat, dua lock, audit terkini, platform lokal, 39 aturan, inventaris aset dan integritas pengembangan diperiksa. [Catatan rilis dan gerbang keputusan](PHASE-14H-COMBINED-RELEASE-READINESS.md)
- [x] Bukti historis regresi R3 dan rehearsal gabungan berlaku untuk implementasi yang sama. Penundaan iOS Safari disetujui pemilik.
- [ ] Dapatkan izin 14H.2 dan bukti [preflight](PRODUCTION-PREFLIGHT-RUNBOOK.md) termasuk PHP web, kapasitas, kasus LPMPP dan cron.
- [ ] Verifikasi SHA dan tag resmi, perubahan Git, audit ulang, izin Phase 16, jadwal, penanggung jawab dan batas waktu pemulihan.
- [ ] Hentikan semua penulis dan buktikan [backup sepadan dan restore terisolasi](PRODUCTION-RECOVERY-RUNBOOK.md) sebelum mengganti sumber.
- [ ] Ikuti [runbook deployment](PRODUCTION-DEPLOYMENT-RUNBOOK.md) untuk migrasi, integritas data, kedua lokasi aset, cache, izin, uji empat role dan pemulihan scheduler.
- [ ] Catat hasil akses publik, logout, eksekusi alami 08.00 WITA, pengiriman dan deduplikasi secara terpisah. Produksi tetap **NO-GO** pada 14H.1.

## Gerbang alur internal Phase 15F

- [ ] Verifikasi laporan Keluar pada produksi selama validasi yang diotorisasi, termasuk cookie/proxy efektif, sesi lama, Back/Forward dan seluruh role.
- [ ] Inventaris versi Approved lama tanpa Tahun Berlaku sah. Gunakan aksi LPMPP terbatas pada kasus yang memenuhi syarat dan pertahankan persetujuan historis.
- [ ] Lakukan uji upgrade/pemulihan gabungan, smoke test seluruh role, dan verifikasi bukti scheduler produksi pada tahap yang diotorisasi.

## Gerbang kandidat Phase 15G

- [x] Penerimaan Android Chrome pada perangkat fisik lulus 14/14 menurut laporan pemilik, 13 Desember 2026. [Rekam penerimaan Android](PHASE-15G-R2-MOBILE-ACCEPTANCE.md#android-chrome-acceptance)
- [x] Tutup QA LAN R2. Aturan firewall sementara dihapus, port 8095 kosong dan baseline pengembangan pascamigrasi diverifikasi. [Bukti R2](PHASE-15G-R2-MOBILE-ACCEPTANCE.md#shutdown-and-integrity)
- [x] Selesaikan temuan Laravel Pint melalui pembaruan terbatas ke 1.32.2. Audit Composer produksi, Composer penuh, dan npm melaporkan nol advisori setelah pembaruan. [Bukti R3](PHASE-15G-R3-FINAL-CANDIDATE-VALIDATION.md)
- [ ] Ulangi audit produksi dan audit penuh dari lock final R3 pada waktu rilis. Keduanya melaporkan nol advisori dalam validasi lokal 12 Desember 2026 WITA. Periksa requirement PHP web dan CLI serta ekstensi efektif melalui proses rilis yang diotorisasi. [Bukti Composer R1](PHASE-15G-R1-SECURITY-REMEDIATION.md)
- [ ] Verifikasi akses dokumen langsung, perubahan klasifikasi, penarikan, retensi RPS dan koreksi tahun pada kandidat yang sama.
- [ ] Pastikan backup memuat seluruh disk privat, termasuk bukti RPS draft yang dilepas, dan verifikasi restore berpasangan dengan database.
- [ ] Periksa kapasitas, inventaris kasus historis dan berkas hilang, pengaturan web-PHP/proxy, aset manifest dan rencana pemulihan sebelum cutover. [Validasi Phase 15G](PHASE-15G-VALIDATION.md)

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## Gerbang penampil PDF Phase 15E

- [x] Rendering PDF dalam halaman lulus pada desktop Chrome, desktop Firefox, dan Android Chrome fisik sesuai kriteria penerimaan yang disetujui pemilik. [Bukti Phase 15E](PHASE-15E-MOBILE-VALIDATION.md)
- [ ] Verifikasi fallback keyboard dan unduhan, serta respons berkas hilang dan akses setelah logout.
- [ ] Verifikasi header efektif di hosting yang disetujui, khususnya framing same-origin, cache privat, HEAD, dan streaming RPS 10 MiB.
- [ ] Tinjau keamanan PDF unggahan dan perbarui bukti PDF.js hanya jika alternatif tersebut diotorisasi dan diperlukan.
- [ ] Dapatkan persetujuan terpisah untuk akses, migrasi, dan deployment produksi.

[Validasi Phase 15E](PHASE-15E-VALIDATION.md)

## Uji kompatibilitas lanjutan

- [ ] Uji Safari pada iPhone fisik. Status **NOT TESTED — DEVICE UNAVAILABLE**. Pemilik menangguhkan pengujian untuk kandidat ini dan kompatibilitas Safari masih belum terverifikasi. [Prosedur iPhone](PHASE-15G-R2-MOBILE-ACCEPTANCE.md#iphone-safari-acceptance)

## Gerbang RPS Phase 15D

Sebelum rilis gabungan, ulangi upgrade dan pemulihan dari tag produksi pada salinan disposable. Periksa batas unggahan efektif, kapasitas dan ketercakupan backup disk privat, kepemilikan setiap salinan versi, dan penolakan unduhan di luar lingkup. Selesaikan keputusan institusional tentang retensi draft dan penarikan darurat. Validasi ulang advisory npm pada Phase 15G. Phase 15D memerlukan persetujuan rilis gabungan sebelum perubahan produksi.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Phase 15C ? Gerbang kandidat gabungan

- [ ] Tinjau daftar privat pengecualian backfill dan bukti keberadaan berkas.
- [ ] Tentukan persetujuan klasifikasi riwayat dan proses penghentian akses darurat dengan audit sebelum cutover.
- [ ] Uji pemulihan database, dokumen privat, klasifikasi dan pengamanan unduhan pada staging yang disetujui.
- [x] Audit npm pada 14H.1 melaporkan nol advisori.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Phase 14H — Gerbang setelah validasi kandidat 14G

- [ ] Review hasil exact-tag upgrade, cadangan sepadan, pemulihan, konkurensi, browser dan keterbatasan kasus lama. Pemilik menilai Prodi produksi yang akan tertahan.
- [ ] Verifikasi SAPI web cPanel, batas multipart di seluruh jalur, respons kasus batas, waktu/memori, direktori temp dan kuota akun sesuai [panduan deployment](DEPLOYMENT.md).
- [ ] Verifikasi build dari lockfile. Periksa temuan `ws` pada Multiplex opsional dan pastikan akun web hanya menerima aset hasil build. [Validasi 14G](PHASE-14G-VALIDATION.md)
- [ ] Catat bukti smoke per peran dan eksekusi jadwal produksi rilis lama yang masih belum dikonfirmasi.
- [ ] Verifikasi ulang backup DB, berkas privat, konfigurasi dan aset yang dipasangkan. Siapkan jeda penulisan, penanganan data pascaperalihan, dan satu jadwal 08.00 WITA.
- [ ] Minta persetujuan terpisah untuk rilis, migrasi, peralihan scheduler dan verifikasi produksi.

## Phase 14F — Gerbang rilis scheduler dan resolusi

- [ ] Siapkan backup SQL dan penyimpanan privat, kemudian latih restore sepadan.
- [ ] Verifikasi migrasi Phase 14F dan peralihan satu scheduler 08.00 WITA, termasuk kompatibilitas tautan dan jumlah pemetaan ambigu.
- [ ] LPMPP meninjau daftar Prodi tanpa siklus dan memakai bukti SK dan publikasi yang mendukung setiap inisialisasi. Koreksi siklus yang sudah terbentuk memerlukan prosedur terpisah.
- [ ] Verifikasi batas unggah 10 MiB per PDF, enam berkas, agregat 60 MiB, overhead multipart, dan kapasitas temp/disk pada SAPI web cPanel dan seluruh jalur proxy.
- [ ] Pemilik proyek meninjau keputusan institusional yang masih terbuka dan menyetujui rilis secara terpisah. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Gerbang rilis laporan

- Konfirmasi kapasitas unggah web cPanel. Terapkan aturan BR-14-13 dan BR-14-14 serta prosedur LPMPP untuk bukti historis. [Aturan bisnis](PHASE-14-BUSINESS-RULES.md)
- Verifikasi pencadangan dan pemulihan bersama untuk riwayat laporan, keputusan, catatan penyelesaian, dan PDF privat.
- Latih tiga hasil Monev dengan data sintetis, termasuk revisi dan penolakan akses lintas scope. Rilis memerlukan fase lanjutan dan persetujuan tersendiri. [Validasi Phase 14E](PHASE-14E-VALIDATION.md)

- [ ] Publikasi pembaruan terkait Monev mewajibkan laporan terverifikasi. Phase 14D adalah tahap pengembangan lokal. Rilis menunggu verifikasi laporan, integrasi pengingat, rehearsal dan persetujuan rilis.
- [ ] Rehearsal additive, backup dan restore, identitas versi, pengecualian data lama, serta hasil konkurensi target tercatat.

Checklist operator untuk setiap deployment. Kotak kosong berarti belum diverifikasi
pada lingkungan tujuan; automated tests bukan bukti visual/server production.
Catat release ID, tanggal, operator, lingkungan/database engine dan hasil di tiket
release. Panduan teknis: [DEPLOYMENT.md](DEPLOYMENT.md).

## Release gate

- [ ] Full suite dan Pint PASS pada development/CI; catat jumlah tests/assertions.
- [ ] Config/route cache dibersihkan sebelum tests; SQLite :memory: terisolasi.
- [ ] Review source control/history untuk secret; scan file saat ini tidak membuktikan histori Git bersih.
- [ ] Tidak ada debug/test route atau runtime dd/dump/credential produksi hardcoded.
- [ ] Dependency terpasang dari lock; platform requirements target PASS.
- [ ] APP_ENV=production, APP_DEBUG=false, APP_URL benar dan HTTPS.
- [ ] APP_KEY unik instalasi tersedia; key lama dipertahankan pada upgrade.
- [ ] Database dan credentials benar, berbeda dari development/test.
- [ ] Backup database + private PDF + konfigurasi/key aman telah dibuat; restore teruji.
- [ ] Maintenance window/writer suspension dan rollback plan disepakati.
- [ ] Migrations selesai; snapshot backfill/preflight dan FK valid.
- [ ] Initial University Admin resmi siap; tidak ada akun/password demo.
- [ ] Tidak menjalankan demo seeders di production/staging atau mengganti APP_ENV untuk bypass.
- [ ] Web root menuju project/public; .env/source/vendor/storage/backup tidak dapat diakses web.
- [ ] storage/, bootstrap/cache/ dan private-documents writable oleh service user, tanpa 777.
- [ ] storage/app/private-documents persistent antar release dan tidak punya public alias/symlink.
- [ ] PHP/web server mengizinkan PDF 10 MiB + multipart overhead.
- [ ] config:cache, route:cache, view:cache PASS; kebijakan optimize:clear/flush cache aman.
- [ ] Log writable, akses terbatas, retensi diatur, debug off.
- [ ] Cookie secure/HttpOnly/SameSite dan proxy HTTPS benar; login/logout berfungsi.
- [ ] Asset CSS/JS tersedia; font atau fallback tampil; tidak ada console/network error.
- [ ] Public portal/search/PDF serta 403/404 diuji pada deployment.
- [ ] Manual QA berikut selesai; release disetujui operator.

## Manual QA — autentikasi dan role

Gunakan data uji staging, dua Fakultas dan dua Prodi, seluruh role. Jangan mengubah
kurikulum resmi production untuk menjalankan skenario destructive atau workflow.

- [ ] Guest menuju /admin diarahkan login; satu login internal untuk semua role.
- [ ] Login benar regenerasi session; salah password/inactive ditolak; throttle bekerja.
- [ ] Logout menutup session; user dinonaktifkan tidak dapat melanjutkan akses internal.
- [ ] Request mutation tanpa CSRF ditolak; production error tidak menunjukkan trace/SQL/path.
- [ ] University Admin kelola Fakultas/Prodi/pengguna; search/filter/pagination dan audit benar.
- [ ] Role/scope user dinormalisasi; forged scope tidak dipercaya; password tidak tampil.
- [ ] Admin tidak bisa menonaktifkan/demote diri sendiri.
- [ ] Faculty Admin hanya monitoring Fakultas sendiri, bukan master/content editor.
- [ ] Admin Prodi/Kaprodi hanya Prodi sendiri; direct URL cross-scope 403.
- [ ] University Admin global monitoring tidak mendapat izin edit konten kurikulum.

## Manual QA — pengelolaan dan workflow

- [ ] Admin Prodi CRUD yang diizinkan untuk Course; ownership tetap dan code unique per Prodi.
- [ ] Curriculum create/edit hanya draft/revision; server-owned fields tidak bisa dipalsukan.
- [ ] Semester number unique; perubahan metadata total semester tidak membuat child otomatis.
- [ ] Attachment Course memakai snapshot code/name; semester/SKS/type sesuai input valid.
- [ ] PDF valid <=10 MiB diterima; non-PDF/fake PDF/oversize ditolak dengan pesan jelas.
- [ ] PDF download aman; missing file controlled 404; tidak ada arbitrary path/public file URL.
- [ ] Upload/delete dokumen locked curriculum ditolak; draft/revision sesuai Policy.
- [ ] Submit membutuhkan metadata, semester lengkap, Course dan Document; status submitted.
- [ ] Kaprodi meminta revisi dengan catatan; Admin Prodi memperbaiki dan resubmit.
- [ ] Kaprodi approve -> approved; Admin Universitas mengonfirmasi publish -> published; Kaprodi tidak dapat publish.
- [ ] Publikasi baru mengarsipkan published sebelumnya di Prodi sama saja.
- [ ] Stale/repeated mutations ditolak; audit/notifikasi tepat, tidak berlipat.
- [ ] Published/archived terkunci; snapshot, child dan dokumen historis tetap utuh.
- [ ] Riwayat submission/review/publication dapat dibaca hanya pada scope yang benar.

## Manual QA — publik

- [ ] Homepage, Fakultas, Prodi dan versi kurikulum memakai data nyata dan empty state jelas.
- [ ] Hanya Fakultas/Prodi aktif dan published/archived terlihat; draft/revision/approved/submitted tersembunyi.
- [ ] Manipulasi nested ID/slug menghasilkan 404 tanpa kebocoran data.
- [ ] Semester/Course menampilkan snapshot historis; link PDF lewat streaming aplikasi.
- [ ] Search code/name, filter dan pagination tidak membocorkan scope nonpublik.
- [ ] Back/forward mempertahankan navigasi; active state/breadcrumb/link valid.

## Visual dan accessibility — belum diverifikasi otomatis

- [ ] Desktop, tablet dan mobile (misalnya 360 px) diuji pada browser nyata.
- [ ] Sidebar/topbar/menu mobile, focus keyboard, labels dan error association terbaca.
- [ ] Nama/email/deskripsi panjang membungkus; tabel scroll tanpa overflow seluruh halaman.
- [ ] Status selalu ada teks, brand maroon konsisten; danger berbeda dari primary.
- [ ] Empty/error/success state, pagination, pending form dan pageshow recovery benar.
- [ ] Kontras, zoom 200%, tombol sentuh dan download behavior nyaman digunakan.

## Operasional setelah release

- [ ] Log/error/response time/disk usage dipantau setelah smoke test.
- [ ] Jadwal backup DB + PDF, retensi dan drill restore ditetapkan.
- [ ] Load/performance testing pada kapasitas nyata dijadwalkan bila diperlukan.
- [ ] Concurrency database production dan publication locking diuji di staging.
- [ ] Hasil/tanggung jawab visual QA dan keterbatasan dicatat sebelum go-live.

Large-scale load benchmark bukan hasil Phase 10. Tidak ada deployment remote atau
verifikasi visual yang diklaim oleh HTTP feature tests.

## Gate update existing cPanel - Phase 12D

Evidence lokal, hasil concurrency, batas audit dan release notes:
[PHASE-12D-VALIDATION.md](PHASE-12D-VALIDATION.md). Kotak di bawah tetap untuk operator hosting.

- [ ] Tutup 14 advisory Laravel terbaru (4 Desember); patch delapan package awal selesai. Ulangi audit/test setelah update tambahan disetujui.
- [ ] Verifikasi engine dan versi database hosting; ulangi rehearsal pada versi yang sama.
- [ ] Catat commit lama/baru, hash asset, APP_KEY existing dan lokasi storage tanpa mencetak secret.
- [ ] Backup DB, seluruh private PDF/SK dan konfigurasi; drill restore pada lingkungan terpisah.
- [ ] `migrate:status` target diperiksa; migration document_type dan snapshot tidak diasumsikan sudah applied.
- [ ] Jangan copy SQLite/demo PDF/.env lokal; jangan jalankan demo seeder, tests atau migrate:fresh.
- [ ] APP_KEY existing dipertahankan; APP_TIMEZONE=Asia/Makassar; APP_DEBUG=false.
- [ ] Verifikasi web root public, file privat/.env/log/backup/source tidak dapat diakses HTTP.
- [ ] Periksa cron existing sebelum menambah/mengubah; satu schedule:run per menit, PHP CLI/path benar.
- [ ] `schedule:list` menunjukkan 08:00 WITA; pastikan log, cache lock dan next run benar.
- [ ] Smoke test empat role, konfirmasi publikasi, notifikasi/cooldown, public PDF dan larangan SK.
- [ ] Monitoring eksekusi scheduler alami; manual command hanya dengan persetujuan karena mengirim notifikasi nyata.
- [ ] Rollback code/asset/config/database/private-storage dibedakan dan disetujui sebelum maintenance.
- [ ] Operator menyetujui release setelah blocker ditutup; tag v1.3.0-workflow diperiksa ulang ketersediaannya.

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

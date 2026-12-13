# PERMISSIONS --- Dashboard Kurikulum UNG

## Lingkup Semester dan Tahun Berlaku

Semester tersedia melalui sidebar Admin Prodi. Route versi memeriksa kepemilikan Prodi. Perubahan semester dan Tahun Berlaku hanya diizinkan untuk Draft dan Revisi. Kaprodi dapat meminta revisi untuk versi Submitted. LPMPP dapat mengembalikan Approved historis yang memenuhi syarat ke Revisi untuk koreksi Tahun Berlaku dengan alasan, konfirmasi dan audit. Akses halaman dan berkas internal tetap memerlukan autentikasi dan otorisasi pada setiap permintaan.

Hanya LPMPP dengan akun Admin Universitas aktif dapat menarik akses publik PDF kurikulum atau RPS, atau memutuskan klasifikasi PDF kurikulum historis yang ambigu. Aksi memeriksa kepemilikan versi dan penempatan, status dan organisasi. Hak mengedit data akademik tetap pada alur Admin Prodi dan Kaprodi. SK dan bukti Monev tetap privat. [Aturan bisnis Phase 15](PHASE-15-BUSINESS-RULES.md)

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## Akses penampil PDF Phase 15E

Rute penampil dan konten inline memeriksa identitas dan izin pada setiap permintaan, termasuk HEAD dan GET dengan Range. PDF kurikulum biasa memakai akses publik efektif, termasuk kompatibilitas yang sah. RPS publik memerlukan pilihan Publik eksplisit dan penempatan aktif. Kurikulum terbit atau arsip pernah terbit serta organisasi aktif tetap menjadi syarat. Penampil internal memakai lingkup repositori yang dijelaskan di bawah. SK dan bukti Monev hanya dilayani melalui unduhan internal yang sudah berwenang.

[Validasi Phase 15E](PHASE-15E-VALIDATION.md)

## Akses RPS Phase 15D

Admin Prodi aktif hanya mengubah RPS milik Prodi aktifnya pada versi Draft atau Revisi di Fakultas aktif. Repositori dan unduhan internal menerapkan cakupan PDF kurikulum Phase 15C. Admin Prodi membaca versi sendiri. Kaprodi membaca versi Submitted, Published dan Archived milik Prodi sendiri. Admin Fakultas membaca versi Published dan Archived dalam Fakultas serta Prodi aktif yang berwenang. LPMPP membaca seluruh versi. Anonim hanya mengunduh RPS Publik pada versi terbit atau arsip pernah terbit, pada penempatan dan organisasi aktif.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Phase 15C ? Akses repositori dan PDF

Publik dapat mengunduh PDF biasa dengan izin publik atau kompatibilitas migrasi yang masih memenuhi syarat organisasi, kepemilikan, dan publikasi. SK hanya menampilkan metadata umum pada repositori publik. Repositori internal menyediakan akses Admin Prodi ke Prodi sendiri, Kaprodi pada Pengajuan serta riwayat Terbit dan Arsip Prodi sendiri, Admin Fakultas pada Terbit dan Arsip di unit aktif dalam Fakultas sendiri, dan LPMPP pada dokumen kurikulum universitas. Izin masing-masing rute review dan publikasi tetap berlaku. Hanya Admin Prodi dapat mengubah akses PDF biasa di Draft atau Revisi miliknya. Laporan dan lampiran Monev mengikuti izin pada detail laporan.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Phase 14G — Pembatalan verifikasi dan rekonsiliasi

Admin Universitas aktif dapat membatalkan penerimaan pengajuan terbaru sebelum publikasi atau penyelesaian menggunakannya. Admin Universitas aktif dapat merekonsiliasi notifikasi lama yang ambigu untuk kewajiban, Prodi dan penerima yang cocok. Kedua aksi memakai POST, revalidasi di dalam transaksi, dan audit. Riwayat pembatalan dapat dibaca bersama laporan oleh peran internal yang sudah berwenang untuk laporan tersebut. Payload notifikasi korektif memuat identitas kewajiban. [Aturan bisnis](PHASE-14-BUSINESS-RULES.md)

## Phase 14F — Resolusi acuan historis dan pemantauan

Admin Universitas aktif dapat menetapkan siklus pertama pada Prodi dan Fakultas aktif, dengan bukti kurikulum dalam Prodi, tanggal SK, alasan, dan konfirmasi. Policy diperiksa kembali dalam transaksi. Siklus yang telah tercatat memerlukan proses koreksi tersendiri. Admin Prodi, Kaprodi, dan Admin Fakultas membaca progres dan laporan sesuai scope Phase 14E. Pemantauan publik hanya memuat jadwal dan periode dari kewajiban tersimpan. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Akses laporan Monev

| Peran | Lihat riwayat dan unduh | Tindakan |
| --- | --- | --- |
| Admin Prodi aktif | Prodi penugasan | Kirim, unggah ulang setelah revisi, konfirmasi kaitan draf lama yang memenuhi syarat |
| Kaprodi aktif | Prodi penugasan | Review akademik melalui alur yang ada |
| Admin Fakultas aktif | Prodi aktif pada Fakultas aktif penugasan | Pemantauan |
| Admin Universitas aktif | Seluruh Prodi | Verifikasi atau minta revisi pengajuan terkini, publikasi akademik jika semua syarat terpenuhi |
| Publik | — | — |

Pengiriman dan pengaitan dilakukan pada Prodi dan Fakultas aktif. Setiap unduhan memeriksa pasangan Prodi, kewajiban, pengajuan, dan berkas. [Validasi Phase 14E](PHASE-14E-VALIDATION.md)

## Phase 14D — Akses siklus

Admin Prodi dan Kaprodi aktif membaca siklus Prodi penugasan. Admin Fakultas aktif membaca siklus Prodi aktif dalam Fakultas aktif penugasan. Admin Universitas aktif membaca seluruh Prodi. Admin Prodi memilih kewajiban aktif yang cocok saat membuat draft berklasifikasi. Publikasi Minor dan Rekonstruksi memerlukan laporan terverifikasi. Antarmuka Phase 14D hanya membaca siklus. Resolusi bukti oleh LPMPP dan verifikasi laporan mengikuti fase berikutnya. [Validasi Phase 14D](PHASE-14D-VALIDATION.md)

## Phase 14C — Pembaruan berscope

Admin Prodi aktif dapat melihat konfirmasi dan membuat draft pembaruan dari versi aktif Prodi sendiri. Informasi sumber, jenis dan alasan tersedia di ruang kerja dan detail internal sesuai kebijakan akses. Kaprodi meninjau pengajuan Prodi sendiri. Admin Universitas memegang kewenangan publikasi. PDF salinan mengikuti kendali akses dokumen versi tujuan, dan SK tetap privat.

## Phase 14B — Entri awal dan detail versi

Entri awal hanya untuk Admin Prodi aktif dengan penugasan valid dan tanpa kurikulum pada Prodinya. Kebijakan resource dan pemeriksaan ulang dalam transaksi melindungi penulisan. Detail, dokumen, pengeditan, review dan publikasi tetap mengikuti role, Prodi dan status yang berlaku. Unduhan laporan mengikuti [aturan bisnis Phase 14](PHASE-14-BUSINESS-RULES.md) saat fiturnya tersedia.

## Phase 12C - Permission tambahan terbatas

Hanya active faculty_admin dengan Faculty aktif boleh GET form/POST pengingat
untuk Prodi aktif sendiri. StudyProgramPolicy::view tetap dipakai. Penerima harus
active study_program_admin dengan study_program_id dan faculty_id sesuai unit;
ID penerima/pengirim dari request diabaikan. Kaprodi dan role lain bukan penerima.
Cross-Faculty/unit nonaktif ditolak 403; Curriculum yang tidak berada pada Prodi
target ditolak 404. Status/reason berubah ditolak validation error. Tidak memberi
izin edit/submit/review/publish/archive atau unduh SK kepada Admin Fakultas.
History dibatasi Prodi milik Faculty saat ini DAN snapshot faculty_id pengiriman.
Owner notifikasi tetap boleh membaca pesan lama; tautan aksi dihilangkan jika
role/scope berubah, target hilang, atau tidak lagi diizinkan Policy.


## Phase 12B - Faculty Curriculum Completeness Monitoring

faculty-admin.monitoring.* hanya active faculty_admin dengan Faculty tersimpan
yang masih aktif. Scope berasal dari User; faculty_id/study_program_id request
bukan scope authority. Hanya Prodi aktif milik Faculty tersebut, cross-scope dan
unit nonaktif ditolak 403. Detail tetap memakai StudyProgramPolicy::view dan
CurriculumPolicy::view. Role lain tidak mengakses area ini, termasuk University
Admin yang tetap memakai monitoring global sendiri. Tidak ada perluasan izin
unduh SK/dokumen privat; checklist hanya memeriksa record dokumen. Portal publik
terus menyembunyikan draft/submitted/revision/approved.


## Phase 12A - Kontrak aktif

Publikasi approved hanya untuk active university_admin, scope global. Kaprodi
hanya review/approve/request revision di Prodi sendiri. Admin Prodi tetap editor
scope sendiri pada draft/revision. Admin Fakultas tetap monitoring. Tidak ada
role baru atau perubahan izin edit. University Admin dapat mengunduh SK melalui
route privat publikasi dengan nested ownership; SK tidak pernah publik.

Ketentuan ini menggantikan publikasi oleh Kaprodi pada uraian historis Phase 7H.



## 1. Permission Matrix

Phase 11: monitoring publik hanya GET/HEAD, tanpa login, dengan current published
pada Prodi/Faculty aktif. Akses arsip melalui halaman versi existing tetap memakai
published/archived + kedua parent aktif, termasuk bagi user internal yang login.
Tanggal pengesahan dan external URL mengikuti CurriculumPolicy::update existing:
hanya Admin Prodi aktif, scope sendiri, status draft/revision. Role lain tidak
mendapat izin edit; workflow dan scope tidak berubah. Monitoring Faculty memakai
faculty_id authenticated user, mencakup seluruh Prodi sendiri via pagination.

  Fitur                    Prodi Admin   Kaprodi   Fakultas Admin   Universitas Admin
  ---------------------- ------------- --------- ---------------- -------------------
  View curriculum                    ✓         ✓                ✓                   ✓
  Create curriculum                  ✓        \-               \-                  \-
  Edit curriculum                    ✓        \-               \-                  \-
  Delete draft                       ✓        \-               \-                  \-
  Manage semester                    ✓        \-               \-                  \-
  Manage course                      ✓        \-               \-                  \-
  Manage document                    ✓        \-               \-                  \-
  Submit review                      ✓        \-               \-                  \-
  Review                            \-         ✓               \-                  \-
  Approve                           \-         ✓               \-                  \-
  Return revision                   \-         ✓               \-                  \-
  Monitor faculty                   \-        \-                ✓                   ✓
  Manage faculty                    \-        \-               \-                   ✓
  Manage Program Studi              \-        \-               \-                   ✓
  Manage users                      \-        \-               \-                   ✓
  Audit                             \-        \-               \-                   ✓
  Settings                          \-        \-               \-                   ✓

## 2. Scope

### Prodi Admin

-   `study_program_id` harus sama dengan curriculum.
-   Tidak boleh mengakses curriculum Prodi lain.

### Kaprodi

-   `study_program_id` harus sama dengan curriculum yang direview.
-   Tidak boleh mengedit isi curriculum.

### Admin Fakultas

-   `faculty_id` user harus sama dengan faculty curriculum/prodi.

### Admin Universitas

-   Global scope.
-   Global scope tidak berarti berhak mengedit isi curriculum Prodi
    dalam MVP.

## 3. Security

Authorization wajib dilakukan server-side menggunakan Policy/Gate.
Jangan mengandalkan: - hidden button, - disabled button, - URL
obscurity, - JavaScript, - menu visibility.

## 4. Policies

Minimal: - CurriculumPolicy - CoursePolicy - DocumentPolicy -
StudyProgramPolicy - UserPolicy

## 5. Sensitive Operations

Wajib authorization: - update curriculum - delete curriculum - submit -
approve - revision - publish - archive - upload document - delete
document - user management

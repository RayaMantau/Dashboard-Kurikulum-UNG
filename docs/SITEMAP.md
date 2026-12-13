# SITEMAP --- Dashboard Kurikulum UNG

## Aksi LPMPP Phase 15G

Repositori internal menghubungkan LPMPP ke bagian Akses Publik Dokumen pada detail publikasi versi. Path berikut memakai awalan `/university-admin/publikasi-kurikulum/{curriculum}` dan metode POST.

| Path | Aksi |
| --- | --- |
| `/dokumen/{document}/tarik` | Tarik akses publik PDF kurikulum |
| `/dokumen/{document}/klasifikasi` | Catat keputusan klasifikasi historis |
| `/mata-kuliah/{curriculumCourse}/rps/{rpsDocument}/tarik` | Tarik akses publik RPS |
| `/koreksi-tahun-berlaku` | Kembalikan Approved lama ke Revisi |

## Navigasi Semester Phase 15F

Sidebar Admin Prodi menautkan **Semester** ke GET `/admin/semester` (`admin.semesters.workspace`). Route tersebut memilih konteks dari ruang kerja Prodi dan membuka GET `/admin/kurikulum/{curriculum}/semester` (`admin.curricula.semesters.index`). Tautan versi eksplisit tetap tersedia melalui riwayat. Desktop dan drawer seluler menyorot Semester pada kedua route dan seluruh halaman pengelolaan semester versi tersebut.

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## Rute penampil PDF Phase 15E

Pada rute bersarang, nama `study-programs.curricula.documents.viewer`, `study-programs.curricula.rps.viewer`, `internal.documents.viewer`, dan `internal.rps.viewer` membuka penampil. Sufiks URL `/content` dan nama `.content` melayani PDF inline. Sufiks `/download` tetap melayani lampiran. Beranda kembali ke Kurikulum Aktif Terbaru, Mata Kuliah dan repositori kembali ke daftar, dan tautan dari detail internal kembali ke rute detail yang sesuai dengan peran.

[Validasi Phase 15E](PHASE-15E-VALIDATION.md)

## Rute RPS Phase 15D

Pengelolaan RPS ada pada halaman Edit Mata Kuliah di `admin.curricula.courses.edit`, dengan perubahan melalui `admin.curricula.courses.rps.*`. Aksi `study-programs.curricula.rps.download` memerlukan slug Prodi, kurikulum, penempatan, dan RPS. `internal.rps.download` memerlukan kurikulum, penempatan, dan RPS serta otorisasi sesi. RPS muncul dalam Repositori Dokumen yang ada dan dapat difilter dengan `type=rps`.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Navigasi dan rute Phase 15C

Header desktop dan seluler memuat Beranda, Mata Kuliah, dan Repositori Dokumen (documents.index, /repositori-dokumen). Masuk tetap terpisah. Repositori internal (internal.documents.index, /internal/repositori-dokumen) tersedia melalui sidebar, dengan unduhan internal kurikulum bertingkat. Kelola Dokumen Admin Prodi menyediakan PATCH visibilitas dan formulir penggantian PDF pada Draft atau Revisi. Rute Fakultas, Prodi, histori, monitoring dan unduhan publik bertingkat tetap tersedia.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Riwayat navigasi publik Phase 15B

Pada Phase 15B, header desktop dan menu seluler berbagi Beranda (`home`, `/`), Mata Kuliah (`search`, `/search`) dan Repositori Dokumen (label nonaktif, direncanakan pada `/repositori-dokumen`). Masuk tetap terpisah. Seluruh rute publik pada inventaris Phase 8 dan tautan langsung `monitoring.index` tetap tersedia sesuai otorisasi. [Validasi Phase 15B](PHASE-15B-VALIDATION.md)

## Phase 14G — Aksi LPMPP pada detail laporan

Tambahkan aksi pada detail kewajiban `/internal/program-studi/{studyProgram}/monev/{obligation}`.

- POST `/laporan/{attempt}/pembatalan-verifikasi`
- POST `/pengingat/{notification}/rekonsiliasi`

Kedua aksi tersedia bagi Admin Universitas aktif dan memeriksa identitas sumber serta kewajiban di server. [Izin akses](PERMISSIONS.md)

## Phase 14F — Pemantauan dan resolusi siklus

Dasbor menggunakan tautan filter `monev` pada Monitoring Kurikulum LPMPP atau Fakultas. Pengingat baru membuka detail kewajiban melalui `internal.monev-reports.show`. Form detail siklus mengirim POST ke `internal.monev-cycles.resolve` pada `/internal/program-studi/{studyProgram}/siklus-monev/resolusi`. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Laporan dan antrean Monev

- `GET /university-admin/verifikasi-monev` membuka antrean LPMPP dengan filter Prodi, Fakultas, jenis, status dan pencarian.
- `GET /internal/program-studi/{studyProgram}/monev/{obligation}` membuka detail kewajiban dan riwayat pengajuan. POST pada URL yang sama mengirim laporan.
- Di bawah URL kewajiban, POST `/versi/{curriculum}` mengaitkan draf lama yang memenuhi syarat, POST `/laporan/{attempt}/keputusan` menyimpan keputusan LPMPP, dan GET `/laporan/{attempt}/berkas/{file}` mengunduh bukti privat.

[Cakupan akses](PERMISSIONS.md)

## Phase 14D — Siklus Monev internal

`GET /internal/program-studi/{studyProgram}/siklus-monev` (`internal.monev-cycles.show`) menampilkan siklus dan kewajiban pada Prodi terpilih untuk pengguna internal dalam scope. Tautan tersedia di ruang kerja Kurikulum dan riwayat versi. [Cakupan akses](PERMISSIONS.md)

## Phase 14C — Konfirmasi pembaruan

- GET `/admin/kurikulum/{curriculum}/pembaruan` menampilkan versi aktif yang dipilih dan form konfirmasi.
- POST pada URL yang sama memvalidasi sumber, membuat draft dan mengarahkan ke halaman edit versi tersebut.

## Phase 14B — Kurikulum Admin Prodi

`admin.curricula.index` menampilkan ruang kerja dan riwayat dengan pencarian serta filter. `admin.curricula.create/store` hanya tersedia untuk Prodi tanpa versi. `admin.curricula.show` menampilkan ringkasan, struktur, snapshot mata kuliah dan dokumen yang berhak diakses. `internal.curricula.history` tetap menyajikan riwayat workflow dan review. Rute publik dan monitoring menggunakan aturan akses yang berlaku.

## Phase 12C - Pengingat dalam monitoring existing

- GET /faculty-admin/monitoring-kurikulum/{studyProgram}/reminders/create
  (`faculty-admin.monitoring.reminders.create`), query curriculum_id nullable dan
  reminder_type yang divalidasi server; tidak mengirim pesan.
- POST /faculty-admin/monitoring-kurikulum/{studyProgram}/reminders
  (`faculty-admin.monitoring.reminders.store`), auth/active/role/scope/CSRF.
- Riwayat berada di detail monitoring existing, pagination `reminders_page`.
  Tidak ada menu, route history baru, edit/delete pengingat, atau route publik.

Ini menambahkan POST khusus notifikasi pada kontrak monitoring Phase 12B;
route detail/index monitoring sendiri tetap GET read-only.


## Phase 12B - Faculty Curriculum Completeness Monitoring

Route existing GET /faculty-admin/monitoring-kurikulum
(faculty-admin.monitoring.index) kini merupakan monitoring kelengkapan.
GET /faculty-admin/monitoring-kurikulum/{studyProgram}
(faculty-admin.monitoring.show) adalah detail read-only, semua versi 15/page.
Sidebar tetap satu menu Monitoring Kurikulum, active pada index/detail.
Tidak ada route POST/manual reminder. Route monitoring Universitas dan publik
serta endpoint history/download existing dipertahankan.


## Phase 12A - Kontrak aktif

- GET `/university-admin/publikasi-kurikulum`: `university-admin.publications.index`.
- GET `/university-admin/publikasi-kurikulum/{curriculum}`: `university-admin.publications.show`.
- POST `/university-admin/publikasi-kurikulum/{curriculum}/publish`: `university-admin.publications.store`.
- GET `/university-admin/publikasi-kurikulum/{curriculum}/dokumen/{document}/download`:
  `university-admin.publications.documents.download` (privat, termasuk SK).

Route `kaprodi.submissions.approved` dan `kaprodi.submissions.publish.*` dihapus.
Sidebar Publikasi Kurikulum hanya untuk Admin Universitas. Review tetap pada
`kaprodi.submissions.*`. Referensi Phase 7H di bawah adalah riwayat, bukan route aktif.

Ketentuan ini menggantikan publikasi oleh Kaprodi pada uraian historis Phase 7H.



## Public — production Phase 8A–8H

Tambahan Phase 11: `GET /monitoring-kurikulum` (`monitoring.index`), tanpa auth,
satu baris per Prodi aktif di Faculty aktif, current published saja. Tidak ada
POST/PUT/PATCH/DELETE monitoring publik. Navbar dan homepage menyediakan pintu
masuk **Monitoring Kurikulum**. Arsip tetap melalui halaman versi existing.
Menu publik responsif kini memakai breakpoint 1200px agar tambahan link muat.

Phase 8H memverifikasi sepuluh route publik di bawah sebagai GET/HEAD, tanpa
auth middleware atau mutation domain. Published/archived hanya tersedia jika
Prodi dan Faculty aktif; login internal tidak memperluas visibilitas. Semua
pasangan nested yang salah menghasilkan 404. Homepage current tetap published-only.

- `GET /search` (`search`): pencarian snapshot mata kuliah pada Curriculum
  published/archived dengan Prodi dan Faculty aktif. Filter `q`, `faculty` (slug),
  `study_program` (slug), dan `year` digabung AND. Satu hasil per attachment,
  pagination 15, link menuju `study-programs.curricula.semesters.show`.
  Tanpa input bermakna tampil petunjuk; filter tidak valid menghasilkan hasil kosong.

- `GET /prodi/{studyProgram:slug}/kurikulum/{curriculum}/dokumen/{document}/download`
  (`study-programs.curricula.documents.download`): PDF published/archived dengan
  parent aktif. Salah nested ownership, status privat, parent nonaktif, file hilang
  atau path tidak aman = 404. File tetap privat; tidak ada URL storage langsung.

- `GET /prodi/{studyProgram:slug}/kurikulum/{curriculum}/semester/{semester}`
  (`study-programs.curricula.semesters.show`): semester dan attachment snapshot.
  Mewarisi visibilitas Curriculum; salah pasangan Prodi/Curriculum/Semester = 404.
  Detail Curriculum sendiri menjadi overview semua semester/mata kuliah inline.

- `GET /prodi/{studyProgram:slug}/kurikulum` (`study-programs.curricula.index`):
  satu published aktif dan riwayat archived dengan pagination terpisah.
- `GET /prodi/{studyProgram:slug}/kurikulum/{curriculum}` (`study-programs.curricula.show`):
  detail metadata published/archived memakai ID Curriculum. Status privat,
  Curriculum milik Prodi lain, atau Prodi/Faculty nonaktif menghasilkan 404.

- `GET /prodi` (`study-programs.index`): Prodi aktif di Faculty aktif, filter
  `?faculty={faculty-slug}`, pagination 12 dengan filter dipertahankan.
- `GET /prodi/{studyProgram:slug}` (`study-programs.show`): profil dan ringkasan
  published saja. Prodi/Faculty nonaktif atau slug tidak dikenal = 404.

- `GET /`, named route `home`: beranda publik tanpa syarat login, tersedia bagi
  guest maupun pengguna internal yang sudah login.
- `GET /fakultas`, named route `faculties.index`: direktori Faculty aktif,
  12 per halaman dengan jumlah Prodi aktif.
- `GET /fakultas/{faculty:slug}`, named route `faculties.show`: detail Faculty
  aktif dan Prodi aktif miliknya; Faculty nonaktif atau slug tidak dikenal = 404.
- Guest dapat membuka `/login` melalui **Masuk**. Pengguna yang sudah login
  mendapat link **Dashboard Internal** ke `/admin`; proteksi internal tetap berlaku.

### Roadmap public — belum diimplementasikan

Daftar berikut adalah rencana, bukan route production saat ini. Preview Faculty
pada beranda menuju detail slug; kartu Prodi pada Faculty kini menuju detail Prodi.
Detail Prodi menyediakan link ke versi Curriculum jika ada published/archived.
Kartu versi menuju detail metadata. Preview Curriculum homepage belum memiliki
link detail. Halaman Faculty tidak menampilkan workflow.

-   `/mata-kuliah/{course}` (rancangan lama, tidak diimplementasikan Phase 8E;
    identitas historis ditampilkan dari attachment, bukan halaman global master)

Pencarian mata kuliah tersedia sejak 8G; integrasi dan hardening Phase 8H selesai.
Phase 9/10 belum dinyatakan selesai. Detail master Course standalone tetap deferred.
Upload/delete dokumen tetap hanya melalui area internal.

## Riwayat Internal Bersama (Phase 7I)

-   `/internal/kurikulum/{curriculum}/riwayat` (GET read-only; `internal.curricula.history`)
-   Memakai scope view Curriculum; tidak membuka group management `/admin` bagi role lain.

## Admin Prodi

-   `/admin`
-   `/admin/kurikulum`
-   `/admin/kurikulum/create`
-   `/admin/kurikulum/{curriculum}`
-   `/admin/kurikulum/{curriculum}/edit`
-   `/admin/kurikulum/{curriculum}/submit` (GET kesiapan/konfirmasi, POST pengajuan review)
-   `/admin/kurikulum/{curriculum}/semester`
-   `/admin/kurikulum/{curriculum}/semester/tambah`
-   `/admin/kurikulum/{curriculum}/semester/{semester}/edit`
-   `/admin/kurikulum/{curriculum}/mata-kuliah` (GET index, POST store)
-   `/admin/kurikulum/{curriculum}/mata-kuliah/tambah` (GET create)
-   `/admin/kurikulum/{curriculum}/mata-kuliah/{curriculumCourse}/edit` (GET edit)
-   `/admin/kurikulum/{curriculum}/mata-kuliah/{curriculumCourse}` (PUT/PATCH update, DELETE attachment saja)
-   `/admin/kurikulum/{curriculum}/dokumen` (GET index, POST upload)
-   `/admin/kurikulum/{curriculum}/dokumen/tambah` (GET form upload)
-   `/admin/kurikulum/{curriculum}/dokumen/{document}/download` (GET download internal)
-   `/admin/kurikulum/{curriculum}/dokumen/{document}` (DELETE dokumen saat editable)
-   `/admin/kurikulum/{curriculum}/history`
-   `/admin/pengajuan`
-   `/admin/notifikasi`
-   `/admin/profile`

## Kaprodi

-   `/kaprodi`
-   `/kaprodi/pengajuan`
-   Antrean publikasi pindah ke `/university-admin/publikasi-kurikulum` (Phase 12A).
-   Konfirmasi/detail dan POST publish memakai `university-admin.publications.*`; route publikasi Kaprodi telah dihapus.
-   `/kaprodi/pengajuan/{curriculum}`
-   `/kaprodi/pengajuan/{curriculum}/approve` (POST persetujuan, bukan publikasi)
-   `/kaprodi/pengajuan/{curriculum}/revision` (POST permintaan revisi)
-   `/kaprodi/pengajuan/{curriculum}/dokumen/{document}/download` (GET privat)
-   `/kaprodi/riwayat`
-   `/kaprodi/notifikasi`
-   `/kaprodi/profile`

## Admin Fakultas

-   `/faculty-admin`
-   `/faculty-admin/program-studi`
-   `/faculty-admin/kurikulum`
-   `/faculty-admin/monitoring`
-   `/faculty-admin/riwayat`

## Admin Universitas

-   `/university-admin`
-   `/university-admin/fakultas`
-   `/university-admin/program-studi`
-   `/university-admin/kurikulum`
-   `/university-admin/users`
-   `/university-admin/monitoring`
-   `/university-admin/riwayat`
-   `/university-admin/settings`

## Navigasi Public sebelum Phase 15B

Phase 8B: **Beranda** menuju `home`; **Fakultas** menuju `faculties.index`, dengan
active state pada direktori/detail. Sejak Phase 8C **Program Studi** aktif menuju
`study-programs.index`; sejak Phase 8G **Cari Mata Kuliah** aktif menuju `search`.
**Masuk** menuju `/login` untuk guest; **Dashboard Internal** menuju `/admin`
untuk pengguna yang sudah login.

Pada lebar maksimal 960px, JavaScript menyediakan tombol menu buka/tutup.
Tanpa JavaScript, navigasi tetap terlihat. Beranda menyediakan CTA pencarian.
Hasil pencarian memakai snapshot dalam konteks Curriculum/Semester; tidak ada
halaman detail global master Course.

### Historical monitoring navigation

Homepage now contains the monitoring table. `/monitoring-kurikulum` remains a
GET compatibility page, but is absent from both desktop/mobile navbar. No new
public mutation or SK download route is introduced.

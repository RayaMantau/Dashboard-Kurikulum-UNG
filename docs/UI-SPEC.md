# UI-SPEC --- Dashboard Kurikulum UNG

## Pemeriksaan dokumen historis dan koreksi tahun

Bagian **Akses Publik Dokumen** pada detail publikasi LPMPP menampilkan tindakan per dokumen atau penempatan. Setiap form memiliki alasan, kotak konfirmasi, dan tombol dengan tindakan spesifik. Repositori internal membedakan penarikan akses dari klasifikasi akademik. Repositori dan viewer menampilkan **PDF belum tersedia** ketika berkas hilang. Detail akademik menampilkan metadata dan mengarahkan pembaca ke viewer terotorisasi. Versi Approved dengan tahun tidak sah menampilkan form **Kembalikan ke Revisi** dan publikasi tetap ditahan sampai review baru. [Validasi Phase 15G](PHASE-15G-VALIDATION.md)

## Tahun Berlaku dan Semester Phase 15F

Label Tahun Berlaku ditandai wajib dan pesan kesalahan terhubung dengan kontrol formulir. Rekaman lama yang belum memiliki tahun sah ditampilkan sebagai Belum ditetapkan dalam detail dan viewer. Konfirmasi kloning menampilkan bantuan untuk tahun sumber yang kosong. Sidebar dan drawer menggunakan ikon kalender untuk Semester. Breadcrumb menautkan ruang kerja serta menampilkan versi yang sedang dilihat, dengan tindakan edit hanya untuk status yang mengizinkannya.

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## Penampil PDF Phase 15E

Layout publik memakai header SIMKUR UNG, navigasi, Masuk, dan tema maroon. Layout internal memakai shell aplikasi dan breadcrumb yang ada. Nama dokumen, Fakultas, Program Studi, status, dan versi tampil di atas iframe berlabel. Tanggal dan tahun ditampilkan berdasarkan data yang tercatat. Aksi keyboard Buka PDF, Unduh PDF, dan Kembali berada di luar iframe sehingga tetap tersedia saat browser gagal menampilkan PDF. Halaman berkas tidak tersedia menampilkan status dan navigasi kembali tanpa iframe.

[Validasi Phase 15E](PHASE-15E-VALIDATION.md)

## Tampilan RPS Phase 15D

Daftar Mata Kuliah Kurikulum menampilkan ketersediaan dan akses RPS. Halaman Edit Mata Kuliah menampilkan konteks versi, semester, SKS, metadata RPS, formulir PDF 10 MiB, pilihan akses, dan aksi hapus. Halaman publik memakai label Unduh RPS atau RPS belum tersedia. Repositori menampilkan kode dan nama snapshot mata kuliah, versi, Fakultas dan Prodi. RPS menggunakan kontrol formulir, tabel responsif dan navigasi keyboard yang sudah ada.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Repositori Dokumen Phase 15C

Formulir GET berlabel mendukung pencarian, Fakultas, Program Studi, jenis dokumen, riwayat dan Tahun Perbaikan. Daftar mencantumkan versi, program, fakultas dan Unduh PDF Kurikulum. SK menampilkan Terkunci dan Login untuk Mengakses. Halaman mempertahankan filter saat berpindah halaman. Kelola Dokumen memakai label Internal dan Publik setelah diterbitkan serta petunjuk untuk klasifikasi lama. Repositori internal menggunakan tabel berscope dengan wadah gulir yang dapat difokuskan.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Beranda dan navigasi publik Phase 15B

Beranda mempertahankan hero dan footer identitas. Ringkasan angka dan cuplikan Fakultas dihapus. Filter GET berlabel berada di atas tabel. Tabel memiliki enam kolom berurutan, yaitu Fakultas, Program Studi, Tahun Perbaikan Kurikulum, Tanggal Pengesahan, Link File Kurikulum dan Monev Kurikulum. Pada layar sempit kontrol membungkus dan area tabel menggulir secara horizontal. Pada Phase 15B, label Repositori Dokumen tampil dengan status Belum tersedia. [Validasi Phase 15B](PHASE-15B-VALIDATION.md)

## Phase 14G — Detail laporan Monev

Detail menampilkan status **Verifikasi Dibatalkan**, keputusan penerimaan asli, waktu, aktor dan alasan pembatalan. Form LPMPP **Batalkan Verifikasi** menjelaskan dampak publikasi, pengajuan ulang dan retensi riwayat. Admin Prodi melihat **Unggah Ulang Laporan**. Form **Rekonsiliasi Pengingat Lama** menunjukkan ID notifikasi, penerima dan data sumber yang tersedia, serta meminta keputusan, alasan dan konfirmasi bukti. [Alur pengguna](USER-FLOW.md)

## Phase 14F — Progres Monev

Dasbor per role dan monitoring internal menampilkan tanggal WITA, status kalender, status laporan, progres versi terkait, dan penyelesaian. Filter LPMPP dan Fakultas memilih Prodi yang memenuhi kondisi pada kewajiban siklus terkini. Ringkasan LPMPP mencantumkan unit kewajiban atau Prodi dan menjelaskan kategori tumpang tindih. Form resolusi terpisah ada pada detail siklus internal. Tabel publik memakai tanggal siklus dan label periode. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Laporan dan keputusan Monev

Ruang kerja Kurikulum menampilkan tenggat, status kalender, status laporan, status penyelesaian, dan progres versi terkait. Detail kewajiban menyediakan unggahan atau unggah ulang saat memenuhi syarat. Riwayat menampilkan PDF utama, lampiran, pengirim, hasil, catatan, dan keputusan per pengajuan. Antrean LPMPP memiliki filter dan paginasi. Konfirmasi publikasi menampilkan tautan bukti dan alasan pemblokiran. [Validasi Phase 14E](PHASE-14E-VALIDATION.md)

## Phase 14D — Tampilan siklus Monev

Ruang kerja Admin Prodi menampilkan kurikulum pembuka, tanggal acuan, tenggat Minor dan Rekonstruksi, serta panduan LPMPP ketika bukti sejarah perlu ditinjau. Kolom riwayat tetap memberi konteks jadwal per versi. Form pembaruan meminta kewajiban sesuai jenis Minor/Rekonstruksi dan menyediakan pilihan tanpa kewajiban untuk Reguler. Halaman internal siklus menampilkan riwayat dalam scope pengguna dan menjelaskan sumber pengingat otomatis sementara. [Validasi Phase 14D](PHASE-14D-VALIDATION.md)

## Phase 14C — Konfirmasi dan ringkasan versi

Ruang kerja menampilkan aksi pembaruan saat versi aktif memenuhi syarat dan aksi lanjut atau detail saat terdapat versi dalam proses. Form menggunakan komponen portal yang sama, menampilkan kedua tahun, status, jumlah data yang disalin dan bukti yang diperlukan. PDF salinan ditandai pada Kelola Dokumen dan dikonfirmasi melalui form pengajuan.

## Phase 14B — Ruang kerja Kurikulum

Gunakan shell internal dan tema marun. Pisahkan versi aktif dan pekerjaan berjalan dengan nomor versi, kedua tahun, tanggal pengesahan dan status. Tampilkan aksi melanjutkan untuk status yang dapat diedit. Pertahankan pencarian/filter dan tautan detail di riwayat. Peringatan konflik dan arsip saja mengarahkan pengguna ke Admin Universitas.

## Phase 12C - Form dan riwayat pengingat

Index mempertahankan Lihat Detail dan menampilkan Kirim Notifikasi jika target
layak dan penerima aktif ada. Tombol membuka detail untuk memilih versi secara
jelas; tidak memakai versi representatif otomatis. Detail menampilkan jenis,
waktu terakhir/berikutnya WITA, disabled selama cooldown dan alasan tanpa penerima.
Form Blade terpisah memakai shell/button existing, konteks Prodi/versi readonly,
nama penerima, judul max150, pesan max1000, confirmation checkbox, submit pending
state dan Batal. Semua pesan plain text escaped; tidak merender HTML dari user.
Riwayat 10 dispatch/page, newest first: waktu, snapshot pengirim/unit, Prodi/versi,
jenis, judul/pesan, jumlah penerima. Ini bukan bukti penerima membaca notifikasi.
Notification Center menampilkan snapshot unit pengirim, tidak alamat kontak.


## Phase 12B - Faculty Curriculum Completeness Monitoring

Monitoring Fakultas memakai delapan stat-card existing, filter berlabel,
button Lihat Detail, tabel scroll internal focusable, dan pagination existing.
Kolom: No., Prodi, Kurikulum Aktif, Pengembangan, Kelengkapan Versi Utama,
Status Pengajuan, Aksi. Tidak ada Reset. Phase 12C menambahkan Kirim Notifikasi
pada target eligible sebagaimana kontrak terbaru di atas.
Tabel menyebut jumlah semua versi pengembangan, jumlah belum lengkap dan belum
mengajukan agar versi lama yang bermasalah tidak tersembunyi oleh representatif.
Detail checklist menggunakan tanda centang/indikator dan teks serta error spesifik;
catatan revisi memakai region scroll keyboard existing. Monev melekat pada current
published saja. Ringkasan dan filter dapat tumpang tindih; angka bukan jumlah versi.


## Phase 12A - Kontrak aktif

Badge submitted: Menunggu Review Kaprodi; approved: Menunggu Publikasi.
Catatan Kaprodi terbaru tampil escaped di bawah badge revision, multiline dan
wrap untuk teks panjang, dengan waktu jika tersedia. Riwayat menyimpan catatan lama.
Review: Setujui dan Ajukan Publikasi, Minta Revisi, Batal. Admin Universitas memiliki
menu Publikasi Kurikulum, antrean dengan filter Fakultas/search Prodi, 15/page,
Lihat Detail dan konfirmasi checkbox wajib sebelum Publikasikan Kurikulum.
Detail read-only memakai komponen curriculum-detail bersama review, snapshot
kode/nama, safe external link, controlled private download untuk SK/dokumen.
Dashboard Universitas menampilkan count/shortcut Menunggu Publikasi; Kaprodi
menampilkan count tanpa link publikasi; Admin Prodi melihat catatan revisi terbaru.

Ketentuan ini menggantikan publikasi oleh Kaprodi pada uraian historis Phase 7H.



## 1. Design Direction

### Monitoring — Phase 11

Tabel publik enam kolom memakai shared monitoring-table/status; ikhtisar Fakultas
memakai tabel yang sama dengan tambahan Status Versi Terbaru. Nama Prodi/Faculty,
nama published, tanggal, Monev dan link membungkus; wrapper tabel horizontal scroll
focusable, bukan overflow halaman. Pagination 15 Prodi mengikuti nama ASC, ID ASC.
Brand maroon tetap; Monev upcoming info, Minor warning, Rekonstruksi danger,
tanggal kosong netral. Teks status dan kedua jadwal selalu menyertai warna.
Label: Tahun Perbaikan Kurikulum, Tanggal Pengesahan, Link File Kurikulum.
Link kosong menjadi Belum tersedia; tanggal kosong Belum ditetapkan dan Monev
Belum dapat dihitung. Navbar publik berisi Monitoring Kurikulum; menu responsif
beralih pada 1200px (CSS dan JS sama), tanpa menghapus navigasi existing.

Style: **Modern Academic Portal**

Prinsip: - clean - profesional - modern - informatif - whitespace -
akademik

## 2. Design Tokens

### Primary — Maroon (Phase 9)

Shared source: `public/brand.css`, loaded before public/internal styles.

| Token | Value |
|---|---|
| --color-primary | #7A1F2B |
| --color-primary-dark | #5C1620 |
| --color-primary-hover | #681A25 |
| --color-primary-soft | #F6E9EC |
| --color-primary-border | #E7C8CE |
| --color-on-primary | #FFFFFF |

Public, internal dan login memakai maroon yang sama pada brand, primary action,
active navigation, link dan focus. Permukaan putih/netral tetap dominan.
Success hijau, warning amber, danger merah dan info biru tetap independen.
Tombol hapus memakai danger outline/soft background dengan label Hapus; approve
hijau, revisi amber, publication primary maroon. Published tetap hijau mengikuti
badge existing; archived netral. Tidak semua status dijadikan maroon.
### Neutral

-   50: `#F8FAFC`
-   100: `#F1F5F9`
-   200: `#E2E8F0`
-   300: `#CBD5E1`
-   400: `#94A3B8`
-   500: `#64748B`
-   600: `#475569`
-   700: `#334155`
-   800: `#1E293B`
-   900: `#0F172A`

### Semantic

-   success: `#16A34A`
-   warning: `#F59E0B`
-   error: `#DC2626`
-   info: `#0EA5E9`

### Typography

Font: Inter

-   Display: 48/56, 700
-   H1: 36/44, 700
-   H2: 30/38, 700
-   H3: 24/32, 600
-   H4: 20/28, 600
-   Body Large: 18/28, 400
-   Body: 16/24, 400
-   Body Small: 14/20, 400
-   Caption: 12/16, 400

### Radius

6, 8, 12, 16, 20 px.

### Spacing

4, 8, 12, 16, 20, 24, 32, 40, 48, 64, 80, 96 px.

### Layout

-   max width: 1280px
-   public horizontal padding: 24 mobile / 32 tablet / 40 desktop
-   admin sidebar: 260px
-   admin topbar: 72px

## 3. Public Homepage

Production Phase 8A menggunakan layout publik tersendiri, terpisah dari shell
internal: header/navigation, hero, kartu statistik, preview fakultas, preview
kurikulum aktif terbaru, dan footer identitas UNG. Arahnya **Modern Academic
Portal**, menggunakan maroon bersama sejak Phase 9 dengan warna utama `#7A1F2B`, dark
`#5C1620`, dan latar terang. Inter dimuat dari Bunny Fonts (400–700), dengan
fallback system sans-serif. Container maksimal 1280px termasuk padding horizontal
40px desktop, 32px pada lebar maksimal 1100px, dan 24px pada maksimal 640px.

Hero memakai ilustrasi SVG dekoratif. Sejak Phase 8B, CTA **Jelajahi Fakultas**
menuju `faculties.index`.
Phase 8G menyediakan CTA pencarian menuju `/search`. Statistik database menampilkan **Fakultas Aktif** (Faculty
aktif), **Program Studi Aktif** (Prodi aktif di Faculty aktif), dan **Kurikulum
Aktif** (published di Prodi dan Faculty aktif). Preview menampilkan maksimal enam
fakultas dan tiga kurikulum published. Sejak Phase 8B, preview Faculty memiliki
link **Lihat Fakultas** ke detail slug; preview Curriculum belum memiliki link detail.

Navbar: **Beranda** aktif; **Fakultas** menjadi link aktif sejak Phase 8B dengan
active state direktori/detail. Sejak Phase 8C **Program Studi** juga link aktif;
**Cari Mata Kuliah** aktif menuju `search` sejak Phase 8G. Guest melihat
**Masuk**; pengguna yang sudah login melihat **Dashboard Internal**. Footer
memuat identitas universitas dan link Beranda, tanpa informasi kontak buatan.

Pada maksimal 960px, menu dibuka/ditutup melalui tombol dengan `aria-controls`
dan `aria-expanded`; Escape menutup menu serta mengembalikan fokus ke tombol.
Menu juga menutup saat klik di luar atau memilih link. Tanpa JavaScript,
navigasi tetap terlihat. Grid preview berubah dari tiga menjadi dua kolom pada
960px dan satu kolom pada 640px. Pada 640px, hero menjadi satu kolom, ilustrasi
disembunyikan, statistik ditumpuk, dan footer menumpuk. Teks panjang dapat membungkus.

Fondasi aksesibilitas mencakup `lang="id"`, skip link ke main, heading berurutan,
landmark semantik, fokus keyboard terlihat, dan badge dengan teks
**Dipublikasikan**. Empty state: **Belum ada fakultas aktif yang tersedia.** dan
**Belum ada kurikulum aktif yang dipublikasikan.** Tidak ada statistik buatan.

Preview/count tidak memuat parent nonaktif atau status draft/submitted/revision/
approved/archived. Archived bukan kurikulum aktif; tampilan historis tersedia
pada daftar/detail versi Phase 8D, dengan struktur semester/mata kuliah sejak 8E.
Dokumen tersedia sejak 8F dan search tersedia sejak 8G.

### Direktori/detail Fakultas — production Phase 8B

Memakai shell publik existing. Direktori memiliki judul **Fakultas**, breadcrumb
Beranda > Fakultas, dan grid 3/2/1 kolom existing. Kartu menampilkan kode, nama,
cuplikan deskripsi maksimal 180 karakter, jumlah Prodi aktif, dan **Lihat Fakultas**
dengan accessible name yang menyertakan nama Faculty. Pagination publik memakai
link Sebelumnya/Berikutnya serta nomor halaman dan total, tanpa CSS shell admin.

Detail menggunakan judul halaman **{Faculty Name} | Dashboard Kurikulum UNG**,
breadcrumb Beranda > Fakultas > nama (item terakhir non-link), kode, deskripsi
escaped dengan baris dipertahankan, dan jumlah Prodi aktif. Kartu Prodi
menampilkan nama, kode, jenjang, serta akreditasi bila terisi; nilai kosong tidak
diisi klaim buatan. Sejak Phase 8C tersedia link **Lihat Program Studi** ke detail
slug. Tidak ada tabel/status Curriculum pada halaman Faculty.

Empty states: **Belum ada fakultas yang tersedia.** dan **Belum ada Program Studi
aktif pada fakultas ini.** Heading/landmark semantik, fokus keyboard, wrapping teks
panjang, navbar mobile dan footer menggunakan fondasi Phase 8A.

## 4. Public Detail Prodi

Production Phase 8C: direktori memakai grid publik, filter Faculty dengan label
terlihat, tombol Terapkan filter, dan pagination 12/page. Kartu menampilkan nama,
kode, jenjang, Faculty, akreditasi bila terisi, dan indikator **Kurikulum tersedia**
atau **Kurikulum belum tersedia** berdasarkan published saja.

Detail memakai title nama Prodi, breadcrumb Beranda > Program Studi > nama,
profil escaped, link Faculty dan website HTTP/HTTPS valid. Ringkasan **Kurikulum
Aktif** memuat nama, tahun, tahun berlaku bila ada, SKS, dan jumlah semester.
Sejak Phase 8D tersedia **Lihat Semua Kurikulum** bila published/archived ada,
termasuk saat hanya arsip tersedia. Ringkasan current tetap dipertahankan.

Empty states: **Belum ada Program Studi yang tersedia.**, **Tidak ada Program
Studi yang tersedia untuk fakultas ini.**, dan **Belum ada kurikulum aktif yang
dipublikasikan.** Filter membungkus pada mobile; grid 3/2/1 kolom, fokus keyboard,
dan wrapping teks panjang memakai fondasi publik existing.

## 5. Public Detail Curriculum

Production Phase 8D: daftar versi memisahkan **Kurikulum Aktif** dari **Riwayat
Kurikulum**. Kartu aktif tampil terlebih dahulu; grid arsip memakai pagination
12 terpisah. Badge berteks **Kurikulum Aktif** (hijau) dan **Arsip** (netral).
Kartu menampilkan nama, tahun, tahun berlaku bila ada, SKS, jumlah semester, dan
link **Lihat Kurikulum** dengan nama versi pada accessible label.

Detail memiliki title nama Curriculum, breadcrumb Beranda > Program Studi >
nama Prodi > Kurikulum > nama versi, dengan item terakhir non-link. Metadata
ditampilkan dalam grid responsif; deskripsi escaped mempertahankan baris dan
membungkus teks panjang. Identitas Prodi/Faculty memiliki link production.

Empty states: **Belum ada kurikulum aktif yang dipublikasikan.**, **Belum ada
kurikulum publik yang tersedia.**, dan **Belum ada riwayat kurikulum pada halaman
ini.** Tidak ada kontrol mutasi, timestamp workflow, identitas aktor, atau review.
Phase 8E menambahkan **Struktur Kurikulum** setelah metadata. Setiap semester
menampilkan nomor/nama, total SKS tercatat, daftar mata kuliah inline dan link
**Lihat Semester**. Komponen `public.course-list` dipakai juga pada detail semester.
Daftar semantik menampilkan kode/nama snapshot, SKS attachment, label Wajib/Pilihan,
dan Prasyarat escaped bila terisi. Desktop memisahkan identitas dan fakta; mobile
menumpuknya tanpa tabel lebar. Nama/prasyarat panjang membungkus.

Detail semester memakai title **Semester N - {Curriculum Name}**, badge current/
arsip, konteks Curriculum/Prodi, SKS tercatat dan daftar mata kuliah. Breadcrumb
existing ditambah Semester N sebagai item terakhir non-link. Empty states:
**Belum ada struktur semester yang tersedia.** dan **Belum ada mata kuliah pada
semester ini.** Semester kosong tidak disembunyikan.

Phase 8F menambahkan **Dokumen Kurikulum** setelah struktur. Kartu memakai grid
publik responsif existing, menampilkan judul, filename display yang disanitasi,
PDF, serta ukuran KB/MB dengan format Indonesia seperti daftar internal.
Filename/judul panjang membungkus; **Unduh Dokumen** memiliki accessible label
yang menyertakan judul. Tidak ada uploader, path, timestamp atau disk storage.
Empty state: **Belum ada dokumen kurikulum yang tersedia.** Tidak ada upload,
delete publik, atau embedded PDF viewer.

### Pencarian Mata Kuliah — production Phase 8G

Title **Cari Mata Kuliah | Dashboard Kurikulum UNG**, breadcrumb Beranda > Cari
Mata Kuliah, dan form GET dengan label Kata kunci, Fakultas, Program Studi, Tahun
Kurikulum. Tombol **Cari** dan link **Reset Filter**. Pilihan Prodi mengikuti Faculty
terpilih; pilihan tahun hanya dari Curriculum publik dengan parent aktif.

State awal: **Masukkan nama atau kode mata kuliah untuk memulai pencarian.**
Hasil kosong: **Tidak ada mata kuliah yang sesuai dengan pencarian.** Ringkasan
memuat kata kunci escaped dan jumlah hasil database. Kartu responsif existing
menampilkan identitas snapshot, SKS, Wajib/Pilihan, konteks semester/Curriculum/
Prodi/Faculty dan badge berteks Kurikulum Aktif/Arsip. **Lihat Semester** memiliki
accessible label dengan kode dan nama Curriculum. Pagination publik dipakai ulang.
Filter membungkus, fokus terlihat dan teks panjang membungkus tanpa UI framework baru.

## 6. Public Detail Mata Kuliah

Rancangan berikut belum menjadi halaman global production. Phase 8E menampilkan
informasi mata kuliah dalam konteks snapshot Curriculum/Semester saja.

Tampilkan: - kode - nama - SKS - semester - jenis - prasyarat -
deskripsi - CPL/CPMK/RPS jika tersedia

## 7. Admin Layout

Sidebar: - Dashboard - Kurikulum - Mata Kuliah - Dokumen - Pengajuan -
Riwayat - Notifikasi - Profil

Dashboard cards: - Total Kurikulum - Draft - Menunggu Review - Revision

## 8. Kaprodi Layout

Sidebar: - Dashboard - Pengajuan - Riwayat - Notifikasi - Profil

Review page: - informasi curriculum - semester - mata kuliah - dokumen -
notes - review history

Actions: - Kembalikan untuk Revisi - Setujui Kurikulum (Phase 7G)
- Setujui dan Ajukan Publikasi; publikasi dilakukan Admin Universitas (Phase 12A).
Approval tidak otomatis mempublikasikan. Antrean review submitted dipisahkan dari
antrean approved yang menunggu publikasi.

## 9. Faculty Admin

Sidebar: - Dashboard - Program Studi - Kurikulum - Monitoring -
Riwayat - Notifikasi - Profil

MVP bersifat read-only terhadap isi curriculum.

## 10. University Admin

Sidebar: - Dashboard - Fakultas - Program Studi - Kurikulum - Users -
Monitoring - Riwayat - Settings - Profil

## 11. Status Badge

-   draft → neutral
-   submitted → blue
-   revision → warning
-   approved → success
-   published → success
-   archived → neutral

Status tidak boleh hanya dibedakan dengan warna.

## 12. Components

Phase 7I menggunakan shell dan daftar/card existing untuk Riwayat Kurikulum.
Ringkasan versi diikuti Riwayat Workflow (oldest-first) dan Riwayat Review terpisah.
Setiap item menampilkan judul Bahasa Indonesia, waktu sesuai timezone aplikasi,
nama/peran pengguna saat ini, serta catatan review bila ada. Aktor kosong tampil
Sistem. Notes di-escape; raw audit JSON/security metadata tidak ditampilkan.
Empty state: "Belum ada riwayat aktivitas untuk kurikulum ini."
Daftar menumpuk alami pada mobile dan tetap read-only, tanpa tombol mutation.

Reusable components minimal: - Button - Badge - Card - Input - Select -
Search - Modal - Alert - EmptyState - ErrorState - LoadingState -
Table - Pagination - FileUpload - Breadcrumb - Tabs - Timeline -
NotificationItem

## 13. Forms

Rules: - label selalu terlihat - required indicator - inline validation
error - disabled state jelas - loading state saat submit - upload
menampilkan nama dan ukuran file

## 14. Responsive

Mobile: - navbar → hamburger/drawer - sidebar admin → drawer - table →
card/list jika memungkinkan - hindari horizontal scroll - action utama
tetap mudah dijangkau

## 15. Accessibility

### Verifikasi integrasi Phase 8H

Seluruh sembilan halaman HTML publik menggunakan layout publik, title dengan
suffix Dashboard Kurikulum UNG, navbar production dan breadcrumb dengan item
terakhir non-link. Download adalah response PDF terpisah. Tidak ada link Segera;
CSS placeholder future-nav dihapus. Layout internal tetap terpisah.

Audit source mempertahankan label form, status berteks, fokus keyboard, menu
mobile dengan Escape/aria-expanded, grid responsif, filter wrapping dan teks
panjang yang membungkus. Nama/deskripsi/snapshot/prasyarat/query/judul dokumen
memakai escaping Blade; website Prodi hanya HTTP/HTTPS valid.
Verifikasi visual desktop/mobile belum dilakukan karena capability browser
tidak tersedia; feature tests tidak dianggap sebagai verifikasi visual.

-   keyboard navigable
-   visible focus
-   semantic HTML
-   label form
-   contrast memadai
-   status tidak hanya menggunakan warna
-   modal dapat ditutup dengan keyboard

### Phase 9 UI polish

Tombol utama memiliki hover/pressed/focus; danger, approve dan revision memakai
kelas semantik tersendiri. Flash success hijau dan escaped. Form assignment/review
menghubungkan error ke field melalui aria-describedby. Input catatan prasyarat
berbentuk array yang ditolak validasi tidak dirender sebagai teks old input.
Kontrol form min-width 0, tombol panjang wrapping, pagination/action groups
membungkus dan tabel tetap di scroll wrapper berlabel/focusable. Empty states dan
label enum Bahasa Indonesia existing dipertahankan (Menunggu Review/Perlu Revisi).
Tombol pending dipulihkan pada pageshow agar browser Back tidak meninggalkan form
terkunci. Desktop/mobile ditinjau pada source; verifikasi visual belum dilakukan
karena capability browser tidak tersedia. Tidak ada klaim screenshot/visual QA.

### Phase 11.1: navigasi pengelolaan kurikulum

Daftar Admin Prodi menggunakan sepuluh kolom: Tahun Perbaikan Kurikulum, Tahun Berlaku, Total SKS, Semester, Tanggal Pengesahan, Kewajiban Monev Terkait, Dokumen, Status, Terakhir Diperbarui, Aksi. Nama versi tetap sebagai teks pendukung tahun. Tanggal null ditulis Belum ditetapkan. Kewajiban yang tertaut membuka detail laporan sesuai scope. Dokumen dihitung melalui withCount.

Semester dan Dokumen memiliki tombol pada kolom masing-masing. Aksi berisi Edit, Riwayat, Ajukan Review sesuai Policy. Kurikulum terkunci menyediakan tautan Lihat, tanpa kontrol mutation. Tombol outline/primary memakai kelompok flex-wrap dan tabel scroll berlabel. Reset dan Kembali ke beranda di sidebar internal dihapus. Master Mata Kuliah tetap berada di sidebar.

Struktur Semester menyediakan Edit Semester dan Kelola Mata Kuliah per semester. Hapus hanya pada Edit Semester dalam Zona Berbahaya, dengan konfirmasi checkbox wajib untuk semester kosong. Server tetap memeriksa izin dan keterisian semester.

### Historical homepage monitoring revision (before Phase 15B)

The latest-curriculum card section is replaced with the shared seven-column
monitoring table (Faculty is a separate column). Document/external links are
buttons. The focusable wrapper scrolls internally on narrow screens. Navbar has
four entries: Beranda, Fakultas, Program Studi, Cari Mata Kuliah; the left mobile
drawer and Masuk position are unchanged. Legacy monitoring URL remains readable.
Create/edit require date, HTTP/HTTPS link and SK when absent; existing SK shows
an availability message and internal document link, without forcing reupload.

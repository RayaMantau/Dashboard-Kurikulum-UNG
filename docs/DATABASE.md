# DATABASE --- Dashboard Kurikulum UNG

## Bukti dokumen Phase 15G

Kandidat berisi 28 migrasi dan 30 tabel aplikasi. Migrasi `2026_12_11_075408_add_historical_document_restrictions` menambah `content_sha256`, `copied_from_id`, dan `copy_root_id` yang nullable pada `documents` dan `rps_documents`. Riwayat lama dipertahankan. Salinan baru menyimpan sumber dan akar penyalinan. Saat penarikan, hash dapat mencatat kecocokan byte berkas lama yang dapat dibaca pada Prodi yang sama.

`document_withdrawals` menyimpan tipe dan ID dokumen yang unik, Prodi, kurikulum, penempatan mata kuliah bila berlaku, pelaku, alasan, waktu, akar salinan dan digest bila tersedia. FK restriktif melindungi referensi Prodi, kurikulum, penempatan dan pelaku. Tipe dokumen menentukan tabel target. Layanan memeriksa referensi target dan semua relasi di dalam transaksi. Keputusan klasifikasi yang terbatas disimpan sebagai perubahan dari visibilitas null ke Public atau Internal dengan audit, sementara penarikan mempertahankan intent asli. [Validasi Phase 15G](PHASE-15G-VALIDATION.md)

## Tahun Berlaku Phase 15F

Kolom `curricula.effective_year` tetap berupa unsigned small integer yang nullable. Aplikasi mewajibkan bilangan bulat 1 hingga 65.535 untuk simpan metadata dan draft baru, serta memeriksa ulang nilai persisten sebelum submit, approve, dan publish. Tahun Perbaikan dan tanggal acuan Monev independen. Data historis, termasuk null, dipertahankan. Kandidat terdiri dari 27 migrasi dan 29 tabel. Constraint tambahan memerlukan remediasi historis berizin dan verifikasi lintas engine.

[Validasi Phase 15F](PHASE-15F-VALIDATION.md)

## RPS per penempatan mata kuliah

Migrasi `2026_12_10_045339_create_rps_documents_table` menambah `rps_documents`. FK `curriculum_course_id` unik dan menggunakan `RESTRICT`. Kolom `file_path` unik. Kolom `visibility` terindeks dan dibatasi ke `internal` (default) atau `public`. Metadata memuat nama, MIME, ukuran dalam byte, waktu pembuatan dan perubahan, serta `uploaded_by` yang menjadi NULL jika akun dihapus. RPS menumpang versi kurikulum melalui penempatan. Migrasi dimulai dengan tabel kosong dan dapat melanjutkan DDL parsial pada tabel kandidat kosong.

[Validasi Phase 15D](PHASE-15D-VALIDATION.md)


## Phase 15C ? Klasifikasi dokumen

Migrasi 2026_12_09_140034 menambah kolom enum nullable documents.visibility dan indeks nonunik documents_file_path_index. Nilai internal dan public mencatat pilihan eksplisit, legacy_public mencatat kompatibilitas, dan NULL menandai klasifikasi lama yang perlu ditinjau. SK lama ditetapkan internal. Setelah DDL parsial, migrasi dapat diulang. Backfill berjalan dalam satu transaksi. Tidak ada tabel dokumen gabungan atau perubahan data Monev. Aturan seleksi baris dan batas pemulihan dicatat dalam validasi Phase 15C.

[Validasi Phase 15C](PHASE-15C-VALIDATION.md)

## Phase 14G — Bukti pembatalan dan rekonsiliasi

`monev_verification_revocations.id` adalah PK dan FK ke `monev_verifications.id`, yang juga mengidentifikasi pengajuan. Satu pembatalan menyimpan Admin Universitas di `revoked_by`, alasan dan `revoked_at`. Penerimaan asli dan berkasnya tetap menjadi bukti historis.

`monev_reminder_reconciliations` memakai PK gabungan `monev_obligation_id, notification_id`. Keputusan `matched` atau `unrelated` menyimpan aktor, alasan dan waktu. Penerima berasal dari relasi notifikasi asli. FK pada kedua tabel membatasi penghapusan baris bukti yang dirujuk. Migrasi menambah dua tabel kosong tanpa backfill, dan penulisan mencatat audit dalam transaksi yang sama. [Rehearsal upgrade](PHASE-14G-UPGRADE-REHEARSAL.md)

## Phase 14F — Bukti pengiriman pengingat

`monev_reminder_deliveries` mengikat satu notifikasi ke kombinasi unik `monev_obligation_id`, `event_type`, dan `recipient_id`. Tabel memiliki FK ke kewajiban, pengguna, dan notifikasi serta indeks unik pada `notification_id`. Notifikasi baru dan bukti pengiriman ditulis dalam transaksi yang sama. Notifikasi lama yang cocok secara pasti dapat dirujuk dengan ID aslinya. Pemetaan ambigu ditahan untuk pemeriksaan dan tidak menghasilkan baris bukti. [Validasi Phase 14F](PHASE-14F-VALIDATION.md)

## Phase 14E — Bukti laporan dan penyelesaian Monev

- `monev_report_attempts` menyimpan pengirim, waktu pengiriman, tanggal kegiatan, hasil, dan catatan. Nomor upaya unik dalam kewajiban. Nomor tertinggi menetapkan pengajuan terkini.
- `monev_report_files` menyimpan metadata PDF dan path privat. Posisi unik dalam pengajuan, dengan posisi 0 sebagai utama.
- `monev_verifications` memakai ID pengajuan sebagai PK sekaligus FK dan mencatat satu keputusan, pelaku, waktu, dan catatan.
- `monev_completions` memakai ID kewajiban sebagai PK. FK membatasi keputusan ke pengajuan kewajiban itu. ID verifikasi dan ID kurikulum publikasi masing-masing unik. ID kurikulum kosong untuk Minor tanpa perubahan.

Migrasi menambah empat tabel dan mempertahankan data lama. [Validasi Phase 14E](PHASE-14E-VALIDATION.md)

## Phase 14D — Siklus dan kewajiban Monev

`monev_cycles` menyimpan Prodi, kurikulum pembuka dalam Prodi yang sama, `anchor_on` (DATE), `closed_at` dan audit timestamps. Slot virtual unik per Prodi berlaku selama siklus terbuka. `monev_obligations` menyimpan jenis dan `due_on` (DATE) dengan keunikan jenis per siklus. `curricula.monev_obligation_id` adalah FK nullable untuk hubungan usulan Minor atau Rekonstruksi. Identitas dan tanggal dijaga oleh service dan model. Phase 14F memakai kolom `due_on` untuk pemantauan dan pengingat. [Skema dan backfill](PHASE-14D-VALIDATION.md)

## Phase 14C — Metadata pembaruan

`curricula.update_type` dan `curricula.update_reason` nullable untuk entri awal dan data lama. Draft pembaruan memasok keduanya bersama `source_curriculum_id` dan nomor versi. `documents.copied_for_update` bernilai false secara default dan menandai salinan pada draft. Kolom tanggal pengesahan dan link file yang sudah nullable tetap kosong saat draft pembaruan dibuat. Kedua tahun independen dari indeks identitas versi.

## Phase 14B — Identitas versi

`curricula.version_number` adalah bilangan bulat positif dengan unique `(study_program_id, version_number)`. Nomor lama diisi menaik berdasarkan ID dalam Prodi. `source_curriculum_id` adalah FK nullable. Penulisan model hanya menerima sumber versi lebih tua pada Prodi yang sama. Tahun boleh berulang. Kolom virtual `unfinished_slot` membatasi satu Draft/Submitted/Revision/Approved lewat unique `(study_program_id, unfinished_slot)`. Migrasi memberi pengecualian `legacy_unfinished` hanya ke versi belum selesai tambahan yang telah ada. [Validasi dan prosedur konflik](PHASE-14B-VALIDATION.md)

## Phase 12C - Reuse audit ledger, tanpa migration

Satu audit_logs row (action curriculum.manual_reminder_sent, entity_type
App\Models\StudyProgram, entity_id Prodi) mewakili dispatch immutable dari aplikasi.
JSON new_values menyimpan UUID/sender/unit/target/type/sent_at/title/message/
recipient_count. Curriculum nullable untuk missing. notifications menerima satu
row per active Admin Prodi yang valid, semua berbagi UUID dan context snapshot.
Audit + notifikasi ditulis dalam transaksi dan cooldown dikunci via StudyProgram.
History tidak dihitung dari jumlah notification dan tidak bergantung read_at.
Retention audit event ini harus mempertahankan evidence serta cooldown 24 jam.


## 1. Entity

-   users
-   faculties
-   study_programs
-   curricula
-   semesters
-   courses
-   curriculum_courses
-   documents
-   curriculum_reviews
-   notifications
-   audit_logs

## 2. faculties

-   id PK
-   name
-   code
-   slug
-   description nullable
-   is_active
-   timestamps

## 3. study_programs

-   id PK
-   faculty_id FK
-   name
-   code
-   degree
-   slug
-   description nullable
-   accreditation nullable
-   website nullable
-   is_active
-   timestamps

## 4. users

-   id PK
-   name
-   email unique
-   password
-   role
-   faculty_id nullable
-   study_program_id nullable
-   is_active
-   last_login_at nullable
-   timestamps

Role: - `university_admin` - `faculty_admin` - `study_program_admin` -
`head_of_study_program`

Scope: - university admin: faculty_id null, study_program_id null -
faculty admin: faculty_id set, study_program_id null - prodi
admin/kaprodi: faculty_id + study_program_id set

## 5. curricula

Phase 11 menambahkan `ratified_at DATE NULL` (tanggal pengesahan resmi, berbeda
dari `approved_at`) dan `external_document_url VARCHAR(2048) NULL`. Migration
baru additive; existing rows bernilai null tanpa backfill buatan. `year` dipakai
kembali sebagai tahun versi/perbaikan; tidak ada revision_year duplikat dan
tidak ada unique tahun. Tenggat Monev disimpan pada kewajiban siklus.

-   id PK
-   study_program_id FK
-   name
-   year
-   effective_year nullable
-   total_sks decimal
-   total_semesters integer
-   description nullable
-   status enum: draft/submitted/revision/approved/published/archived
-   submitted_at nullable
-   approved_at nullable
-   published_at nullable
-   archived_at nullable
-   created_by FK users
-   updated_by FK users nullable
-   timestamps

Setiap versi adalah record baru.

## 6. semesters

-   id PK
-   curriculum_id FK
-   semester_number
-   name
-   total_sks
-   timestamps

Kontrak Semester Phase 7C: `curricula.total_semesters` adalah jumlah semester
yang direncanakan/diizinkan; baris `semesters` adalah struktur aktual. Nomor harus
1..total_semesters dan unique per curriculum. Struktur boleh belum lengkap pada
draft/revision, tetapi submission mensyaratkan set nomor tepat 1..total_semesters.
Metadata total_semesters tidak boleh diturunkan di bawah nomor tertinggi existing.
Tidak ada pembuatan semester otomatis. Nama baru/hasil edit dihasilkan server
sebagai `Semester {semester_number}`; total_sks tetap metadata manual.
Semester berisi CurriculumCourse tidak boleh dihapus melalui aplikasi meskipun
FK database memakai cascade. Semester kosong dapat dihapus saat draft/revision.

## 7. courses

-   id PK
-   study_program_id FK
-   code
-   name
-   description nullable
-   timestamps

Course adalah master course per Program Studi.

## 8. curriculum_courses

-   id PK
-   curriculum_id FK
-   semester_id FK
-   course_id FK
-   course_code string(255) NOT NULL, tanpa default: snapshot kode
-   course_name string(255) NOT NULL, tanpa default: snapshot nama
-   sks decimal
-   course_type enum: wajib/pilihan
-   prerequisite_notes nullable
-   is_active
-   timestamps

SKS/semester dapat berubah antar versi tanpa mengubah master course.

Phase 7D memakai unique `(curriculum_id, course_id)`: satu Course hanya sekali
per Curriculum, termasuk lintas semester. `sks` decimal(4,2) divalidasi 0..99.99,
maksimal dua desimal. Attachment baru memakai `is_active = true`; UI tidak
mengubah status attachment existing. Update hanya menerima semester, SKS, jenis,
dan catatan prasyarat. Penghapusan hanya attachment pada draft/revision;
Course master, Semester, dan Curriculum tetap ada. Total SKS manual tidak disinkronkan.

Identitas kode/nama diambil dari Course di server saat attachment pertama kali
dibuat. Snapshot tidak berubah saat master Course diedit, struktur attachment
diubah, atau workflow submit/revisi/approve/publish/archive berjalan. Tampilan
kurikulum historis wajib menggunakan `course_code` dan `course_name` pada
CurriculumCourse, bukan `course.code`/`course.name`. `course_id` tetap menjadi
referensi master, dan penggantiannya pada attachment existing belum didukung.

Migration Phase 6E menambahkan kolom nullable, melakukan backfill Query Builder
per 500 ID secara berurutan, kemudian mewajibkan NOT NULL tanpa default kosong.
Semua atribut lama termasuk timestamps dipertahankan. Sumber Course yang hilang,
kosong, atau melebihi 255 karakter menyebabkan kegagalan yang jelas.
Backfill hanya menyimpan **metadata Course terbaik yang tersedia saat migration**;
nilai historis sebelum perubahan master tidak dapat direkonstruksi secara pasti.

Tidak ada snapshot deskripsi. Jika Phase 8 menampilkan deskripsi sebagai data
versi historis, keputusan ini harus ditinjau kembali. FK `course_id` masih cascade
delete: penghapusan langsung Course di database dapat menghapus attachment.
Hard delete Course melalui aplikasi tetap tidak disediakan.

## 9. documents

-   id PK
-   curriculum_id FK
-   title
-   file_name
-   file_path
-   file_type
-   file_size
-   uploaded_by FK users
-   timestamps

Kontrak Phase 7E: title/file_name/file_path/file_type adalah string(255).
file_size adalah unsigned bigint nullable; upload aplikasi selalu mengisinya
dalam byte, bukan KB/MB. curriculum_id cascade-delete; uploaded_by restrict-delete.
Relasi Document adalah curriculum() dan uploader(). Tidak ada kategori, official
flag, status dokumen, atau nomor versi.

Server menetapkan curriculum_id, nama display aman, path private, MIME terdeteksi
(`application/pdf`), ukuran aktual, dan uploaded_by. File fisik disimpan terpisah
dari nama display dengan UUID. Satu PDF attached memenuhi prasyarat dokumen MVP;
penghapusan dokumen terakhir pada draft/revision diperbolehkan, tetapi submission
kemudian ditolak sampai tersedia dokumen lagi. Tidak ada edit/replace/move.

## 10. curriculum_reviews

-   id PK
-   curriculum_id FK
-   reviewer_id FK users
-   status enum: submitted/approved/revision
-   notes nullable
-   reviewed_at nullable
-   timestamps

## 11. notifications

-   id PK
-   user_id FK
-   type
-   title
-   message
-   data JSON nullable
-   read_at nullable
-   timestamps

## 12. audit_logs

-   id PK
-   user_id nullable
-   action
-   entity_type
-   entity_id nullable
-   old_values JSON nullable
-   new_values JSON nullable
-   ip_address nullable
-   user_agent nullable
-   created_at

## 13. Relationships

``` text
faculties 1:N study_programs
study_programs 1:N curricula
curricula 1:N semesters
curricula 1:N documents
curricula 1:N curriculum_courses
courses N:1 study_programs
curriculum_courses N:1 courses
users 1:N curriculum_reviews
users 1:N notifications
users 1:N audit_logs
curricula 1:N curriculum_reviews
```

## 14. Constraints

-   FK menggunakan referential integrity.
-   `users.email` unique.
-   `study_programs.slug` unique.
-   Curriculum published aktif maksimal satu per Program Studi.
-   Course code sebaiknya unique dalam scope Program Studi.
-   Jangan hard-delete published/archived curriculum.
-   Delete draft harus mempertimbangkan child records.

## 15. Index

Minimal index: - curricula.study_program_id - curricula.status -
curricula.year - semesters.curriculum_id - courses.study_program_id -
curriculum_courses.curriculum_id - curriculum_courses.semester_id -
curriculum_courses.course_id - notifications.user_id/read_at -
audit_logs.entity_type/entity_id

## Monitoring revision: document types

Migration `2026_11_17_134305_add_document_type_to_documents_table` adds
`documents.document_type VARCHAR(32) NOT NULL DEFAULT 'curriculum'`. Existing rows
remain ordinary curriculum documents. Constants Document::CURRICULUM and
Document::RATIFICATION_DECREE identify ordinary documents and internal SK. No title
parsing, separate storage, new workflow status, or reminder table is introduced.

Historical reminder payloads retain their curriculum IDs, Prodi IDs, reminder types and due dates. Phase 14F adds obligation-based delivery identity using the ledger described above.

Do not roll back the document_type migration while SK records exist: old code
would treat them as ordinary public documents. Disable public document access and
restore a consistent pre-release DB/private-file backup if rollback is necessary.

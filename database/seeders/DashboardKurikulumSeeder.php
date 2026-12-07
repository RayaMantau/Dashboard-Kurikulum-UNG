<?php

namespace Database\Seeders;

use App\Enums\CourseType;
use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumReviewService;
use App\Services\Curriculum\CurriculumService;
use App\Services\Curriculum\CurriculumSubmissionService;
use App\Services\Curriculum\MonevReminderService;
use App\Services\Document\DocumentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DashboardKurikulumSeeder extends Seeder
{
    private const DATASET = 'simkur-phase12a-demo-v1';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Seeder demo hanya boleh dijalankan pada lingkungan local atau testing.');
        }
        if (AuditLog::query()->where('action', 'demo.seeded')->where('new_values->dataset', self::DATASET)->exists()) {
            $this->command?->info('Dataset demo sudah tersedia; tidak ada data yang diubah.');

            return;
        }

        $units = [
            'FT' => ['Fakultas Teknik', ['TS' => 'Teknik Sipil', 'SI' => 'Sistem Informasi', 'TI' => 'Teknik Informatika', 'TE' => 'Teknik Elektro', 'TIN' => 'Teknik Industri']],
            'FE' => ['Fakultas Ekonomi', ['MN' => 'Manajemen', 'AK' => 'Akuntansi']],
        ];
        $emails = ['admin.universitas@example.test', 'admin.fakultas@example.test', 'admin.fakultas.ekonomi@example.test'];
        $programSlugs = [];
        foreach ($units as [$facultyName, $programs]) {
            foreach ($programs as $code => $name) {
                $programSlugs[] = Str::slug($name);
                $emails[] = $this->email('admin.prodi', $code);
                $emails[] = $this->email('kaprodi', $code);
            }
        }
        // Reserved demo identities must never overwrite existing institutional data.
        if (User::whereIn('email', $emails)->exists()
            || Faculty::whereIn('code', array_keys($units))->orWhereIn('slug', ['fakultas-teknik', 'fakultas-ekonomi'])->exists()
            || StudyProgram::whereIn('slug', $programSlugs)->exists()) {
            throw new RuntimeException('Identitas demo bertabrakan dengan data existing. Seeder dibatalkan tanpa menimpa data.');
        }

        DB::transaction(function () use ($units): void {
            $publisher = $this->user('Admin Universitas', 'admin.universitas@example.test', UserRole::UNIVERSITY_ADMIN);
            $actors = [];
            foreach ($units as $facultyCode => [$name, $programs]) {
                $faculty = Faculty::create(['name' => $name, 'code' => $facultyCode, 'slug' => Str::slug($name), 'description' => 'DATA SIMULASI - '.self::DATASET, 'is_active' => true]);
                $this->user('Admin '.$name, $facultyCode === 'FT' ? 'admin.fakultas@example.test' : 'admin.fakultas.ekonomi@example.test', UserRole::FACULTY_ADMIN, $faculty->id);
                foreach ($programs as $code => $programName) {
                    $program = StudyProgram::create(['faculty_id' => $faculty->id, 'name' => $programName, 'code' => $code, 'degree' => 'S1', 'slug' => Str::slug($programName), 'description' => 'DATA SIMULASI - '.self::DATASET, 'is_active' => true]);
                    $actors[$code] = [
                        $this->user('Admin Prodi '.$programName, $this->email('admin.prodi', $code), UserRole::STUDY_PROGRAM_ADMIN, $faculty->id, $program->id),
                        $this->user('Kaprodi '.$programName, $this->email('kaprodi', $code), UserRole::HEAD_OF_STUDY_PROGRAM, $faculty->id, $program->id),
                    ];
                }
            }
            $today = CarbonImmutable::today(config('app.timezone'));
            $scenarios = [
                ['TS', 'Arsip', 3, 'published', true],
                ['TS', 'Aktif Minor', 1, 'published', true],
                ['TS', 'Perlu Revisi', 0, 'revision', true],
                ['SI', 'Aktif Rekonstruksi', 5, 'published', true],
                ['SI', 'Menunggu Publikasi', 0, 'approved', true],
                ['TI', 'Aktif Terbaru', 1, 'published', true],
                ['TE', 'Draft Lengkap', 0, 'draft', true],
                ['MN', 'Draft Belum Lengkap', 0, 'draft', false],
                ['AK', 'Menunggu Review', 0, 'submitted', true],
            ];
            foreach ($scenarios as [$code, $label, $years, $status, $complete]) {
                [$admin, $head] = $actors[$code];
                $curriculum = $this->curriculum($admin, $label, $today->subYearsNoOverflow($years), $complete);
                if ($status === 'draft') {
                    continue;
                }
                app(CurriculumSubmissionService::class)->submit($admin, $curriculum);
                if ($status === 'revision') {
                    app(CurriculumReviewService::class)->requestRevision($head, $curriculum, "Perbaiki pemetaan capaian pembelajaran pada Semester 3 dan 4.\nLengkapi uraian prasyarat serta konsistensi referensi dokumen.\nDATA SIMULASI: catatan ini bukan hasil penilaian resmi.");
                } elseif (in_array($status, ['approved', 'published'], true)) {
                    app(CurriculumReviewService::class)->approve($head, $curriculum, 'DATA SIMULASI - struktur dan dokumen telah ditinjau Kaprodi.');
                    if ($status === 'published') {
                        app(CurriculumPublicationService::class)->publish($publisher, $curriculum);
                    }
                }
            }
            app(MonevReminderService::class)->send();
            AuditLog::create(['user_id' => $publisher->id, 'action' => 'demo.seeded', 'entity_type' => Faculty::class, 'entity_id' => $actors['TS'][0]->faculty_id,
                'new_values' => ['dataset' => self::DATASET], 'created_at' => now()]);
        });
    }

    private function email(string $role, string $code): string
    {
        return $role.($code === 'TS' ? '' : '.'.strtolower($code)).'@example.test';
    }

    private function user(string $name, string $email, UserRole $role, ?int $faculty = null, ?int $program = null): User
    {
        return User::create(['name' => 'Demo '.$name, 'email' => $email, 'password' => 'password', 'role' => $role,
            'faculty_id' => $faculty, 'study_program_id' => $program, 'is_active' => true]);
    }

    private function curriculum(User $admin, string $label, CarbonImmutable $ratified, bool $complete): Curriculum
    {
        $temporary = tempnam(sys_get_temp_dir(), 'simkur-demo-');
        if ($temporary === false) {
            throw new RuntimeException('Tidak dapat membuat PDF demo sementara.');
        }
        try {
            file_put_contents($temporary, $this->pdf());
            $file = new UploadedFile($temporary, 'data-simulasi.pdf', 'application/pdf', null, true);
            $metadata = [
                'name' => 'DATA SIMULASI - '.$admin->studyProgram->name.' - '.$label,
                'year' => $ratified->year, 'effective_year' => $ratified->year,
                'ratified_at' => $ratified->toDateString(), 'external_document_url' => 'https://example.test/simulasi/kurikulum.pdf',
                'total_sks' => 144, 'total_semesters' => 8, 'description' => 'DATA SIMULASI - bukan kurikulum resmi UNG.',
            ];
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($admin->study_program_id);
            $previousVersion = (int) $program->curricula()->max('version_number');
            if ($previousVersion === 0) {
                $curriculum = app(CurriculumService::class)->saveMetadata($admin, $metadata + ['sk' => $file]);
            } else {
                // Seed synthetic versions for newly created demo programs through the same database constraints.
                $curriculum = new Curriculum($metadata + [
                    'study_program_id' => $program->id, 'status' => CurriculumStatus::DRAFT,
                    'created_by' => $admin->id, 'updated_by' => $admin->id,
                ]);
                $curriculum->version_number = $previousVersion + 1;
                $curriculum->save();
                app(DocumentService::class)->upload($admin, $curriculum, 'SK Pengesahan Kurikulum', $file, Document::RATIFICATION_DECREE);
                AuditLog::create([
                    'user_id' => $admin->id, 'action' => 'curriculum.created', 'entity_type' => Curriculum::class,
                    'entity_id' => $curriculum->id, 'new_values' => $curriculum->getAttributes(), 'created_at' => now(),
                ]);
            }
            if (! $complete) {
                return $curriculum;
            }
            app(DocumentService::class)->upload($admin, $curriculum, 'Dokumen Kurikulum - DATA SIMULASI', $file);
            $names = [
                ['Pendidikan Agama', 'Pancasila', 'Bahasa Indonesia', 'Matematika Dasar', 'Pengantar Keilmuan', 'Literasi Digital'],
                ['Kewarganegaraan', 'Bahasa Inggris', 'Statistika', 'Logika dan Penalaran', 'Dasar Pemrograman', 'Komunikasi Akademik'],
                ['Metode Numerik', 'Analisis Sistem', 'Manajemen Proyek', 'Metode Penelitian', 'Praktikum Dasar', 'Etika Profesi'],
                ['Pemodelan Sistem', 'Riset Operasi', 'Teknologi Terapan', 'Analisis Data', 'Praktikum Lanjut', 'Ekonomi Rekayasa'],
                ['Perancangan Sistem', 'Pengendalian Mutu', 'Sistem Informasi', 'Inovasi Teknologi', 'Kewirausahaan', 'Proyek Terapan'],
                ['Optimasi Sistem', 'Evaluasi Kinerja', 'Manajemen Risiko', 'Penelitian Terapan', 'Pilihan Keahlian I', 'Pilihan Keahlian II'],
                ['Seminar Proposal', 'Pengabdian Masyarakat', 'Profesionalisme', 'Proyek Kolaborasi', 'Pilihan Keahlian III', 'Pilihan Keahlian IV'],
                ['Skripsi', 'Magang', 'Proyek Integrasi'],
            ];
            foreach ($names as $index => $courses) {
                $semester = Semester::create(['curriculum_id' => $curriculum->id, 'semester_number' => $index + 1, 'name' => 'Semester '.($index + 1), 'total_sks' => 18]);
                foreach ($courses as $number => $name) {
                    $course = Course::firstOrCreate(['study_program_id' => $admin->study_program_id, 'code' => $admin->studyProgram->code.($index + 1).sprintf('%02d', $number + 1)],
                        ['name' => $name, 'description' => 'DATA SIMULASI']);
                    $attachment = new CurriculumCourse(['curriculum_id' => $curriculum->id, 'semester_id' => $semester->id, 'course_id' => $course->id,
                        'sks' => $index === 7 ? 6 : 3, 'course_type' => str_starts_with($name, 'Pilihan') ? CourseType::ELECTIVE : CourseType::REQUIRED, 'is_active' => true]);
                    $attachment->captureCourseIdentity();
                    $attachment->save();
                }
            }

            return $curriculum;
        } finally {
            unlink($temporary);
        }
    }

    private function pdf(): string
    {
        $text = 'BT /F1 20 Tf 60 760 Td (DATA SIMULASI - SIMKUR UNG) Tj 0 -36 Td /F1 12 Tf (Dokumen dummy untuk demo lokal, bukan dokumen resmi.) Tj 0 -24 Td (Tidak mengandung tanda tangan atau pengesahan asli.) Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($text).">>\nstream\n".$text."\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}

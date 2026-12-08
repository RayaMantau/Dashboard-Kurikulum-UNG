<?php

namespace App\Http\Controllers;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Http\Requests\StoreMonevReportRequest;
use App\Models\Curriculum;
use App\Models\Faculty;
use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\MonevReportFile;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Services\Curriculum\CurriculumUpdateService;
use App\Services\Curriculum\MonevReminderService;
use App\Services\Curriculum\MonevReportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonevReportController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('verify', MonevObligation::class);
        $filters = $request->validate([
            'faculty_id' => ['nullable', 'integer', 'min:1'],
            'study_program_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', Rule::enum(MonevObligationType::class)],
            'state' => ['nullable', Rule::in(array_keys(MonevReportAttempt::STATES))],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $state = $filters['state'] ?? null;
        $query = MonevObligation::query()->with(['cycle.studyProgram.faculty', 'currentReport.verification.revocation'])
            ->whereHas('cycle.studyProgram', function (Builder $query) use ($filters): void {
                $query->when($filters['faculty_id'] ?? null, fn (Builder $query, int|string $id): Builder => $query->where('faculty_id', $id))
                    ->when($filters['study_program_id'] ?? null, fn (Builder $query, int|string $id): Builder => $query->whereKey($id))
                    ->when($filters['search'] ?? null, fn (Builder $query, string $search): Builder => $query->where(
                        fn (Builder $query): Builder => $query->whereLike('name', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%'),
                    ));
            })
            ->when($filters['type'] ?? null, fn (Builder $query, string $type): Builder => $query->where('type', $type));

        match ($state) {
            'missing' => $query->doesntHave('currentReport'),
            'pending' => $query->whereHas('currentReport', fn (Builder $query): Builder => $query->doesntHave('verification')),
            'verified' => $query->whereHas('currentReport.verification', fn (Builder $query): Builder => $query->where('decision', 'verified')->doesntHave('revocation')),
            'revision' => $query->whereHas('currentReport.verification', fn (Builder $query): Builder => $query->where('decision', 'revision')),
            'revoked' => $query->has('currentReport.verification.revocation'),
            default => $query->has('currentReport'),
        };

        $query->orderByDesc(MonevReportAttempt::query()->select('submitted_at')
            ->whereColumn('monev_obligation_id', 'monev_obligations.id')->orderByDesc('attempt_number')->limit(1))->orderByDesc('id');

        return view('internal.monev-report-queue', [
            'obligations' => $query->paginate(15)->appends($filters),
            'faculties' => Faculty::query()->orderBy('name')->get(['id', 'name']),
            'studyPrograms' => StudyProgram::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function show(StudyProgram $studyProgram, MonevObligation $obligation, MonevReportService $service, MonevReminderService $reminders): View
    {
        $this->authorizeView($studyProgram, $obligation);
        $obligation->load(['currentReport.verification.revocation', 'completion.curriculum', 'curriculumUpdates',
            'reportAttempts' => fn ($query) => $query->orderByDesc('attempt_number'),
            'reportAttempts.submitter', 'reportAttempts.files', 'reportAttempts.verification.verifier', 'reportAttempts.verification.revocation.actor',
        ]);
        $editableLegacy = collect();
        if (Gate::allows('submit', $obligation) && $obligation->cycle->closed_at === null && $obligation->acceptsCurriculumUpdate()) {
            $type = $obligation->type === MonevObligationType::MINOR ? CurriculumUpdateType::MONEV_MINOR : CurriculumUpdateType::RECONSTRUCTION;
            $editableLegacy = $studyProgram->curricula()->where('update_type', $type)->whereNull('monev_obligation_id')
                ->whereIn('status', [CurriculumStatus::DRAFT, CurriculumStatus::REVISION])->get();
        }

        $canVerify = Gate::allows('verify', MonevObligation::class);
        $canRevoke = $canVerify && $service->canRevoke($obligation, $obligation->currentReport);
        $legacyReminders = $canVerify ? $reminders->reconciliationCandidates($obligation)->load('user') : collect();

        return view('internal.monev-report', compact('studyProgram', 'obligation', 'editableLegacy', 'canRevoke', 'legacyReminders'));
    }

    public function reconcileReminder(Request $request, StudyProgram $studyProgram, MonevObligation $obligation, Notification $notification, MonevReminderService $service): RedirectResponse
    {
        Gate::authorize('verify', MonevObligation::class);
        $this->authorizeView($studyProgram, $obligation);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['matched', 'unrelated'])],
            'reason' => ['required', 'string', 'max:10000'],
            'confirm_reconciliation' => ['accepted'],
        ], [
            'decision.required' => 'Pilih hasil pemeriksaan bukti.',
            'decision.in' => 'Hasil pemeriksaan tidak valid.',
            'reason.required' => 'Alasan rekonsiliasi wajib diisi.',
            'reason.max' => 'Alasan rekonsiliasi maksimal 10.000 karakter.',
            'confirm_reconciliation.accepted' => 'Konfirmasikan bahwa bukti historis sudah diperiksa.',
        ]);
        $service->reconcile($request->user(), $studyProgram, $obligation, $notification, $data['decision'], $data['reason']);

        return to_route('internal.monev-reports.show', [$studyProgram, $obligation])->with('success', 'Keputusan rekonsiliasi pengingat disimpan.');
    }

    public function revoke(Request $request, StudyProgram $studyProgram, MonevObligation $obligation, MonevReportAttempt $attempt, MonevReportService $service): RedirectResponse
    {
        Gate::authorize('verify', MonevObligation::class);
        $this->authorizeView($studyProgram, $obligation);
        abort_unless($attempt->monev_obligation_id === $obligation->id, 404);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:10000'],
        ], ['reason.required' => 'Alasan pembatalan verifikasi wajib diisi.', 'reason.max' => 'Alasan pembatalan maksimal 10.000 karakter.']);
        $service->revoke($request->user(), $studyProgram, $obligation, $attempt, $data['reason']);

        return to_route('internal.monev-reports.show', [$studyProgram, $obligation])->with('success', 'Verifikasi dibatalkan. Admin Prodi perlu mengunggah ulang laporan.');
    }

    public function store(StoreMonevReportRequest $request, StudyProgram $studyProgram, MonevObligation $obligation, MonevReportService $service): RedirectResponse
    {
        $service->submit($request->user(), $studyProgram, $obligation, $request->validated());

        return to_route('internal.monev-reports.show', [$studyProgram, $obligation])->with('success', 'Laporan Monev dikirim untuk verifikasi.');
    }

    public function decide(Request $request, StudyProgram $studyProgram, MonevObligation $obligation, MonevReportAttempt $attempt, MonevReportService $service): RedirectResponse
    {
        Gate::authorize('verify', MonevObligation::class);
        $this->authorizeView($studyProgram, $obligation);
        abort_unless($attempt->monev_obligation_id === $obligation->id, 404);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'revision'])],
            'note' => ['required_if:decision,revision', 'nullable', 'string', 'max:10000'],
        ], ['note.required_if' => 'Catatan yang menjelaskan revisi wajib diisi.']);
        $service->verify($request->user(), $studyProgram, $obligation, $attempt, $data['decision'], $data['note'] ?? null);

        return to_route('internal.monev-reports.show', [$studyProgram, $obligation])->with('success', 'Keputusan verifikasi disimpan.');
    }

    public function download(StudyProgram $studyProgram, MonevObligation $obligation, MonevReportAttempt $attempt, MonevReportFile $file, MonevReportService $service): StreamedResponse
    {
        $this->authorizeView($studyProgram, $obligation);
        abort_unless($attempt->monev_obligation_id === $obligation->id && $file->monev_report_attempt_id === $attempt->id, 404);
        abort_unless($service->available($obligation, $file), 404);

        $name = Str::finish(preg_replace('/\.pdf$/i', '', $file->original_name), '.pdf');

        return Storage::disk('documents')->download($file->path, $name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function link(Request $request, StudyProgram $studyProgram, MonevObligation $obligation, Curriculum $curriculum, CurriculumUpdateService $service): RedirectResponse
    {
        $this->authorizeView($studyProgram, $obligation);
        Gate::authorize('submit', $obligation);
        abort_unless($curriculum->study_program_id === $studyProgram->id, 404);
        $request->validate(['confirm_link' => ['accepted']], ['confirm_link.accepted' => 'Konfirmasikan kaitan versi kurikulum dengan kewajiban ini.']);
        $service->linkLegacyObligation($request->user(), $obligation, $curriculum);

        return to_route('internal.monev-reports.show', [$studyProgram, $obligation])->with('success', 'Versi kurikulum berhasil dikaitkan dengan kewajiban Monev.');
    }

    private function authorizeView(StudyProgram $studyProgram, MonevObligation $obligation): void
    {
        abort_unless($obligation->cycle->study_program_id === $studyProgram->id, 404);
        Gate::authorize('view', $obligation);
    }
}

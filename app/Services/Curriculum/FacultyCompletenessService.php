<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

class FacultyCompletenessService
{
    public function __construct(private CurriculumSubmissionService $submission, private MonevProgressService $progress) {}

    public function faculty(User $actor): Faculty
    {
        Gate::forUser($actor)->authorize('access-role', UserRole::FACULTY_ADMIN->value);
        $faculty = Faculty::query()->find($actor->faculty_id);
        abort_unless($faculty?->is_active, 403);

        return $faculty;
    }

    /** @return Builder<StudyProgram> */
    private function programs(Faculty $faculty): Builder
    {
        return StudyProgram::query()->where('faculty_id', $faculty->id)->where('is_active', true);
    }

    /**
     * Counts refer to distinct active programs, independent of filters/pagination.
     *
     * @param  array{search?: ?string, status?: ?string, completeness?: ?string, page?: mixed}  $filters
     * @return array<string, mixed>
     */
    public function listing(User $actor, array $filters): array
    {
        $faculty = $this->faculty($actor);
        $states = [];
        foreach ($this->programs($faculty)->pluck('id') as $id) {
            $states[$id] = ['current' => null, 'pending' => null, 'archive' => null,
                'pending_count' => 0, 'pending_incomplete' => 0, 'unsubmitted_count' => 0,
                'pending_statuses' => [], 'pending_completeness' => [], 'reminder_count' => 0];
        }
        $query = Curriculum::query()->whereIn('study_program_id', $this->programs($faculty)->select('id'))
            ->select(['id', 'study_program_id', 'name', 'year', 'total_sks', 'total_semesters',
                'ratified_at', 'external_document_url', 'status', 'published_at', 'effective_year', 'version_number']);
        // Retain only current/representative/archive summaries per program, never every version or document.
        $this->submission->withReadiness($query)->chunkById(200, function (Collection $versions) use (&$states): void {
            foreach ($versions as $version) {
                $assessment = $this->submission->readiness($version);
                $version->unsetRelation('semesters');
                $state = &$states[$version->study_program_id];
                $state['reminder_count'] += (int) (FacultyReminderService::reason($version, $assessment) !== null);
                $candidate = ['curriculum' => $version, 'assessment' => $assessment];
                $slot = match ($version->status) {
                    CurriculumStatus::PUBLISHED => 'current',
                    CurriculumStatus::ARCHIVED => 'archive',
                    default => 'pending',
                };
                $existing = $state[$slot]['curriculum'] ?? null;
                $rank = fn (Curriculum $item): array => [$slot === 'current' ? ($item->published_at?->format('Y-m-d H:i:s') ?? '') : $item->year, $item->id];
                if ($existing === null || $rank($version) > $rank($existing)) {
                    $state[$slot] = $candidate;
                }
                if ($slot === 'pending') {
                    $state['pending_count']++;
                    $state['pending_incomplete'] += (int) ! $assessment['is_ready'];
                    $state['unsubmitted_count'] += (int) ($assessment['is_ready'] && in_array($version->status, [CurriculumStatus::DRAFT, CurriculumStatus::REVISION], true));
                    $state['pending_statuses'][$version->status->value] = true;
                    $state['pending_completeness'][$assessment['is_ready'] ? 'complete' : 'incomplete'] = true;
                }
                unset($state);
            }
        });
        $summary = array_fill_keys(['total', 'none', 'incomplete', 'unsubmitted', 'submitted', 'revision', 'approved', 'published'], 0);
        $rows = collect();
        $matching = [];
        foreach ($states as $id => $state) {
            $row = $this->describe($state);
            $summary['total']++;
            foreach (array_diff(array_keys($summary), ['total']) as $key) {
                $summary[$key] += (int) $row['flags'][$key];
            }
            if ((! filled($filters['status'] ?? null) || in_array($filters['status'], $row['statuses'], true))
                && (! filled($filters['completeness'] ?? null) || in_array($filters['completeness'], $row['completeness'], true))) {
                $matching[] = $id;
            }
            $rows[$id] = $row;
        }
        $query = $this->programs($faculty)->whereIn('id', $matching);
        if (filled($filters['search'] ?? null)) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn (Builder $query) => $query->whereLike('name', $search)->orWhereLike('code', $search));
        }
        $programs = $this->progress->withCurrent($this->progress->filter($query, $filters['monev'] ?? null))->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();
        $rows = $rows->only($programs->pluck('id')->all());

        return compact('faculty', 'summary', 'programs', 'rows', 'filters');
    }

    /**
     * Relevant versions: all pending + current published; newest archive only if neither exists.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function describe(array $state): array
    {
        $representative = $state['pending'] ?? $state['current'] ?? $state['archive'];
        $statuses = $state['pending_statuses'];
        $completeness = $state['pending_completeness'];
        $other = $state['current'] ?? ($state['pending'] === null ? $state['archive'] : null);
        if ($other !== null) {
            $statuses[$other['curriculum']->status->value] = true;
            $completeness[$other['assessment']['is_ready'] ? 'complete' : 'incomplete'] = true;
        }
        if ($representative === null) {
            $statuses = $completeness = ['none' => true];
        }
        if ($state['unsubmitted_count'] > 0) {
            $statuses['unsubmitted'] = true;
        }
        $flags = [
            'none' => $representative === null, 'incomplete' => isset($completeness['incomplete']),
            'unsubmitted' => $state['unsubmitted_count'] > 0, 'submitted' => isset($statuses['submitted']),
            'revision' => isset($statuses['revision']), 'approved' => isset($statuses['approved']),
            'published' => $state['current'] !== null,
        ];

        return ['reminder_count' => $representative === null ? 1 : $state['reminder_count'], 'current' => $state['current']['curriculum'] ?? null, 'representative' => $representative['curriculum'] ?? null,
            'pending_count' => $state['pending_count'], 'pending_incomplete' => $state['pending_incomplete'],
            'unsubmitted_count' => $state['unsubmitted_count'], 'statuses' => array_keys($statuses),
            'completeness' => array_keys($completeness), 'flags' => $flags,
            'assessment' => $representative['assessment'] ?? ['is_ready' => false, 'percentage' => 0, 'errors' => [], 'checks' => []]];
    }

    /** @return array<string, mixed> */
    public function detail(User $actor, StudyProgram $program): array
    {
        $faculty = $this->faculty($actor);
        Gate::forUser($actor)->authorize('view', $program);
        abort_unless($program->is_active && $program->faculty_id === $faculty->id, 403);
        $program->setRelation('faculty', $faculty);
        $current = $program->curricula()->where('status', CurriculumStatus::PUBLISHED)->orderByDesc('published_at')->orderByDesc('id')->first();
        $versions = $this->submission->withReadiness($program->curricula()->getQuery())
            ->with('latestRevision')->orderByDesc('year')->orderByDesc('id')->paginate(15)->withQueryString();
        $assessments = [];
        foreach ($versions as $version) {
            $version->setRelation('studyProgram', $program);
            Gate::forUser($actor)->authorize('view', $version);
            $assessments[$version->id] = $this->submission->readiness($version);
        }

        $monevProgram = $this->progress->forProgram($program, $actor);

        return compact('faculty', 'program', 'current', 'versions', 'assessments', 'monevProgram');
    }
}

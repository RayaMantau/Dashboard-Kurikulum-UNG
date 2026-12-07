<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\MonevObligation;
use App\Models\User;

class MonevReportPolicy
{
    public function view(User $user, MonevObligation $obligation): bool
    {
        return app(MonevCyclePolicy::class)->viewForProgram($user, $obligation->cycle->studyProgram);
    }

    public function submit(User $user, MonevObligation $obligation): bool
    {
        $program = $obligation->cycle->studyProgram;

        return $user->role === UserRole::STUDY_PROGRAM_ADMIN && $this->view($user, $obligation)
            && $program->is_active && $program->faculty->is_active;
    }

    public function verify(User $user): bool
    {
        return $user->is_active && $user->role === UserRole::UNIVERSITY_ADMIN;
    }
}

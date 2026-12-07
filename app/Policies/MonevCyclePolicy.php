<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\StudyProgram;
use App\Models\User;

class MonevCyclePolicy
{
    public function resolveForProgram(User $user, StudyProgram $program): bool
    {
        return $user->is_active && $user->role === UserRole::UNIVERSITY_ADMIN
            && $program->is_active && $program->faculty?->is_active;
    }

    public function viewForProgram(User $user, StudyProgram $program): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role) {
            UserRole::UNIVERSITY_ADMIN => true,
            UserRole::FACULTY_ADMIN => $user->faculty_id === $program->faculty_id && $program->is_active && $program->faculty->is_active,
            UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM => $user->study_program_id === $program->id,
            default => false,
        };
    }
}

<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use App\Support\TeacherPanel;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['secretary', 'admin'])
            || ($user->hasRole('teacher') && $user->can('view_assigned_students'));
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->hasRole('teacher')) {
            return $user->can('view_assigned_students') && $user->teacher && $student->enrollments()
                ->whereIn('classroom_id', TeacherPanel::classroomIds($user, currentYearOnly: false))
                ->exists();
        }

        return $user->hasAnyRole(['secretary', 'admin']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['secretary', 'admin']);
    }

    public function update(User $user, Student $student): bool
    {
        return $user->hasAnyRole(['secretary', 'admin']);
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->hasRole('admin');
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole('admin');
    }
}

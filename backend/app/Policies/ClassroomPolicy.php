<?php

namespace App\Policies;

use App\Models\Classroom;
use App\Models\User;

/** Who may do what with a class. Used as `can:view,classroom` and `can:manage,classroom` on the routes. */
class ClassroomPolicy
{
    /** The lecturer and the students in it. */
    public function view(User $user, Classroom $classroom): bool
    {
        return $classroom->isTaughtBy($user) || $classroom->hasStudent($user);
    }

    /** Only the lecturer: decks, students, deleting the class. */
    public function manage(User $user, Classroom $classroom): bool
    {
        return $classroom->isTaughtBy($user);
    }
}

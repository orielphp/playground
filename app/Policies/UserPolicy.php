<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A content-negotiated prefill is a second authorization surface on one URL: the prefill GETs the
 * action's url and reads the record out, while the mutation PUTs to it. Authorizing the Edit
 * action covers the write, so the read is guarded on its own.
 *
 * A real application would ask about the viewer. This playground has no authentication, so
 * `$viewer` is always null; the demo applies a record-level rule instead, the one the users table
 * uses: the workspace owner is privileged, so the table draws no checkbox for it and the prefill
 * refuses to serve it.
 */
class UserPolicy
{
    /**
     * The prefill read. `$viewer` is nullable because the demo pages are public: otherwise the
     * Gate would skip the policy for a guest and fail closed for every caller, which looks like
     * the guard working while proving nothing.
     */
    public function prefill(?User $viewer, User $record): Response
    {
        return $record->isWorkspaceOwner()
            ? Response::deny('The workspace owner is not served over the prefill channel.')
            : Response::allow();
    }
}

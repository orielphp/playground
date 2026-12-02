<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A content-negotiated prefill is a second authorization surface on one URL: the prefill GETs the
 * action's url and reads the record out, while the mutation PUTs to it. The Edit action
 * declares no authorization of its own, so the read is guarded here and the write by the
 * controller.
 *
 * A real application would ask about the viewer. Signing in is optional here, so `$viewer` is
 * null for a guest; the demo applies a record-level rule instead, the one the users table uses: the workspace owner is privileged, so the table draws no checkbox for it and the prefill
 * refuses to serve it.
 */
class UserPolicy
{
    /**
     * The prefill read. `$viewer` is nullable because the demo pages are open to guests: otherwise the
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

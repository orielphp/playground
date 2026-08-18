<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * WHY THIS EXISTS: a content-negotiated prefill is a SECOND authorization
 * surface on one URL (the 2026-08-17 security audit, finding M2).
 *
 * ADR-0018's prefill sends a GET to the action's own url and reads the record
 * out; the mutation sends a PUT to the same url and writes it. An author who
 * authorizes "the Edit action" is thinking about the write, and the read comes
 * along for free — which is how this demo shipped a route handing any user's
 * name, email, role and team to any caller who sent `Accept: application/json`.
 *
 * The demo now guards the read on its own, and the shape is the teaching point:
 * the check is on the READ, not inherited from the write.
 *
 * WHAT A REAL APPLICATION WOULD PUT HERE: a question about the VIEWER — can this
 * reader see this record. This playground has no authentication system at all, so
 * `$viewer` is always null and there is no viewer to ask about. What it can
 * demonstrate honestly is a record-level rule, and it reuses the one the users
 * table already applies: the workspace owner is the record this demo treats as
 * privileged, so the table draws no checkbox for it and the prefill channel
 * refuses to serve it.
 */
class UserPolicy
{
    /**
     * The prefill READ. `$viewer` is nullable because the demo's Oriel pages are
     * public: without it, Laravel's Gate would skip the policy for a guest and
     * the ability would fail closed for every caller, which would look like the
     * guard working while proving nothing.
     */
    public function prefill(?User $viewer, User $record): Response
    {
        return $record->isWorkspaceOwner()
            ? Response::deny('The workspace owner is not served over the prefill channel.')
            : Response::allow();
    }
}

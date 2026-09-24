<?php

namespace App\Http\Controllers;

use App\Http\Requests\TeamMembershipRequest;
use App\Pages\OrielTeamMembershipPage;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class TeamMembershipController extends Controller
{
    /**
     * The application's half of ADR-0104, and it is the whole recipe: the
     * request validated the member's fields and the team's together, the member
     * is saved without the team's state, then the form saves the team through
     * the member's relation, which for a BelongsTo saves the member once more
     * carrying the team it now points at.
     */
    public function update(TeamMembershipRequest $request): RedirectResponse
    {
        $member = OrielTeamMembershipPage::member();

        abort_if($member === null, 404);

        $form = OrielTeamMembershipPage::membershipForm($member);
        $validated = $request->validated();

        $member->update($form->withoutRelationships($validated));
        $form->saveRelationships($member, $validated);

        Notification::make()->title('Membership saved')->success()->send();

        return redirect()->route('oriel-team-membership');
    }
}

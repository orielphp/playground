<?php

namespace App\Http\Requests;

use App\Pages\OrielTeamMembershipPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

class TeamMembershipRequest extends SchemaFormRequest
{
    protected $redirectRoute = 'oriel-team-membership';

    protected function schema(): Form
    {
        $member = OrielTeamMembershipPage::member();

        abort_if($member === null, 404);

        return OrielTeamMembershipPage::membershipForm($member);
    }
}

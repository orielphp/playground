<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Pages\OrielParentDataPage;
use App\Pages\OrielRelationshipPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Notifications\Notification;

class OrielParentDataController extends Controller
{
    /** The nested modal's submit: its own prefix, and the parent's title raw, to fill a code back. */
    public function code(Request $request): RedirectResponse
    {
        $prefix = $request->validate(['prefix' => ['required', 'string', 'max:4']])['prefix'];
        $parent = MountedAction::fromRequest($request, OrielParentDataPage::planAction());

        abort_if($parent === null, 409, 'Suggest a code runs inside the Plan a task modal.');

        // Raw state is whatever the client posted.
        $title = $parent->getRawData()['title'] ?? '';
        $title = is_string($title) ? $title : '';
        $parent->fillData(['code' => mb_strtoupper($prefix).'-'.str_pad((string) (crc32($title) % 1000), 3, '0', STR_PAD_LEFT)]);

        return back();
    }

    /** The footer click: the parent's state validated with its own rules before anything is written. */
    public function draft(Request $request): RedirectResponse
    {
        $parent = MountedAction::fromRequest($request, OrielParentDataPage::planAction());

        abort_if($parent === null, 409, 'Save as draft runs inside the Plan a task modal.');

        $data = $parent->getValidatedData();

        Task::create([
            'project_id' => OrielRelationshipPage::project()->id,
            'title' => 'Draft: '.Arr::string($data, 'title'),
        ]);

        Notification::make()->title('Draft saved')->body('"'.Arr::string($data, 'title').'" was added to Renderer audit as a draft.')->success()->send();

        return back();
    }

    /** The review modal's submit: its own fields, and the parent judged again, since a mount is no promise. */
    public function review(Request $request): RedirectResponse
    {
        $reviewer = $request->validate(['reviewer' => ['required', 'string', 'max:40'], 'subject' => ['required', 'string', 'max:100']])['reviewer'];
        $parent = MountedAction::fromRequest($request, OrielParentDataPage::planAction());

        abort_if($parent === null, 409, 'Request a review runs inside the Plan a task modal.');

        $data = $parent->getValidatedData();

        Notification::make()->title('Review requested')->body($reviewer.' was asked to review "'.Arr::string($data, 'title').'".')->success()->send();

        return back();
    }

    /** The confirmed share: the parent judged again, as the review is, and nothing written. */
    public function share(Request $request): RedirectResponse
    {
        $parent = MountedAction::fromRequest($request, OrielParentDataPage::planAction());

        abort_if($parent === null, 409, 'Share the plan runs inside the Plan a task modal.');

        $data = $parent->getValidatedData();

        Notification::make()->title('Plan shared')->body('The team was told about "'.Arr::string($data, 'title').'".')->success()->send();

        return back();
    }

    /** The parent's own submit, validated as any form: nothing is written by this demo. */
    public function plan(Request $request): RedirectResponse
    {
        $request->validate(['title' => ['required', 'string', 'max:80'], 'code' => ['nullable', 'string', 'max:12']]);

        Notification::make()->title('Task planned')->success()->send();

        return back();
    }
}

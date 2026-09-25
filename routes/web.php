<?php

use App\Http\Controllers\DeferLoadingViewController;
use App\Http\Controllers\DeferredFormController;
use App\Http\Controllers\FailingEndpointController;
use App\Http\Controllers\NotificationReadController;
use App\Http\Controllers\OrielActionsController;
use App\Http\Controllers\OrielFormController;
use App\Http\Controllers\OrielLabelController;
use App\Http\Controllers\OrielProfileController;
use App\Http\Controllers\OrielProjectOwnerController;
use App\Http\Controllers\OrielReactiveController;
use App\Http\Controllers\OrielRelationshipController;
use App\Http\Controllers\OrielSliderController;
use App\Http\Controllers\OrielTeamController;
use App\Http\Controllers\OrielUserController;
use App\Http\Controllers\OrielWizardController;
use App\Http\Controllers\ProjectArchiveController;
use App\Http\Controllers\ProjectBulkArchiveController;
use App\Http\Controllers\ProjectCellController;
use App\Http\Controllers\ProjectGroupArchiveController;
use App\Http\Controllers\ProjectMarkdownController;
use App\Http\Controllers\ProjectReviewerCreateController;
use App\Http\Controllers\ProjectReviewerOptionsController;
use App\Http\Controllers\ProjectRichController;
use App\Http\Controllers\ProjectSoftDeleteBulkController;
use App\Http\Controllers\ProjectUploadController;
use App\Http\Controllers\QueryBuilderBulkController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\StackOptionsController;
use App\Http\Controllers\TaskCellController;
use App\Http\Controllers\TaskReorderController;
use App\Http\Controllers\TeamMembershipController;
use App\Http\Controllers\WorkspaceSettingSaveController;
use App\Pages\OrielActionsPage;
use App\Pages\OrielCheckPage;
use App\Pages\OrielContainerChromePage;
use App\Pages\OrielCustomDataPage;
use App\Pages\OrielDashboardPage;
use App\Pages\OrielDeferLoadingPage;
use App\Pages\OrielDeferredFormPage;
use App\Pages\OrielDeferredPage;
use App\Pages\OrielFilterPlacementPage;
use App\Pages\OrielFormPage;
use App\Pages\OrielGroupReportPage;
use App\Pages\OrielNotificationPage;
use App\Pages\OrielNotificationsPage;
use App\Pages\OrielPaginationModesPage;
use App\Pages\OrielProfilePage;
use App\Pages\OrielQueryBuilderPage;
use App\Pages\OrielReactivePage;
use App\Pages\OrielRelationshipPage;
use App\Pages\OrielSliderPage;
use App\Pages\OrielTeamMembershipPage;
use App\Pages\OrielWizardPage;
use App\Pages\OrielWorkspaceSettingsPage;
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use App\Resources\UserResource;
use App\Support\AxeGateRecorder;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Search\OrielSearch;

Route::inertia('/', 'Welcome')->name('home');

Route::get('oriel-check', OrielCheckPage::class)->name('oriel-check');

// ADR-0086: the container chrome, and the callout that consumes it.
Route::get('oriel-container-chrome', OrielContainerChromePage::class)->name('oriel-container-chrome');

// ADR-0029 amendment: an index-only resource (modal editing). This registers
// just users.index at /oriel-users; every mutation below stays a plain app
// route, which is the documented "resources with modal editing" pattern.
// Global search (ADR-0052). The APP registers this, inside whatever middleware
// group should guard it, exactly as it registers every resource's routes: Oriel
// owns the machinery and never a URL namespace. The searchable set is
// DISCOVERED from app/Resources, which is the config default, so this demo
// needs no config entry at all.
OrielSearch::routes();

UserResource::routes('oriel-users');
Route::post('oriel-users', [OrielUserController::class, 'store'])->name('oriel-users.store');
Route::post('oriel-users/bulk-deactivate', [OrielUserController::class, 'deactivateBulk'])->name('oriel-users.bulk-deactivate');
Route::post('oriel-users/bulk-change-role', [OrielUserController::class, 'changeRoleBulk'])->name('oriel-users.bulk-change-role');
// ADR-0050 D1: the prefill GET for the bulk form above. A separate route rather
// than a content-negotiated one on the POST, because the two differ in more than
// their Accept header here: this one is a read that resolves the selection and
// answers with values, and keeping it addressable is what lets the browser test
// assert the request rather than infer it.
Route::get('oriel-users/bulk-change-role/prefill', [OrielUserController::class, 'changeRoleBulkPrefill'])->name('oriel-users.bulk-change-role-prefill');
// ADR-0069: the saved views endpoints. The APPLICATION registers them, inside
// whatever middleware group should guard them, exactly as it registers every
// other write in this playground. Oriel owns the wire, the capture, the boundary
// and the picker; it owns no route and no table.
//
// The save carries the members table's live query string on its URL (the ADR-0022
// ride-along), which is how the server captures the state the reader is looking
// at. The delete's {key} is the view's own key, substituted by the client.
Route::post('saved-views', [SavedViewController::class, 'store'])->name('saved-views.store');
Route::delete('saved-views/{key}', [SavedViewController::class, 'destroy'])->name('saved-views.destroy');
Route::get('oriel-users/{user}', [OrielUserController::class, 'show'])->name('oriel-users.show');
Route::put('oriel-users/{user}', [OrielUserController::class, 'update'])->name('oriel-users.update');
Route::post('oriel-users/{user}/remind', [OrielUserController::class, 'remind'])->name('oriel-users.remind');
Route::post('oriel-users/{user}/deactivate', [OrielUserController::class, 'deactivate'])->name('oriel-users.deactivate');

// ADR-0046: the create-option endpoint. Three selects point their
// createOptionUrl() here (the user-edit modal's Team, the wizard's first step,
// and the create-team demo), and the handler is the same ordinary validate,
// create, flash, back() whichever one reached it.
Route::post('oriel-teams', [OrielTeamController::class, 'store'])->name('oriel-teams.store');
// The edit-option pair (ADR-0053 D2): one url, two verbs. The GET is the modal's
// prefill on open and the POST applies the rename, which is what the field's
// editOptionUrl('/oriel-teams/{key}') addresses.
Route::get('oriel-teams/{team}', [OrielTeamController::class, 'edit'])->name('oriel-teams.edit');
Route::post('oriel-teams/{team}', [OrielTeamController::class, 'update'])->name('oriel-teams.update');

// ADR-0093: the create-option endpoint for a MULTIPLE select, which is what the
// second submit is gated to. The handler is the same ordinary validate, create,
// flash, back() its team sibling above is, because create-and-create-another
// adds no write path at all — it re-fires this same POST.
Route::post('oriel-labels', [OrielLabelController::class, 'store'])->name('oriel-labels.store');

// ADR-0080's bulk twins. Three routes rather than one switch, because each is a
// different operation on the same envelope and a mode parameter would be a
// fourth thing to validate for no gain.
//
// TWO THINGS HERE ARE LOAD BEARING AND BOTH WERE WRONG UNTIL 2026-09-16, which
// is why they are spelled out rather than left to read as style.
//
// The VERBS match the actions'. RestoreBulkAction declares `put` and both
// delete twins declare `delete` (their instantiate() bodies), and these were
// registered as POST, so every one of the three was dead from the day it
// shipped. It did not 405: the PUT fell through to the resource's own
// `PUT /oriel-projects/{record}` with {record} bound to the literal string
// "bulk-restore", and the reader got a ModelNotFoundException rather than a
// restore. Pinned by tests/Feature/OrielToolbarActionRoutesTest.php, which
// resolves every toolbar action's declared method and url through the router.
//
// The ORDER is why they sit above ProjectResource::routes() rather than below
// it. Laravel matches in registration order, so the resource's parameterised
// `{record}` routes would swallow these literal paths if they came after.
Route::put('oriel-projects/bulk-restore', [ProjectSoftDeleteBulkController::class, 'restore'])->name('oriel-projects.bulk-restore');
Route::delete('oriel-projects/bulk-force-delete', [ProjectSoftDeleteBulkController::class, 'forceDelete'])->name('oriel-projects.bulk-force-delete');
Route::delete('oriel-projects/bulk-delete', [ProjectSoftDeleteBulkController::class, 'delete'])->name('oriel-projects.bulk-delete');

// ADR-0029: the six projects.* routes (index/create/store/edit/update/destroy)
// from one call, pathed under /oriel-projects to match the demo prefix style.
ProjectResource::routes('oriel-projects');

// ADR-0037: the relation manager's parent-scoped mutation endpoints, pathed
// under the project's own prefix. Route names stay keyed on the resource slug
// (projects.tasks.*) however the paths are prefixed.
TasksRelationManager::routes(ProjectResource::class, 'oriel-projects');

// ADR-0047: the two pivot demos, a BelongsToMany and a MorphToMany, each
// registering the attach family (attach/detach/bulk-detach/attachable) rather
// than the associate family TasksRelationManager gets, because both manage a
// pivot relationship.
CollaboratorsRelationManager::routes(ProjectResource::class, 'oriel-projects');
ProjectLabelsRelationManager::routes(ProjectResource::class, 'oriel-projects');

// ADR-0033: the app-owned inline-cell edit endpoint. Every editable column on
// the projects table posts here; the body says which column, and the handler
// checks that name against the table's own declared list before writing
// anything (D2). The cell action's archive route is an ordinary Inertia visit
// (L2b), unlike the edit above, which deliberately does not navigate.
Route::patch('oriel-projects/{project}/cell', ProjectCellController::class)->name('oriel-projects.cell');

// ADR-0061 V1: the per-row options endpoint the reviewer cell fetches from. A
// read-only GET, addressed by the row key the column's optionsUrl carries, and
// answered from the column's own declared source through Table::editOptions(),
// so the offered set cannot be wider than the set the cell edit above accepts.
Route::get('oriel-projects/{project}/reviewer-options', ProjectReviewerOptionsController::class)
    ->name('oriel-projects.reviewer-options');

// ADR-0061 D5: the create-option route the reviewer CELL posts to, row-scoped
// because the column's createOptionUrl carries {key}. An ordinary Inertia visit
// that flashes CreatedOption; the cell holds the token that routes the pair back.
Route::post('oriel-projects/{project}/reviewers', ProjectReviewerCreateController::class)
    ->name('oriel-projects.reviewers.store');

// ADR-0039 R5: the same inline-edit endpoint one level down, for the tasks
// region. It is parent-scoped like every other relation route, and its response
// carries the refresh effect, because an inline edit stales the region's
// summary and does not navigate.
Route::patch('oriel-projects/{project}/tasks/{task}/cell', TaskCellController::class)->name('oriel-projects.tasks.cell');

// ADR-0055 D4: the app-owned reorder endpoint, the second non-navigating
// mutation. Oriel routes nothing and grants nothing: the table declares WHERE to
// post through reorderUsing(), and this route is the gate. Parent-scoped like
// the cell edit above, so a claim about another project's tasks cannot reach
// this project's sequence column.
Route::patch('oriel-projects/{project}/tasks/reorder', TaskReorderController::class)->name('oriel-projects.tasks.reorder');
Route::post('oriel-projects/{project}/archive', ProjectArchiveController::class)->name('oriel-projects.archive');
// ADR-0040 S1: the selection envelope reaches a PLAIN toolbar action, so this
// route reads the same {records, mode, deselected} body a bulk route reads.
Route::post('oriel-projects/bulk-archive', ProjectBulkArchiveController::class)->name('oriel-projects.bulk-archive');

// ADR-0031: the generic async options endpoint demo — an ordinary app route
// the stack multiple() select queries through its explicit optionsUrl().
Route::get('oriel-projects-stack-options', StackOptionsController::class)->name('oriel-projects.stack-options');

// ADR-0046 on a page-level form: the project form's searchable Owner select
// creates a person without leaving the form it is being filled in.
Route::post('oriel-projects-owners', [OrielProjectOwnerController::class, 'store'])->name('oriel-projects.owners.store');
Route::get('oriel-projects-owners/{user}', [OrielProjectOwnerController::class, 'edit'])->name('oriel-projects.owners.edit');
Route::post('oriel-projects-owners/{user}', [OrielProjectOwnerController::class, 'update'])->name('oriel-projects.owners.update');
// ADR-0042: the app owns the upload endpoint, exactly as it owns the cell-edit
// and options endpoints above. The throttle is the application's call too
// (ADR-0035 Part B: Oriel ships no limiter and defines what happens when one
// says no). A real application adds its policy middleware on this line; this
// playground has no authentication system at all, so the endpoint's own
// server-side field whitelist is the authorization it can actually demonstrate.
// ADR-0056: the app-owned markdown endpoints. The preview turns reader-supplied
// markdown into sanitized HTML through the package's boundary, and the attachment
// route stores a file and answers with a durable public URL. Both are the
// application's, exactly like the cell edit and the upload above; Oriel routes
// nothing. The preview is throttled because it fires on a reader's click and
// costs a parse, and the attachment route because it writes bytes.
Route::post('oriel-projects/markdown/preview', [ProjectMarkdownController::class, 'preview'])
    ->middleware('throttle:60,1')
    ->name('oriel-projects.markdown.preview');
Route::post('oriel-projects/markdown/attachments', [ProjectMarkdownController::class, 'attach'])
    ->middleware('throttle:30,1')
    ->name('oriel-projects.markdown.attach');

// ADR-0057 D4. ONE route where the markdown sibling has two: a rich editor needs
// no preview endpoint, because its editing surface already shows the finished
// document. Same URL contract, same throttle reasoning, and Oriel still routes
// nothing.
Route::post('oriel-projects/rich/attachments', [ProjectRichController::class, 'attach'])
    ->middleware('throttle:30,1')
    ->name('oriel-projects.rich.attach');

Route::post('oriel-projects/upload', ProjectUploadController::class)
    ->middleware('throttle:30,1')
    ->name('oriel-projects.upload');

// ADR-0035 N5: the database-notifications reader. A Page (nothing to create,
// nothing to edit) plus two app-owned mark-as-read routes. Oriel registers no
// routes for any of this, and ships no migration for the table the reader
// queries: `php artisan make:notifications-table` is Laravel's.
Route::get('oriel-notifications', OrielNotificationsPage::class)->name('oriel-notifications');
Route::post('oriel-notifications/read', NotificationReadController::class)->name('oriel-notifications.read');
Route::post('oriel-notifications/read-all', [NotificationReadController::class, 'all'])->name('oriel-notifications.read-all');
// ADR-0034 L1: the layout row's anchor needs a destination. Declared AFTER the
// two literal /read routes so neither is swallowed by the wildcard, and bound
// as a raw id rather than a model so the page can resolve it through the scoped
// table query instead of the whole notifications table.
Route::get('oriel-notifications/{notification}', OrielNotificationPage::class)->name('oriel-notifications.show');

// ADR-0048: the reactive form demo. Registered through Page::route(), which
// registers the page's GET and the POST its reactive forms send state to for
// re-evaluation, and applies anything chained to BOTH so the two cannot be
// protected apart. The submit below is an ordinary separate route, exactly as the
// other demos have: sharing a URI across verbs is why the re-evaluation endpoint
// hangs off its own segment rather than the page's URI.
// ADR-0051 D2/D6: the nine live filter placements, one table each.
Page::route('oriel-filter-placement', OrielFilterPlacementPage::class, 'oriel-filter-placement');

// ADR-0054: the query builder, on a Projects table with one constraint per
// slice-1 family. The bulk endpoint re-resolves a tracking-mode selection
// through the same shared table factory the page renders, so the rule tree
// riding along on the POST is the tree that decides the acted-on set.
Page::route('oriel-query-builder', OrielQueryBuilderPage::class, 'oriel-query-builder');
Route::post('oriel-query-builder/bulk-archive', QueryBuilderBulkController::class)->name('oriel-query-builder.bulk-archive');

// ADR-0098: grouping as a report (groupsOnly) and as a selection
// (selectGroupsOnly). The archive endpoint re-resolves the posted keys through
// the same shared factory the page renders.
Page::route('oriel-group-report', OrielGroupReportPage::class, 'oriel-group-report');
Route::post('oriel-group-report/archive', ProjectGroupArchiveController::class)->name('oriel-group-report.archive');

// ADR-0059: the dashboard. A plain GET, because nothing on it re-evaluates a
// form; the polling half is an ordinary ADR-0039 region reload against this
// same route, which is exactly why it needs no endpoint of its own.
Route::get('oriel-dashboard', OrielDashboardPage::class)->name('oriel-dashboard');

// ADR-0070 D5: the interplay cells. The store route exists so the reactive form
// inside a deferred region has somewhere real to point; nothing asserts its
// response, because what is under test is the form's behaviour before a submit.
// Page::route() rather than a bare Route::get, because the reactive form in one
// of this page's regions posts state to the `_oriel/reactive` twin and the
// ADR-0048 guard refuses to advertise an endpoint no POST route answers.
Page::route('oriel-deferred', OrielDeferredPage::class)->name('oriel-deferred');
Route::post('oriel-deferred', fn () => back())->name('oriel-deferred.store');

// ADR-0099: deferred loading without a region. Page::route() for the reactive
// form's `_oriel/reactive` twin. The store route gives that form somewhere real
// to point, and the bulk route answers with a notification and changes nothing,
// because what is under test is the full visit it makes, not a write.
// ADR-0100 D4: the two pagination modes that skip the count. Reads only, so
// nothing beside the page route.
Page::route('oriel-pagination', OrielPaginationModesPage::class, 'oriel-pagination');

// ADR-0100 D3: a table fed by a records() closure. The reserve route resolves
// the selection through the page's own factory, which is what reaches
// resolveSelectedRecordsUsing() for titles ticked on more than one page.
Page::route('oriel-custom-data', OrielCustomDataPage::class, 'oriel-custom-data');
Route::post('oriel-custom-data/reserve', function (Request $request) {
    $keys = OrielCustomDataPage::catalogueTable()->selectedKeys($request);

    Notification::make()->title(sprintf('Reserved %d %s', count($keys), count($keys) === 1 ? 'title' : 'titles'))->success()->send();

    return back();
})->name('oriel-custom-data.reserve');

Page::route('oriel-defer-loading', OrielDeferLoadingPage::class, 'oriel-defer-loading');
Route::post('oriel-defer-loading', fn () => back())->name('oriel-defer-loading.store');
Route::post('oriel-defer-loading/reviewed', function () {
    Notification::make()->title('Marked reviewed')->success()->send();

    return back();
})->name('oriel-defer-loading.reviewed');
Route::post('oriel-defer-loading/views', [DeferLoadingViewController::class, 'store'])->name('oriel-defer-loading.views');

// ADR-0103: a layout deferred inside a page form. Page::route() for the form's
// `_oriel/reactive` twin, which also carries the section's follow-up; the PUT
// saves the first project through a request composed from the page's schema.
Page::route('oriel-form-deferral', OrielDeferredFormPage::class, 'oriel-form-deferral');
Route::put('oriel-form-deferral', [DeferredFormController::class, 'update'])->name('oriel-form-deferral.update');
Page::route('oriel-team-membership', OrielTeamMembershipPage::class, 'oriel-team-membership');
// A live() field validates on blur through Precognition, which sends the form's
// body to this route: without the middleware the validate-only request would
// run the controller and save.
Route::put('oriel-team-membership', [TeamMembershipController::class, 'update'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-team-membership.update');

Page::route('oriel-reactive', OrielReactivePage::class, 'oriel-reactive');

// ADR-0102: the two modals whose schemas re-evaluate. Each answers with a
// notification naming what it received and changes nothing, because what is
// under test is the modal's round trip and the submit that follows it.
Route::post('oriel-reactive/estimate', function (Request $request) {
    $validated = $request->validate([
        'method' => ['required', 'in:standard,express,pickup'],
        'eta' => ['required', 'string'],
        'fee' => ['nullable', 'string'],
        'store' => ['nullable', 'in:leeds,york'],
    ]);

    Notification::make()->title(sprintf('Estimate sent: %s, %s', $validated['method'], $validated['eta']))->success()->send();

    return back();
})->name('oriel-reactive.estimate');
Route::get('oriel-reactive/refund/{order}', fn (string $order) => response()->json(match ($order) {
    'A-1002' => ['reason' => 'late'],
    'A-1003' => ['reason' => 'other', 'note' => 'Left at the wrong address'],
    default => [],
}))->name('oriel-reactive.refund.prefill');
Route::post('oriel-reactive/refund/{order}', function (Request $request, string $order) {
    $validated = $request->validate([
        'reason' => ['required', 'in:damaged,late,other'],
        'note' => ['required_if:reason,other', 'nullable', 'string'],
    ]);

    Notification::make()->title(sprintf('Refund requested for order %s: %s', $order, $validated['reason']))->success()->send();

    return back();
})->name('oriel-reactive.refund');
Route::post('oriel-reactive/submit', [OrielReactiveController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.store');

// ADR-0092: the polymorphic picker's own write. The pair it stores is two
// ordinary columns, so there is nothing morph-shaped in the route at all.
Route::post('oriel-reactive/assign', [OrielReactiveController::class, 'assign'])
    ->name('oriel-reactive.assign');

// ADR-0074 Part 0c: the saved order form's own route. It used to post to
// `oriel-reactive.store` above, which binds a request composed from a DIFFERENT
// form, so it was refused with a 422 keyed to a field it does not have and the
// reader saw nothing. Its rules now come from its own schema.
Route::post('oriel-reactive/order', [OrielReactiveController::class, 'storeOrder'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.order');

// ADR-0074: the notice's own demo, whose request deliberately requires a field
// its schema hides, so the 422 has nothing on the page to land on.
Route::post('oriel-reactive/orphan', [OrielReactiveController::class, 'storeOrphan'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.orphan');

Route::get('oriel-form', OrielFormPage::class)->name('oriel-form');
Route::post('oriel-form', [OrielFormController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-form.store');

Route::get('oriel-wizard', OrielWizardPage::class)->name('oriel-wizard');
// The wizard's step gate is a Precognition validate-only request to this very
// route (ADR-0041 P1), which is why the middleware is here and why there is no
// second endpoint beside it.
Route::post('oriel-wizard', [OrielWizardController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-wizard.store');

// ADR-0067: the relationship repeater. Its own page rather than the project
// edit screen, where TasksRelationManager already edits the same children.
Route::get('oriel-relationship', OrielRelationshipPage::class)->name('oriel-relationship');
Route::post('oriel-relationship', [OrielRelationshipController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-relationship.store');

// ADR-0105: the slider. Validated and echoed back, never stored.
Route::get('oriel-slider', OrielSliderPage::class)->name('oriel-slider');
Route::post('oriel-slider', [OrielSliderController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-slider.store');

Route::get('oriel-profile', OrielProfilePage::class)->name('oriel-profile');
Route::post('oriel-profile', [OrielProfileController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-profile.store');

// ADR-0068: the non-navigating save. Both verbs land on the same controller and
// run the same boundary; only what they ANSWER differs (JSON versus a redirect).
// The route is app-owned exactly as the ADR-0033 cell edit and the ADR-0055 reorder
// are, because who may write is the application's question.
Route::get('oriel-workspace-settings', OrielWorkspaceSettingsPage::class)->name('oriel-workspace-settings');
Route::patch('oriel-workspace-settings/{workspaceSetting}/save', WorkspaceSettingSaveController::class)
    ->name('oriel-workspace-settings.save');
Route::post('oriel-workspace-settings/{workspaceSetting}', [WorkspaceSettingSaveController::class, 'store'])
    ->name('oriel-workspace-settings.store');

Route::get('oriel-actions', OrielActionsPage::class)->name('oriel-actions');
Route::post('oriel-actions/notify', [OrielActionsController::class, 'notify'])->name('oriel-actions.notify');
Route::post('oriel-actions/info', [OrielActionsController::class, 'info'])->name('oriel-actions.info');
Route::post('oriel-actions/reset', [OrielActionsController::class, 'reset'])->name('oriel-actions.reset');
// ADR-0035 N6: the notification-breadth demos (actions in a toast, persistent
// plus icon, and a repeated predictable id replacing its toast in place).
Route::post('oriel-actions/notify-with-actions', [OrielActionsController::class, 'notifyWithActions'])->name('oriel-actions.notify-with-actions');
Route::post('oriel-actions/notify-persistent', [OrielActionsController::class, 'notifyPersistent'])->name('oriel-actions.notify-persistent');
Route::post('oriel-actions/notify-replace', [OrielActionsController::class, 'notifyReplace'])->name('oriel-actions.notify-replace');
// ADR-0065: the two new effect members. The sticky pair is one notification and
// the server-side close of it; the announce fires a window event and renders nothing.
Route::post('oriel-actions/notify-sticky', [OrielActionsController::class, 'notifySticky'])->name('oriel-actions.notify-sticky');
Route::post('oriel-actions/dismiss-sticky', [OrielActionsController::class, 'dismissSticky'])->name('oriel-actions.dismiss-sticky');
Route::post('oriel-actions/announce', [OrielActionsController::class, 'announce'])->name('oriel-actions.announce');

// ADR-0035 Part B: endpoints that fail on purpose, so the non-visit failure
// semantics are demonstrable and drivable. A prefill fetch and an options fetch
// that answer 401 (expired) and 429 (throttled, with Retry-After) are the only
// honest way to show what each surface does about them.
Route::get('oriel-actions/failing/{status}', FailingEndpointController::class)
    ->whereIn('status', ['401', '429', '500'])
    ->name('oriel-actions.failing');
// The multi-step modal (ADR-0041 S1): ONE route where the effects chain it
// replaced needed four, and its steps validate through the same middleware the
// page wizard uses.
Route::post('oriel-actions/setup', [OrielActionsController::class, 'setup'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-actions.setup');
// The surviving effects chain, kept as the escape hatch a wizard cannot express:
// its second step is COMPUTED from what the first one submitted, so the chain's
// shape is decided server side per run (ADR-0018 D6).
Route::post('oriel-actions/chain/start', [OrielActionsController::class, 'chainStart'])->name('oriel-actions.chain.start');
Route::post('oriel-actions/chain/one', [OrielActionsController::class, 'chainOne'])->name('oriel-actions.chain.one');
Route::post('oriel-actions/chain/two', [OrielActionsController::class, 'chainTwo'])->name('oriel-actions.chain.two');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

// The axe gate's collector (browser suite only). The Pest plugin injects
// axe-core into every page and its assertion reads only `result.violations`, so
// needs-review findings never reach the suite. The page-side recorder in
// `app.blade.php` posts every axe run here and `tests/Pest.php` reads the file
// back, which keeps the gate's VERDICT in the test suite rather than in the app.
if (app()->environment('testing')) {
    Route::post('__oriel-axe', function (Request $request) {
        AxeGateRecorder::record($request->json()->all());

        return response()->noContent();
    })->withoutMiddleware([ValidateCsrfToken::class]);
}

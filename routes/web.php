<?php

use App\Http\Controllers\Blog\AuthorActionsController;
use App\Http\Controllers\Blog\CategoryActionsController as BlogCategoryActionsController;
use App\Http\Controllers\Blog\PostActionsController;
use App\Http\Controllers\ColumnGroupViewController;
use App\Http\Controllers\DeferLoadingViewController;
use App\Http\Controllers\DeferredFormController;
use App\Http\Controllers\FailingEndpointController;
use App\Http\Controllers\HR\DepartmentActionsController;
use App\Http\Controllers\HR\EmployeeActionsController;
use App\Http\Controllers\HR\ExpenseActionsController;
use App\Http\Controllers\HR\LeaveRequestActionsController;
use App\Http\Controllers\HR\ProjectActionsController;
use App\Http\Controllers\HR\TaskActionsController;
use App\Http\Controllers\HR\TimesheetActionsController;
use App\Http\Controllers\NotificationReadController;
use App\Http\Controllers\OrielActionsController;
use App\Http\Controllers\OrielFormController;
use App\Http\Controllers\OrielFusedGroupController;
use App\Http\Controllers\OrielGalleryController;
use App\Http\Controllers\OrielInlineLabelController;
use App\Http\Controllers\OrielItemActionsController;
use App\Http\Controllers\OrielLabelController;
use App\Http\Controllers\OrielParentDataController;
use App\Http\Controllers\OrielProfileController;
use App\Http\Controllers\OrielProjectOwnerController;
use App\Http\Controllers\OrielReactiveController;
use App\Http\Controllers\OrielRelationshipController;
use App\Http\Controllers\OrielRichTailController;
use App\Http\Controllers\OrielSliderController;
use App\Http\Controllers\OrielTableSelectController;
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
use App\Http\Controllers\SelectCellsController;
use App\Http\Controllers\Shop\BrandActionsController;
use App\Http\Controllers\Shop\CategoryActionsController;
use App\Http\Controllers\Shop\CustomerActionsController;
use App\Http\Controllers\Shop\OrderActionsController;
use App\Http\Controllers\Shop\ProductActionsController;
use App\Http\Controllers\StackOptionsController;
use App\Http\Controllers\TaskCellController;
use App\Http\Controllers\TaskReminderController;
use App\Http\Controllers\TaskReorderController;
use App\Http\Controllers\TeamMembershipController;
use App\Http\Controllers\WizardDeferralController;
use App\Http\Controllers\WorkspaceSettingSaveController;
use App\Pages\HrDashboardPage;
use App\Pages\OrielActionsPage;
use App\Pages\OrielCheckPage;
use App\Pages\OrielColumnGroupsPage;
use App\Pages\OrielContainerChromePage;
use App\Pages\OrielCustomDataPage;
use App\Pages\OrielDashboardPage;
use App\Pages\OrielDeferLoadingPage;
use App\Pages\OrielDeferredFormPage;
use App\Pages\OrielDeferredPage;
use App\Pages\OrielDocsGalleryPage;
use App\Pages\OrielFilterPlacementPage;
use App\Pages\OrielFormPage;
use App\Pages\OrielFusedGroupPage;
use App\Pages\OrielGalleryPage;
use App\Pages\OrielGroupReportPage;
use App\Pages\OrielInlineLabelPage;
use App\Pages\OrielItemActionsPage;
use App\Pages\OrielItemFlagsPage;
use App\Pages\OrielLockedTasksPage;
use App\Pages\OrielManagerPinsPage;
use App\Pages\OrielNotificationPage;
use App\Pages\OrielNotificationsPage;
use App\Pages\OrielOwnedProjectsPage;
use App\Pages\OrielPaginationModesPage;
use App\Pages\OrielParentDataPage;
use App\Pages\OrielProfilePage;
use App\Pages\OrielQueryBuilderPage;
use App\Pages\OrielReactivePage;
use App\Pages\OrielRelationshipPage;
use App\Pages\OrielResponsiveCardsPage;
use App\Pages\OrielResponsivePage;
use App\Pages\OrielRichTailPage;
use App\Pages\OrielRowGroupsPage;
use App\Pages\OrielSelectCellsPage;
use App\Pages\OrielSliderPage;
use App\Pages\OrielSubNavigationPage;
use App\Pages\OrielTableRegionsPage;
use App\Pages\OrielTableScopePage;
use App\Pages\OrielTableSelectPage;
use App\Pages\OrielTeamMembershipPage;
use App\Pages\OrielVisibleRegionsPage;
use App\Pages\OrielWizardDeferralPage;
use App\Pages\OrielWizardPage;
use App\Pages\OrielWorkspaceSettingsPage;
use App\Pages\ShopDashboardPage;
use App\Pages\WelcomePage;
use App\Resources\Blog\AuthorResource;
use App\Resources\Blog\CategoryResource as BlogCategoryResource;
use App\Resources\Blog\PostResource;
use App\Resources\Blog\RelationManagers\PostCommentsRelationManager;
use App\Resources\HR\DepartmentResource;
use App\Resources\HR\EmployeeResource;
use App\Resources\HR\ExpenseResource;
use App\Resources\HR\LeaveRequestResource;
use App\Resources\HR\ProjectResource as HrProjectResource;
use App\Resources\HR\RelationManagers\ProjectTasksRelationManager;
use App\Resources\HR\TaskResource as HrTaskResource;
use App\Resources\HR\TimesheetResource;
use App\Resources\LockedTaskResource;
use App\Resources\ProjectResource;
use App\Resources\ProjectWorkItemResource;
use App\Resources\RelationManagers\CollaboratorsRelationManager;
use App\Resources\RelationManagers\OwnedProjectsRelationManager;
use App\Resources\RelationManagers\ProjectLabelsRelationManager;
use App\Resources\RelationManagers\TasksRelationManager;
use App\Resources\RelationManagers\WorkItemLabelsRelationManager;
use App\Resources\Shop\BrandResource;
use App\Resources\Shop\CategoryResource;
use App\Resources\Shop\CustomerResource;
use App\Resources\Shop\OrderResource;
use App\Resources\Shop\ProductResource;
use App\Resources\Shop\RelationManagers\BrandAddressesRelationManager;
use App\Resources\Shop\RelationManagers\BrandProductsRelationManager;
use App\Resources\Shop\RelationManagers\CategoryProductsRelationManager;
use App\Resources\Shop\RelationManagers\CustomerAddressesRelationManager;
use App\Resources\Shop\RelationManagers\CustomerPaymentsRelationManager;
use App\Resources\Shop\RelationManagers\OrderPaymentsRelationManager;
use App\Resources\Shop\RelationManagers\ProductCommentsRelationManager;
use App\Resources\TaskResource;
use App\Resources\UserResource;
use App\Support\AxeGateRecorder;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Exports\OrielExports;
use Oriel\Oriel\Imports\OrielImports;
use Oriel\Oriel\Notifications\DatabaseNotifications;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\AuthorizeResourceAccess;
use Oriel\Oriel\Search\OrielSearch;

Page::route('/', WelcomePage::class, 'home');

Route::get('oriel-check', OrielCheckPage::class)->name('oriel-check');

// Record sub navigation at the start, the end and the top, by ?position=.
Route::get('oriel-sub-navigation', OrielSubNavigationPage::class)->name('oriel-sub-navigation');

// The container chrome, and the callout that consumes it.
Route::get('oriel-container-chrome', OrielContainerChromePage::class)->name('oriel-container-chrome');

// Global search. The app registers this inside whatever middleware group should guard it, as it
// registers every resource's routes: Oriel owns the machinery, never a URL namespace. The
// searchable set is discovered from app/Resources, the config default.
OrielSearch::routes();

// A finished export's download, signed; only the reader who made the export downloads it. The
// playground has no login, so an export runs as the `?as=` demo reader (ActingAsDemoUser).
OrielExports::routes();

// A finished import's failed rows, signed; only the reader who uploaded the file downloads them.
OrielImports::routes();

// The shell's notifications slide over: mark all as read, clear, and close one, each on the reader's own rows only (a guest is refused).
DatabaseNotifications::routes();

// An index-only resource: this registers just users.index at /oriel-users, and every mutation
// below stays a plain app route (resources with modal editing).
UserResource::routes('oriel-users');
Route::post('oriel-users', [OrielUserController::class, 'store'])->name('oriel-users.store');
Route::post('oriel-users/bulk-deactivate', [OrielUserController::class, 'deactivateBulk'])->name('oriel-users.bulk-deactivate');
Route::post('oriel-users/bulk-change-role', [OrielUserController::class, 'changeRoleBulk'])->name('oriel-users.bulk-change-role');
// The prefill GET for the bulk form above. A separate route rather than content negotiation on the
// POST: this is a read that resolves the selection and answers values, and keeping it addressable
// lets the browser test assert the request.
Route::get('oriel-users/bulk-change-role/prefill', [OrielUserController::class, 'changeRoleBulkPrefill'])->name('oriel-users.bulk-change-role-prefill');
// The saved views endpoints, registered by the app inside whatever middleware should guard them;
// Oriel owns the wire, capture, boundary and picker, but no route and no table. The save carries
// the members table's live query string on its URL, which is how the server captures the reader's
// state. The delete's {key} is the view's key, substituted by the client.
Route::post('saved-views', [SavedViewController::class, 'store'])->name('saved-views.store');
Route::delete('saved-views/{key}', [SavedViewController::class, 'destroy'])->name('saved-views.destroy');
Route::get('oriel-users/{user}', [OrielUserController::class, 'show'])->name('oriel-users.show');
Route::put('oriel-users/{user}', [OrielUserController::class, 'update'])->name('oriel-users.update');
Route::post('oriel-users/{user}/remind', [OrielUserController::class, 'remind'])->name('oriel-users.remind');
Route::post('oriel-users/{user}/deactivate', [OrielUserController::class, 'deactivate'])->name('oriel-users.deactivate');

// The create-option endpoint. Three selects point createOptionUrl() here (the user-edit modal's
// Team, the wizard's first step, the create-team demo), and the handler is the same validate,
// create, flash, back() for all.
Route::post('oriel-teams', [OrielTeamController::class, 'store'])->name('oriel-teams.store');
// The edit-option pair: one url, two verbs. The GET is the modal's prefill on open and the POST
// applies the rename, as editOptionUrl('/oriel-teams/{key}') addresses.
Route::get('oriel-teams/{team}', [OrielTeamController::class, 'edit'])->name('oriel-teams.edit');
Route::post('oriel-teams/{team}', [OrielTeamController::class, 'update'])->name('oriel-teams.update');

// The create-option endpoint for a multiple select, which the second submit is gated to. The same
// handler shape as the team one: create-and-create-another re-fires this POST and adds no write
// path.
Route::post('oriel-labels', [OrielLabelController::class, 'store'])->name('oriel-labels.store');

// The bulk twins: three routes rather than one switch, since each is a different operation on the
// same envelope and a mode parameter would be one more thing to validate.
//
// The verbs match the actions': RestoreBulkAction declares `put` and both delete twins `delete`.
// Registered as POST, the PUT would fall through to the resource's `PUT /oriel-projects/{record}`
// with {record} bound to "bulk-restore". tests/Feature/OrielToolbarActionRoutesTest.php resolves
// every toolbar action's method and url through the router.
//
// They sit above ProjectResource::routes() because Laravel matches in registration order, and the
// resource's `{record}` routes would swallow these literal paths.
Route::put('oriel-projects/bulk-restore', [ProjectSoftDeleteBulkController::class, 'restore'])->name('oriel-projects.bulk-restore');
Route::delete('oriel-projects/bulk-force-delete', [ProjectSoftDeleteBulkController::class, 'forceDelete'])->name('oriel-projects.bulk-force-delete');
Route::delete('oriel-projects/bulk-delete', [ProjectSoftDeleteBulkController::class, 'delete'])->name('oriel-projects.bulk-delete');

// The six projects.* routes (index/create/store/edit/update/destroy) from one call, under
// /oriel-projects to match the demo prefix.
ProjectResource::routes('oriel-projects');

// The relation manager's parent-scoped mutation endpoints, under the project's prefix. Route names
// stay keyed on the resource slug (projects.tasks.*) however the paths are prefixed.
TasksRelationManager::routes(ProjectResource::class, 'oriel-projects');

// The nested resource over the same tasks: its own segment, so it never meets the manager's routes.
ProjectWorkItemResource::routes('oriel-projects/{project}/work-items');
WorkItemLabelsRelationManager::routes(ProjectWorkItemResource::class, 'oriel-projects/{project}/work-items');

// The polymorphic picker's server-searched type: tasks.index, the edit page, its update and the
// options route its record selector searches.
TaskResource::routes('oriel-tasks');

// The same picker with its type half locked on edit: the key search reads the record's stored type.
LockedTaskResource::routes('oriel-tasks-locked');

// The two pivot demos, each registering the attach family (attach/detach/bulk-detach/attachable)
// rather than the associate family, since both manage a pivot relationship.
CollaboratorsRelationManager::routes(ProjectResource::class, 'oriel-projects', except: ['store']);
ProjectLabelsRelationManager::routes(ProjectResource::class, 'oriel-projects');

// The app-owned inline-cell edit endpoint. Every editable projects column posts here; the handler
// checks the named column against the table's declared list before writing. The cell action's
// archive route is an ordinary Inertia visit; the edit does not navigate.
Route::patch('oriel-projects/{project}/cell', ProjectCellController::class)->name('oriel-projects.cell');

// The per-row options endpoint the reviewer cell fetches from: a read-only GET addressed by the
// row key, answered from the column's declared source through Table::editOptions(), so the offered
// set cannot exceed what the cell edit accepts.
Route::get('oriel-projects/{project}/reviewer-options', ProjectReviewerOptionsController::class)
    ->name('oriel-projects.reviewer-options');

// The row-scoped create-option route the reviewer cell posts to (its createOptionUrl carries
// {key}): an ordinary visit that flashes CreatedOption, routed back by the cell's token.
Route::post('oriel-projects/{project}/reviewers', ProjectReviewerCreateController::class)
    ->name('oriel-projects.reviewers.store');

// The same inline-edit endpoint one level down, for the tasks region: parent-scoped, and its
// response carries the refresh effect, since an inline edit stales the region's summary without
// navigating.
Route::patch('oriel-projects/{project}/tasks/{task}/cell', TaskCellController::class)->name('oriel-projects.tasks.cell');

// The app-owned reorder endpoint. The table declares where to post through reorderUsing(), and
// this route is the gate. Parent-scoped, so a claim about another project's tasks cannot reach
// this project's sequence column.
Route::patch('oriel-projects/{project}/tasks/reorder', TaskReorderController::class)->name('oriel-projects.tasks.reorder');
// The confirmed reminder in a task row's edit modal content: it names its row through {key}.
Route::post('oriel-projects/{project}/tasks/{task}/remind', TaskReminderController::class)->name('oriel-projects.tasks.remind');
Route::post('oriel-projects/{project}/archive', ProjectArchiveController::class)->name('oriel-projects.archive');
// "Draft a pitch" in the Compare projects table: its live() field validates on blur through
// Precognition, which answers here without running anything, and nothing submits for real.
Route::post('oriel-projects/{project}/pitch', fn () => back())
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-projects.pitch');
// The selection envelope reaches a plain toolbar action, so this route reads the same {records,
// mode, deselected} body a bulk route reads.
Route::post('oriel-projects/bulk-archive', ProjectBulkArchiveController::class)->name('oriel-projects.bulk-archive');

// The generic async options endpoint, an ordinary app route the stack multiple() select queries
// through its explicit optionsUrl().
Route::get('oriel-projects-stack-options', StackOptionsController::class)->name('oriel-projects.stack-options');

// The project form's searchable Owner select creates a person without leaving the form.
Route::post('oriel-projects-owners', [OrielProjectOwnerController::class, 'store'])->name('oriel-projects.owners.store');
Route::get('oriel-projects-owners/{user}', [OrielProjectOwnerController::class, 'edit'])->name('oriel-projects.owners.edit');
Route::post('oriel-projects-owners/{user}', [OrielProjectOwnerController::class, 'update'])->name('oriel-projects.owners.update');
// The app-owned markdown endpoints: the preview turns reader markdown into sanitized HTML through
// the package's boundary, and the attachment route stores a file and answers a durable public URL.
// The preview is throttled because it costs a parse per click, the attachment route because it
// writes bytes.
Route::post('oriel-projects/markdown/preview', [ProjectMarkdownController::class, 'preview'])
    ->middleware('throttle:60,1')
    ->name('oriel-projects.markdown.preview');
Route::post('oriel-projects/markdown/attachments', [ProjectMarkdownController::class, 'attach'])
    ->middleware('throttle:30,1')
    ->name('oriel-projects.markdown.attach');

// One route where the markdown sibling has two: a rich editor needs no preview endpoint, since its
// surface already shows the finished document. Same URL contract and throttle reasoning.
Route::post('oriel-projects/rich/attachments', [ProjectRichController::class, 'attach'])
    ->middleware('throttle:30,1')
    ->name('oriel-projects.rich.attach');

// The app-owned upload endpoint. The throttle is the application's call: Oriel ships no limiter
// and defines what happens when one refuses. A real application adds its policy middleware here;
// this playground has no authentication, so the endpoint's server-side field whitelist is the
// authorization it demonstrates.
Route::post('oriel-projects/upload', ProjectUploadController::class)
    ->middleware('throttle:30,1')
    ->name('oriel-projects.upload');

// The database-notifications reader: a Page plus two app-owned mark-as-read routes. Oriel
// registers none of these and ships no migration for the table: `php artisan
// make:notifications-table` is Laravel's.
Route::get('oriel-notifications', OrielNotificationsPage::class)->name('oriel-notifications');
Route::post('oriel-notifications/read', NotificationReadController::class)->name('oriel-notifications.read');
Route::post('oriel-notifications/read-all', [NotificationReadController::class, 'all'])->name('oriel-notifications.read-all');
// The layout row's anchor destination. Declared after the two literal /read routes so the wildcard
// swallows neither, and bound as a raw id so the page resolves it through the scoped query rather
// than the whole notifications table.
Route::get('oriel-notifications/{notification}', OrielNotificationPage::class)->name('oriel-notifications.show');

// The nine live filter placements, one table each.
Page::route('oriel-filter-placement', OrielFilterPlacementPage::class, 'oriel-filter-placement');

// The query builder on a Projects table. The bulk endpoint re-resolves a tracking-mode selection
// through the shared table factory, so the rule tree riding the POST decides the acted-on set.
Page::route('oriel-query-builder', OrielQueryBuilderPage::class, 'oriel-query-builder');
Route::post('oriel-query-builder/bulk-archive', QueryBuilderBulkController::class)->name('oriel-query-builder.bulk-archive');

// Grouping as a report (groupsOnly) and as a selection (selectGroupsOnly). The archive endpoint
// re-resolves the posted keys through the shared factory.
Page::route('oriel-group-report', OrielGroupReportPage::class, 'oriel-group-report');
Route::post('oriel-group-report/archive', ProjectGroupArchiveController::class)->name('oriel-group-report.archive');

// The dashboard. A plain GET, since nothing re-evaluates a form; the polling half is an ordinary
// region reload against this route.
Route::get('oriel-dashboard', OrielDashboardPage::class)->name('oriel-dashboard');

// The deferred-region interplay page. The store route gives the reactive form inside a region
// somewhere real to point; nothing asserts its response. Page::route() rather than Route::get,
// because that form posts to the `_oriel/reactive` twin, and the guard refuses to advertise an
// endpoint no POST route answers.
Page::route('oriel-deferred', OrielDeferredPage::class)->name('oriel-deferred');
Route::post('oriel-deferred', fn () => back())->middleware(HandlePrecognitiveRequests::class)->name('oriel-deferred.store');

// The visible trigger's failure state: a region that throws is contained and retryable, as a
// load-triggered one is.
Page::route('oriel-visible-regions', OrielVisibleRegionsPage::class, 'oriel-visible-regions');

// The two pagination modes that skip the count. Reads only, so nothing beside the page route.
Page::route('oriel-pagination', OrielPaginationModesPage::class, 'oriel-pagination');
Page::route('oriel-table-scope', OrielTableScopePage::class, 'oriel-table-scope');

// A relation manager over a soft deleting model: its page, then its own routes beneath the users
// prefix (restore, force delete and their bulk forms). The page sits at its own path so it cannot be
// read as one of the manager's routes.
Page::route('oriel-owned-projects/{user}', OrielOwnedProjectsPage::class, 'oriel-owned-projects');

// One relation manager's table carrying saved views, the stacked layout and a deferred region.
Page::route('oriel-manager-pins/{project}', OrielManagerPinsPage::class, 'oriel-manager-pins');
OwnedProjectsRelationManager::routes(UserResource::class, 'oriel-users');

// The SelectColumn tail. The edit and the owner options are app-owned routes answered from the
// page's own table declaration; the options url carries no {key}, the related set being table-wide.
Page::route('oriel-select-cells', OrielSelectCellsPage::class, 'oriel-select-cells');
Route::patch('oriel-select-cells/{project}/cell', [SelectCellsController::class, 'update'])->name('oriel-select-cells.cell');
Route::get('oriel-select-cells/owner-options', [SelectCellsController::class, 'ownerOptions'])->name('oriel-select-cells.owner-options');

// A table a phone and a desktop both read, and the records as a grid of cards.
Page::route('oriel-responsive', OrielResponsivePage::class, 'oriel-responsive');
Page::route('oriel-responsive-cards', OrielResponsiveCardsPage::class, 'oriel-responsive-cards');

// v5's ColumnGroup: headings over runs of columns, narrowed by the manager and the viewport.
Page::route('oriel-column-groups', OrielColumnGroupsPage::class, 'oriel-column-groups');

// A table's own regions, a placed filter, saved view shortcuts, chrome bags and column state kept
// in the session.
Page::route('oriel-table-regions', OrielTableRegionsPage::class, 'oriel-table-regions');
Route::post('oriel-column-groups/views', [ColumnGroupViewController::class, 'store'])->name('oriel-column-groups.views');

// A menu hidden for some rows, and the note action inside it, which only redirects back.
Page::route('oriel-row-groups', OrielRowGroupsPage::class, 'oriel-row-groups');
Route::post('oriel-row-groups/{project}/note', fn () => back())->middleware(HandlePrecognitiveRequests::class)->name('oriel-row-groups.note');

// A table fed by a records() closure. The reserve route resolves the selection through the page's
// factory, which reaches resolveSelectedRecordsUsing() for titles ticked on more than one page.
Page::route('oriel-custom-data', OrielCustomDataPage::class, 'oriel-custom-data');
Route::post('oriel-custom-data/reserve', function (Request $request) {
    $keys = OrielCustomDataPage::catalogueTable()->selectedKeys($request);

    Notification::make()->title(sprintf('Reserved %d %s', count($keys), count($keys) === 1 ? 'title' : 'titles'))->success()->send();

    return back();
})->name('oriel-custom-data.reserve');

// Deferred loading without a region. Page::route() for the reactive form's `_oriel/reactive`
// twin. The store route gives that form somewhere real to point, and the bulk route answers with
// a notification and changes nothing, since the full visit it makes is what is under test.
Page::route('oriel-defer-loading', OrielDeferLoadingPage::class, 'oriel-defer-loading');
Route::post('oriel-defer-loading', fn () => back())->middleware(HandlePrecognitiveRequests::class)->name('oriel-defer-loading.store');
Route::post('oriel-defer-loading/reviewed', function () {
    Notification::make()->title('Marked reviewed')->success()->send();

    return back();
})->name('oriel-defer-loading.reviewed');
Route::post('oriel-defer-loading/views', [DeferLoadingViewController::class, 'store'])->name('oriel-defer-loading.views');

// A layout deferred inside a page form. Page::route() for the form's `_oriel/reactive` twin, which
// also carries the section's follow-up; the PUT saves the first project through a request composed
// from the page's schema.
Page::route('oriel-form-deferral', OrielDeferredFormPage::class, 'oriel-form-deferral');
Route::put('oriel-form-deferral', [DeferredFormController::class, 'update'])->middleware(HandlePrecognitiveRequests::class)->name('oriel-form-deferral.update');
// A wizard step deferred inside a page form: the page's reactive twin carries the step's follow-up,
// and the store route is both the step gate (a Precognition validate-only request) and the submit.
Page::route('oriel-wizard-deferral', OrielWizardDeferralPage::class, 'oriel-wizard-deferral');
Route::post('oriel-wizard-deferral', [WizardDeferralController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-wizard-deferral.store');
Page::route('oriel-team-membership', OrielTeamMembershipPage::class, 'oriel-team-membership');
// A live() field validates on blur through Precognition, which sends the form's
// body to this route: without the middleware the validate-only request would
// run the controller and save.
Route::put('oriel-team-membership', [TeamMembershipController::class, 'update'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-team-membership.update');

// The reactive form demo. Page::route() registers the page's GET and the POST its reactive forms
// send state to, applying anything chained to both so the two cannot be protected apart. The
// re-evaluation endpoint hangs off its own segment because the submit below shares the URI.
Page::route('oriel-reactive', OrielReactivePage::class, 'oriel-reactive');

// The two modals whose schemas re-evaluate. Each answers with a notification naming what it
// received and changes nothing: the modal's round trip and the submit after it are what is under
// test.
Route::post('oriel-reactive/estimate', function (Request $request) {
    $validated = $request->validate([
        'method' => ['required', 'in:standard,express,pickup'],
        'eta' => ['required', 'string'],
        'fee' => ['nullable', 'string'],
        'store' => ['nullable', 'in:leeds,york'],
    ]);

    Notification::make()->title(sprintf('Estimate sent: %s, %s', $validated['method'], $validated['eta']))->success()->send();

    return back();
})->middleware(HandlePrecognitiveRequests::class)->name('oriel-reactive.estimate');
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
})->middleware(HandlePrecognitiveRequests::class)->name('oriel-reactive.refund');
Route::post('oriel-reactive/submit', [OrielReactiveController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.store');

// The polymorphic picker's write. The pair is two ordinary columns, so nothing in the route is
// morph-shaped.
Route::post('oriel-reactive/assign', [OrielReactiveController::class, 'assign'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.assign');

// The saved order form's own route, so its rules come from its own schema rather than the account
// form's.
Route::post('oriel-reactive/order', [OrielReactiveController::class, 'storeOrder'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.order');

// The orphan notice's demo: its request requires a field its schema hides, so the 422 has nothing
// on the page to land on.
Route::post('oriel-reactive/orphan', [OrielReactiveController::class, 'storeOrphan'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-reactive.orphan');

Route::get('oriel-form', OrielFormPage::class)->name('oriel-form');
Route::post('oriel-form', [OrielFormController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-form.store');

Route::get('oriel-wizard', OrielWizardPage::class)->name('oriel-wizard');
// The wizard's step gate is a Precognition validate-only request to this route, hence the
// middleware and no second endpoint.
Route::post('oriel-wizard', [OrielWizardController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-wizard.store');

// The relationship repeater, on its own page rather than the project edit screen, where
// TasksRelationManager edits the same children.
Route::get('oriel-relationship', OrielRelationshipPage::class)->name('oriel-relationship');
Route::post('oriel-relationship', [OrielRelationshipController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-relationship.store');

// The same tasks as a fixed list: reordered with buttons, never grown or shrunk, which the
// boundary enforces.
Route::get('oriel-locked-tasks', OrielLockedTasksPage::class)->name('oriel-locked-tasks');
Route::post('oriel-locked-tasks', [OrielRelationshipController::class, 'storeLocked'])->name('oriel-locked-tasks.store');

// The item-container flags, one field per state. Nothing asserts the store's response.
Route::get('oriel-item-flags', OrielItemFlagsPage::class)->name('oriel-item-flags');
// Nested actions reading their parent modal's state. Routed through Page::route() for the
// re-evaluation twin the nested modal's prefix asks.
Page::route('oriel-parent-data', OrielParentDataPage::class, 'oriel-parent-data');
Route::post('oriel-parent-data/plan', [OrielParentDataController::class, 'plan'])->name('oriel-parent-data.plan');
Route::post('oriel-parent-data/code', [OrielParentDataController::class, 'code'])->name('oriel-parent-data.code');
Route::post('oriel-parent-data/draft', [OrielParentDataController::class, 'draft'])->name('oriel-parent-data.draft');
Route::post('oriel-parent-data/review', [OrielParentDataController::class, 'review'])->name('oriel-parent-data.review');
Route::post('oriel-parent-data/share', [OrielParentDataController::class, 'share'])->name('oriel-parent-data.share');
Route::post('oriel-item-flags', fn () => back())->name('oriel-item-flags.store');

// Actions drawn in every item of a repeater and a builder. The store writes nothing.
Route::get('oriel-item-actions', OrielItemActionsPage::class)->name('oriel-item-actions');
Route::post('oriel-item-actions', fn () => back())->name('oriel-item-actions.store');
Route::post('oriel-item-actions/invite', [OrielItemActionsController::class, 'invite'])->name('oriel-item-actions.invite');
Route::post('oriel-item-actions/top', [OrielItemActionsController::class, 'top'])->name('oriel-item-actions.top');
Route::post('oriel-item-actions/revoke', [OrielItemActionsController::class, 'revoke'])->name('oriel-item-actions.revoke');
Route::post('oriel-item-actions/shout', [OrielItemActionsController::class, 'shout'])->name('oriel-item-actions.shout');
Route::post('oriel-item-actions/double', [OrielItemActionsController::class, 'double'])->name('oriel-item-actions.double');
Route::post('oriel-item-actions/pin', [OrielItemActionsController::class, 'pin'])->name('oriel-item-actions.pin');
Route::post('oriel-item-actions/roster-copy', [OrielItemActionsController::class, 'rosterCopy'])->name('oriel-item-actions.roster-copy');
Route::post('oriel-item-actions/roster-drop', [OrielItemActionsController::class, 'rosterDrop'])->name('oriel-item-actions.roster-drop');
Route::post('oriel-item-actions/roster-first', [OrielItemActionsController::class, 'rosterFirst'])->name('oriel-item-actions.roster-first');

// The whole file upload. The gallery's own upload route validates before it stores a byte
// (an edited image meets the same rules), and the save claims the tokens onto the disk.
Route::get('oriel-gallery', OrielGalleryPage::class)->name('oriel-gallery');
Route::post('oriel-gallery/upload', [OrielGalleryController::class, 'upload'])->middleware('throttle:30,1')->name('oriel-gallery.upload');
Route::post('oriel-gallery', [OrielGalleryController::class, 'store'])->name('oriel-gallery.store');

// The rich editor's tail. Kept in the session and read back through the display door.
Route::get('oriel-rich-tail', OrielRichTailPage::class)->name('oriel-rich-tail');
Route::post('oriel-rich-tail', [OrielRichTailController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-rich-tail.store');

// FusedGroup. Validated and thrown away, with Precognition for the live member.
Route::get('oriel-fused-group', OrielFusedGroupPage::class)->name('oriel-fused-group');
Route::post('oriel-fused-group', [OrielFusedGroupController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-fused-group.store');

// The documentation's own examples, for the screenshot pipeline. Nothing is stored.
Route::get('oriel-docs-gallery', OrielDocsGalleryPage::class)->name('oriel-docs-gallery');
Route::post('oriel-docs-gallery', fn () => back())->name('oriel-docs-gallery.store');

// The inlineLabel() cascade. Validated and thrown away.
Route::get('oriel-inline-label', OrielInlineLabelPage::class)->name('oriel-inline-label');
Route::post('oriel-inline-label', [OrielInlineLabelController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-inline-label.store');

// The slider. Validated and echoed back, never stored.
Route::get('oriel-slider', OrielSliderPage::class)->name('oriel-slider');
Route::post('oriel-slider', [OrielSliderController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-slider.store');

// The modal table select: a task's project picked from a table in the field's slide-over.
Route::get('oriel-table-select', OrielTableSelectPage::class)->name('oriel-table-select');
Route::post('oriel-table-select', [OrielTableSelectController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-table-select.store');
Route::post('oriel-table-select/project', [OrielTableSelectController::class, 'storeProject'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-table-select.project');

Route::get('oriel-profile', OrielProfilePage::class)->name('oriel-profile');
Route::post('oriel-profile', [OrielProfileController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-profile.store');

// The non-navigating save. Both verbs reach the same controller and boundary and differ only in
// the answer (JSON or a redirect). App-owned, because who may write is the application's question.
Route::get('oriel-workspace-settings', OrielWorkspaceSettingsPage::class)->name('oriel-workspace-settings');
Route::patch('oriel-workspace-settings/{workspaceSetting}/save', WorkspaceSettingSaveController::class)
    ->name('oriel-workspace-settings.save');
Route::post('oriel-workspace-settings/{workspaceSetting}', [WorkspaceSettingSaveController::class, 'store'])
    ->name('oriel-workspace-settings.store');

Route::get('oriel-actions', OrielActionsPage::class)->name('oriel-actions');
Route::post('oriel-actions/notify', [OrielActionsController::class, 'notify'])->name('oriel-actions.notify');
Route::post('oriel-actions/info', [OrielActionsController::class, 'info'])->name('oriel-actions.info');
Route::post('oriel-actions/notify-by', [OrielActionsController::class, 'notifyBy'])->name('oriel-actions.notify-by');
Route::post('oriel-actions/note', [OrielActionsController::class, 'note'])->name('oriel-actions.note');
Route::post('oriel-actions/reset', [OrielActionsController::class, 'reset'])->name('oriel-actions.reset');
// The notification-breadth demos: actions in a toast, persistent plus icon, and a repeated
// predictable id replacing its toast in place.
Route::post('oriel-actions/notify-with-actions', [OrielActionsController::class, 'notifyWithActions'])->name('oriel-actions.notify-with-actions');
Route::post('oriel-actions/notify-persistent', [OrielActionsController::class, 'notifyPersistent'])->name('oriel-actions.notify-persistent');
Route::post('oriel-actions/notify-replace', [OrielActionsController::class, 'notifyReplace'])->name('oriel-actions.notify-replace');
// The two effect demos: the sticky pair is one notification and its server-side close; the
// announce fires a window event and renders nothing.
Route::post('oriel-actions/notify-sticky', [OrielActionsController::class, 'notifySticky'])->name('oriel-actions.notify-sticky');
Route::post('oriel-actions/dismiss-sticky', [OrielActionsController::class, 'dismissSticky'])->name('oriel-actions.dismiss-sticky');
Route::post('oriel-actions/announce', [OrielActionsController::class, 'announce'])->name('oriel-actions.announce');

// Endpoints that fail on purpose: a prefill fetch and an options fetch answering 401 (expired) and
// 429 (throttled, with Retry-After) are the only honest way to show what each surface does.
Route::get('oriel-actions/failing/{status}', FailingEndpointController::class)
    ->whereIn('status', ['401', '429', '500'])
    ->name('oriel-actions.failing');
// The multi-step modal: one route, its steps validating through the same middleware as the page
// wizard.
Route::post('oriel-actions/setup', [OrielActionsController::class, 'setup'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('oriel-actions.setup');
// The effects chain, the escape hatch a wizard cannot express: its second step is computed from
// what the first submitted, so the chain's shape is decided server side per run.
Route::post('oriel-actions/chain/start', [OrielActionsController::class, 'chainStart'])->name('oriel-actions.chain.start');
Route::post('oriel-actions/chain/one', [OrielActionsController::class, 'chainOne'])->name('oriel-actions.chain.one');
Route::post('oriel-actions/chain/two', [OrielActionsController::class, 'chainTwo'])->name('oriel-actions.chain.two');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

// The axe gate's collector, browser suite only. The Pest plugin's assertion reads only
// `result.violations`, so needs-review findings never reach the suite. The recorder in
// `app.blade.php` posts every axe run here and `tests/Pest.php` reads the file back, keeping the
// gate's verdict in the test suite.
if (app()->environment('testing')) {
    Route::post('__oriel-axe', function (Request $request) {
        AxeGateRecorder::record($request->json()->all());

        return response()->noContent();
    })->withoutMiddleware([ValidateCsrfToken::class]);

    // A service worker the browser suite registers to hold or fail the requests for an on demand
    // chunk inside the browser (rule 12): Pest's server answers static files itself and in order, so
    // nothing on the server can delay one. Rules arrive by message; a held request waits for a
    // release message, never a timer.
    Route::get('__oriel-chunk-gate.js', fn () => response(<<<'JS'
        let rules = [];
        const waiting = [];
        const seen = [];
        self.addEventListener('install', () => self.skipWaiting());
        self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
        self.addEventListener('message', (event) => {
            const { type, pattern, mode } = event.data;
            if (type === 'rule') rules.push({ pattern, mode });
            if (type === 'release') {
                rules = rules.filter((rule) => rule.pattern !== pattern);
                waiting.splice(0).forEach((held) => (held.pattern === pattern ? held.release() : waiting.push(held)));
            }
            event.ports[0].postMessage({ held: waiting.map((held) => held.url), seen });
        });
        self.addEventListener('fetch', (event) => {
            const rule = rules.find((candidate) => event.request.url.includes(candidate.pattern));
            if (!rule) return;
            seen.push(event.request.url);
            if (rule.mode === 'block') return event.respondWith(Response.error());
            event.respondWith(new Promise((release) => waiting.push({ pattern: rule.pattern, url: event.request.url, release })).then(() => fetch(event.request)));
        });
        JS, 200, ['Content-Type' => 'text/javascript', 'Cache-Control' => 'no-store']));
}

// The demo's Shop dashboard, at the demo's `/shop`. Its page asks viewAny of the orders, customers and products it reads.
Page::route('shop', ShopDashboardPage::class, 'shop.dashboard');

// The Shop, after the Filament demo's Shop. The table's own write routes sit above each resource's
// routes, whose `{record}` would otherwise swallow their literal segments. Each asks the resource's
// `viewAny` first, as every route `routes()` registers does (ADR-0155).
Route::prefix('shop/products')->name('shop.products.')->middleware(AuthorizeResourceAccess::class)->controller(ProductActionsController::class)->group(function (): void {
    Route::post('images', 'upload')->middleware('throttle:30,1')->name('images')->defaults('resource', ProductResource::class);
    Route::post('bulk-visibility', 'bulkVisibility')->name('bulk-visibility')->defaults('resource', ProductResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', ProductResource::class);
    Route::post('{product}/visibility', 'toggleVisibility')->name('visibility')->defaults('resource', ProductResource::class);
    Route::get('{product}/price', 'adjustments')->name('price.prefill')->defaults('resource', ProductResource::class);
    Route::patch('{product}/price', 'adjustPrice')->name('price')->defaults('resource', ProductResource::class);
    Route::get('{product}/stock', 'adjustments')->name('stock.prefill')->defaults('resource', ProductResource::class);
    Route::patch('{product}/stock', 'adjustStock')->name('stock')->defaults('resource', ProductResource::class);
});
ProductResource::routes('shop/products', except: ['restore', 'forceDelete']);
ProductCommentsRelationManager::routes(ProductResource::class, except: ['associate', 'dissociate', 'bulkDissociate', 'associatable']);

Route::prefix('shop/orders')->name('shop.orders.')->middleware(AuthorizeResourceAccess::class)->controller(OrderActionsController::class)->group(function (): void {
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', OrderResource::class);
    Route::post('{order}/process', 'process')->name('process')->defaults('resource', OrderResource::class)->withTrashed();
    Route::post('{order}/ship', 'ship')->name('ship')->defaults('resource', OrderResource::class)->withTrashed();
    Route::post('{order}/deliver', 'deliver')->name('deliver')->defaults('resource', OrderResource::class)->withTrashed();
    Route::post('{order}/cancel', 'cancel')->name('cancel')->defaults('resource', OrderResource::class)->withTrashed();
    Route::post('{order}/replicate', 'replicate')->name('replicate')->defaults('resource', OrderResource::class)->withTrashed();
});
OrderResource::routes('shop/orders');
OrderPaymentsRelationManager::routes(OrderResource::class, except: ['associate', 'dissociate', 'bulkDissociate', 'associatable']);

Route::prefix('shop/customers')->name('shop.customers.')->middleware(AuthorizeResourceAccess::class)->controller(CustomerActionsController::class)->group(function (): void {
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', CustomerResource::class);
    Route::get('{customer}/email', 'emailRecipient')->name('email.prefill')->defaults('resource', CustomerResource::class)->withTrashed();
    Route::post('{customer}/email', 'sendEmail')->name('email')->defaults('resource', CustomerResource::class)->withTrashed();
});
CustomerResource::routes('shop/customers');
CustomerAddressesRelationManager::routes(CustomerResource::class);
CustomerPaymentsRelationManager::routes(CustomerResource::class, except: ['associate', 'dissociate', 'bulkDissociate', 'associatable']);

Route::prefix('shop/brands')->name('shop.brands.')->middleware(AuthorizeResourceAccess::class)->controller(BrandActionsController::class)->group(function (): void {
    Route::post('reorder', 'reorder')->name('reorder')->defaults('resource', BrandResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', BrandResource::class);
    Route::post('{brand}/visibility', 'toggleVisibility')->name('visibility')->defaults('resource', BrandResource::class);
});
BrandResource::routes('shop/brands', except: ['restore', 'forceDelete']);
BrandProductsRelationManager::routes(BrandResource::class, except: ['update', 'associate', 'dissociate', 'bulkDissociate', 'associatable']);
BrandAddressesRelationManager::routes(BrandResource::class);

Route::prefix('shop/categories')->name('shop.categories.')->middleware(AuthorizeResourceAccess::class)->controller(CategoryActionsController::class)->group(function (): void {
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', CategoryResource::class);
    Route::post('{category}/visibility', 'toggleVisibility')->name('visibility')->defaults('resource', CategoryResource::class);
});
CategoryResource::routes('shop/categories', except: ['restore', 'forceDelete']);
CategoryProductsRelationManager::routes(CategoryResource::class, except: ['update', 'attach', 'detach', 'bulkDetach', 'attachable']);

// The demo's HR dashboard, at the demo's `/hr`. Its page asks viewAny of every model its widgets read.
Page::route('hr', HrDashboardPage::class, 'hr.dashboard');

// HR, after the Filament demo's HR. Departments is a manage records resource: its modals post to
// the list's own routes, each asking the resource's `viewAny` first (ADR-0155).
Route::prefix('hr/departments')->name('hr.departments.')->middleware(AuthorizeResourceAccess::class)->controller(DepartmentActionsController::class)->group(function (): void {
    Route::post('/', 'store')->middleware(HandlePrecognitiveRequests::class)->name('store')->defaults('resource', DepartmentResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', DepartmentResource::class);
    Route::get('{department}', 'show')->name('show')->defaults('resource', DepartmentResource::class);
    Route::put('{department}', 'update')->middleware(HandlePrecognitiveRequests::class)->name('update')->defaults('resource', DepartmentResource::class);
    Route::delete('{department}', 'destroy')->name('destroy')->defaults('resource', DepartmentResource::class);
    Route::get('{department}/budget', 'budget')->name('budget.prefill')->defaults('resource', DepartmentResource::class);
    Route::patch('{department}/budget', 'adjustBudget')->name('budget')->defaults('resource', DepartmentResource::class);
    Route::post('{department}/deactivate', 'deactivate')->name('deactivate')->defaults('resource', DepartmentResource::class);
    Route::post('{department}/activate', 'activate')->name('activate')->defaults('resource', DepartmentResource::class);
    Route::post('{department}/replicate', 'replicate')->name('replicate')->defaults('resource', DepartmentResource::class);
});
DepartmentResource::routes('hr/departments');

Route::prefix('hr/employees')->name('hr.employees.')->middleware(AuthorizeResourceAccess::class)->controller(EmployeeActionsController::class)->group(function (): void {
    Route::post('bulk-department', 'bulkDepartment')->name('bulk-department')->defaults('resource', EmployeeResource::class);
    Route::post('bulk-active', 'bulkActive')->name('bulk-active')->defaults('resource', EmployeeResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', EmployeeResource::class);
    Route::post('{employee}/toggle-active', 'toggleActive')->name('toggle-active')->defaults('resource', EmployeeResource::class);
    Route::get('{employee}/department', 'department')->name('department.prefill')->defaults('resource', EmployeeResource::class);
    Route::patch('{employee}/department', 'changeDepartment')->name('department')->defaults('resource', EmployeeResource::class);
});
EmployeeResource::routes('hr/employees');

Route::prefix('hr/leave-requests')->name('hr.leave-requests.')->middleware(AuthorizeResourceAccess::class)->controller(LeaveRequestActionsController::class)->group(function (): void {
    Route::post('bulk-approve', 'bulkApprove')->name('bulk-approve')->defaults('resource', LeaveRequestResource::class);
    Route::post('bulk-reject', 'bulkReject')->name('bulk-reject')->defaults('resource', LeaveRequestResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', LeaveRequestResource::class);
    Route::post('{leaveRequest}/approve', 'approve')->name('approve')->defaults('resource', LeaveRequestResource::class);
    Route::post('{leaveRequest}/reject', 'reject')->name('reject')->defaults('resource', LeaveRequestResource::class);
    Route::patch('{leaveRequest}/cell', 'cell')->name('cell')->defaults('resource', LeaveRequestResource::class);
});
LeaveRequestResource::routes('hr/leave-requests', except: ['restore', 'forceDelete']);

Route::prefix('hr/expenses')->name('hr.expenses.')->middleware(AuthorizeResourceAccess::class)->controller(ExpenseActionsController::class)->group(function (): void {
    Route::post('receipts', 'upload')->middleware('throttle:30,1')->name('receipts')->defaults('resource', ExpenseResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', ExpenseResource::class);
    Route::post('{expense}/submit', 'submit')->name('submit')->defaults('resource', ExpenseResource::class);
    Route::post('{expense}/approve', 'approve')->name('approve')->defaults('resource', ExpenseResource::class);
    Route::post('{expense}/reject', 'reject')->name('reject')->defaults('resource', ExpenseResource::class);
    Route::post('{expense}/reimburse', 'reimburse')->name('reimburse')->defaults('resource', ExpenseResource::class);
    Route::post('{expense}/flag', 'flag')->name('flag')->defaults('resource', ExpenseResource::class);
});
ExpenseResource::routes('hr/expenses', except: ['restore', 'forceDelete']);

// Projects, after the Filament demo's Projects group, at the demo's unprefixed urls. Their slugs keep their route names apart from the Work group's projects and tasks (ADR-0155 gates as above).
Route::prefix('projects')->name('hr.projects.')->middleware(AuthorizeResourceAccess::class)->controller(ProjectActionsController::class)->group(function (): void {
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', HrProjectResource::class);
    Route::get('{project}/status', 'status')->name('status.prefill')->defaults('resource', HrProjectResource::class);
    Route::patch('{project}/status', 'changeStatus')->name('status')->defaults('resource', HrProjectResource::class);
    Route::post('{project}/hold', 'hold')->name('hold')->defaults('resource', HrProjectResource::class);
    Route::post('{project}/resume', 'resume')->name('resume')->defaults('resource', HrProjectResource::class);
    Route::post('{project}/complete', 'complete')->name('complete')->defaults('resource', HrProjectResource::class);
});
Route::prefix('projects/{project}/tasks')->name('hr.projects.tasks.')->middleware(AuthorizeResourceAccess::class)->controller(TaskActionsController::class)->group(function (): void {
    Route::post('bulk-status', 'bulkStatus')->name('bulk-status')->defaults('resource', HrTaskResource::class);
    Route::post('bulk-assign', 'bulkAssign')->name('bulk-assign')->defaults('resource', HrTaskResource::class);
});
HrProjectResource::routes('projects');
ProjectTasksRelationManager::routes(HrProjectResource::class, except: ['associate', 'dissociate', 'bulkDissociate', 'associatable']);

Route::prefix('tasks')->name('hr.tasks.')->middleware(AuthorizeResourceAccess::class)->controller(TaskActionsController::class)->group(function (): void {
    Route::post('bulk-status', 'bulkStatus')->name('bulk-status')->defaults('resource', HrTaskResource::class);
    Route::post('bulk-assign', 'bulkAssign')->name('bulk-assign')->defaults('resource', HrTaskResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', HrTaskResource::class);
    Route::post('{task}/start', 'start')->name('start')->defaults('resource', HrTaskResource::class);
    Route::post('{task}/review', 'review')->name('review')->defaults('resource', HrTaskResource::class);
    Route::get('{task}/complete', 'completion')->name('complete.prefill')->defaults('resource', HrTaskResource::class);
    Route::post('{task}/complete', 'complete')->name('complete')->defaults('resource', HrTaskResource::class);
    Route::post('{task}/assign', 'assign')->name('assign')->defaults('resource', HrTaskResource::class);
    Route::post('{task}/priority', 'priority')->name('priority')->defaults('resource', HrTaskResource::class);
    Route::post('{task}/replicate', 'replicate')->name('replicate')->defaults('resource', HrTaskResource::class);
});
HrTaskResource::routes('tasks', except: ['restore', 'forceDelete']);

Route::prefix('timesheets')->name('hr.timesheets.')->middleware(AuthorizeResourceAccess::class)->controller(TimesheetActionsController::class)->group(function (): void {
    Route::post('bulk-billable', 'bulkBillable')->name('bulk-billable')->defaults('resource', TimesheetResource::class);
    Route::post('bulk-non-billable', 'bulkNonBillable')->name('bulk-non-billable')->defaults('resource', TimesheetResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', TimesheetResource::class);
    Route::post('{timesheet}/billable', 'toggleBillable')->name('billable')->defaults('resource', TimesheetResource::class);
});
TimesheetResource::routes('timesheets', except: ['restore', 'forceDelete']);

// The Blog, after the Filament demo's Blog, at the demo's `/blog/...` urls. Categories and Authors are manage records resources: their modals post to the list's own routes, each asking the resource's `viewAny` first (ADR-0155).
Route::prefix('blog/posts')->name('blog.posts.')->middleware(AuthorizeResourceAccess::class)->controller(PostActionsController::class)->group(function (): void {
    Route::post('image', 'upload')->middleware('throttle:30,1')->name('image')->defaults('resource', PostResource::class);
    Route::post('attachments', 'attach')->middleware('throttle:30,1')->name('attachments')->defaults('resource', PostResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', PostResource::class);
    Route::post('{post}/toggle-publish', 'togglePublish')->name('toggle-publish')->defaults('resource', PostResource::class);
    Route::post('{post}/publish', 'publish')->name('publish')->defaults('resource', PostResource::class);
    Route::post('{post}/unpublish', 'unpublish')->name('unpublish')->defaults('resource', PostResource::class);
});
PostResource::routes('blog/posts', except: ['restore', 'forceDelete']);
PostCommentsRelationManager::routes(PostResource::class, except: ['associate', 'dissociate', 'bulkDissociate', 'associatable']);

Route::prefix('blog/categories')->name('blog.categories.')->middleware(AuthorizeResourceAccess::class)->controller(BlogCategoryActionsController::class)->group(function (): void {
    Route::post('/', 'store')->middleware(HandlePrecognitiveRequests::class)->name('store')->defaults('resource', BlogCategoryResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', BlogCategoryResource::class);
    Route::get('{category}', 'show')->name('show')->defaults('resource', BlogCategoryResource::class);
    Route::put('{category}', 'update')->middleware(HandlePrecognitiveRequests::class)->name('update')->defaults('resource', BlogCategoryResource::class);
    Route::delete('{category}', 'destroy')->name('destroy')->defaults('resource', BlogCategoryResource::class);
    Route::post('{category}/visibility', 'toggleVisibility')->name('visibility')->defaults('resource', BlogCategoryResource::class);
});
BlogCategoryResource::routes('blog/categories');

Route::prefix('blog/authors')->name('blog.authors.')->middleware(AuthorizeResourceAccess::class)->controller(AuthorActionsController::class)->group(function (): void {
    Route::post('/', 'store')->middleware(HandlePrecognitiveRequests::class)->name('store')->defaults('resource', AuthorResource::class);
    Route::delete('bulk-delete', 'bulkDelete')->name('bulk-delete')->defaults('resource', AuthorResource::class);
    Route::get('{author}', 'show')->name('show')->defaults('resource', AuthorResource::class);
    Route::put('{author}', 'update')->middleware(HandlePrecognitiveRequests::class)->name('update')->defaults('resource', AuthorResource::class);
    Route::delete('{author}', 'destroy')->name('destroy')->defaults('resource', AuthorResource::class);
});
AuthorResource::routes('blog/authors');

<?php

declare(strict_types=1);

use App\Enums\HR\LeaveStatus;
use App\Models\HR\Employee;
use App\Models\HR\LeaveRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

// The answers of the writes that navigate nowhere, read where the reader reads them (ADR-0033
// amendment of 2026-12-02): a cell edit and a reorder that the server refuses roll back and say so,
// a refusal of a later edit never undoes an earlier one that was stored, and a crash shows no
// exception text. The answers' bytes are tests/Feature/WriteAnswersTest.php; these are the request
// really sent, the cell really drawn and the toast really shown.

/** Records the URL and body of each cell edit the client sends, and counts the answered ones. */
const WRITE_ANSWERS_RECORDER_JS = <<<'JS'
    (() => {
        window.__edits = [];
        window.__editsAnswered = 0;
        if (window.__editsProbe) return;
        window.__editsProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__edit = { method: String(method).toUpperCase(), url: String(url) };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__edit && /\/cell$/.test(this.__edit.url) && typeof body === 'string') {
                const entry = { ...this.__edit, body };
                window.__edits.push(entry);
                this.addEventListener('loadend', () => { entry.status = this.status; entry.response = this.responseText; window.__editsAnswered++; });
            }
            return send.call(this, body);
        };
        return true;
    })()
JS;

/** The text of every toast on the page. */
const WRITE_ANSWERS_TOASTS_JS = "Array.from(document.querySelectorAll('[data-sonner-toast]')).map((el) => el.textContent.trim()).join(' | ')";

function writeAnswersCell(string $label): string
{
    return "[data-slot=\"table-edit-select\"][aria-label=\"{$label}\"]";
}

function writeAnswersLeaveRequest(): LeaveRequest
{
    return LeaveRequest::factory()->create(['employee_id' => Employee::factory()->create(['name' => 'Grace Hopper'])->id, 'status' => LeaveStatus::Pending]);
}

it('rolls a cell edit the policy refuses back, and says why when the handler answered a bare 403', function () {
    $request = writeAnswersLeaveRequest();
    Gate::before(fn (?User $user, string $ability): ?bool => $ability === 'update' ? false : null);

    $page = withoutMotion(visit('/hr/leave-requests'))->assertSee('Grace Hopper');
    $page->script(WRITE_ANSWERS_RECORDER_JS);

    $page->click(writeAnswersCell('Status for Grace Hopper'))
        ->assertVisible('[role="listbox"]')
        ->click('[role="option"]:has-text("Taken")');

    eventually(fn () => expect($page->script(WRITE_ANSWERS_TOASTS_JS))->toContain('You are not allowed to make that change.'));

    expect(json_decode((string) $page->script('window.__edits[0].body'), true))->toBe(['key' => (string) $request->id, 'column' => 'status', 'value' => 'taken'])
        ->and($page->script('window.__edits[0].method'))->toBe('PATCH')
        ->and($request->fresh()->status)->toBe(LeaveStatus::Pending);

    $page->assertSeeIn(writeAnswersCell('Status for Grace Hopper'), 'Pending')
        ->assertNoJavaScriptErrors();
});

it('shows no exception text when a cell edit crashes, and puts the cell back', function () {
    $request = writeAnswersLeaveRequest();
    // Armed once the list is drawn: the row actions ask the same policy while the page renders.
    $armed = false;
    Gate::before(function (?User $user, string $ability) use (&$armed): ?bool {
        throw_if($armed && $ability === 'update', RuntimeException::class, 'SQLSTATE secret-column-name');

        return null;
    });

    $page = withoutMotion(visit('/hr/leave-requests'))->assertSee('Grace Hopper');
    $armed = true;
    $page->script(WRITE_ANSWERS_RECORDER_JS);

    $page->click(writeAnswersCell('Status for Grace Hopper'))
        ->assertVisible('[role="listbox"]')
        ->click('[role="option"]:has-text("Taken")');

    eventually(fn () => expect($page->script('window.__editsAnswered'))->toBe(1));
    // The positive settled signal: the cell is back on what the record holds.
    eventually(fn () => $page->assertSeeIn(writeAnswersCell('Status for Grace Hopper'), 'Pending'));

    // The answer the client held was a 500 with a message of its own ("Server Error" here, the
    // exception text under APP_DEBUG), and none of it is drawn.
    expect($page->script('window.__edits[0].status'))->toBe(500)
        ->and(json_decode((string) $page->script('window.__edits[0].response'), true)['message'])->toBeString()->not->toBeEmpty();

    expect($page->script('document.body.innerText'))->not->toContain('secret-column-name')
        ->and($page->script('document.body.innerText'))->not->toContain('SQLSTATE')
        ->and($page->script(WRITE_ANSWERS_TOASTS_JS))->not->toContain('Server Error')
        ->and($page->script(WRITE_ANSWERS_TOASTS_JS))->not->toContain('secret-column-name')
        ->and($request->fresh()->status)->toBe(LeaveStatus::Pending);

    $page->assertNoJavaScriptErrors();
});

it('toasts the refusal of a select cell once, and puts the cell back', function () {
    $project = Project::factory()->create(['name' => 'Funded', 'status' => 'active', 'budget' => 1000, 'owner_id' => null, 'reviewer_id' => null]);

    $page = withoutMotion(visit('/oriel-select-cells'))->assertSee('Funded');
    $page->script(WRITE_ANSWERS_RECORDER_JS);

    // The page offered Done while the budget stood; the server decides at the write.
    $project->update(['budget' => null]);

    $page->click(writeAnswersCell('Status for Funded'))
        ->assertVisible('[role="listbox"]')
        ->click('[role="option"]:has-text("Done")');

    eventually(fn () => expect($page->script(WRITE_ANSWERS_TOASTS_JS))->toContain('Could not save'));

    expect($page->script("document.querySelectorAll('[data-sonner-toast]').length"))->toBe(1)
        ->and($page->script('window.__edits.length'))->toBe(1)
        ->and($project->fresh()->status)->toBe('active');

    $page->assertSeeIn(writeAnswersCell('Status for Funded'), 'Active')
        ->assertNoJavaScriptErrors();
});

it('leaves the value of the edit the server stored in the cell when the next edit is refused (R4-06)', function () {
    // Every editable control is disabled while its edit is in flight, so two edits of one cell are
    // never in the air together in a browser; that overlap is the composable's unit test. What a
    // reader can do is a second edit after the first was stored, and it must roll back to the first.
    $project = Project::factory()->create(['name' => 'Funded', 'status' => 'active', 'budget' => 1000, 'owner_id' => null, 'reviewer_id' => null]);

    $page = withoutMotion(visit('/oriel-select-cells'))->assertSee('Funded');
    $page->script(WRITE_ANSWERS_RECORDER_JS);
    $page->script(holdWrites('/cell$'));

    $page->click(writeAnswersCell('Status for Funded'))
        ->assertVisible('[role="listbox"]')
        ->click('[role="option"]:has-text("Planned")');
    eventually(fn () => expect($page->script('window.__writes.length'))->toBe(1));
    $page->script('window.__releaseWrites()');
    eventually(fn () => expect($page->script('window.__editsAnswered'))->toBe(1));
    expect($project->fresh()->status)->toBe('planned');

    // The server refuses the second edit, and the request is held so the optimistic cell is read.
    $project->update(['budget' => null]);
    $page->click(writeAnswersCell('Status for Funded'))
        ->assertVisible('[role="listbox"]')
        ->click('[role="option"]:has-text("Done")');
    eventually(fn () => expect($page->script('window.__writes.length'))->toBe(2));
    $page->assertSeeIn(writeAnswersCell('Status for Funded'), 'Done');

    $page->script('window.__releaseWrites()');
    eventually(fn () => expect($page->script(WRITE_ANSWERS_TOASTS_JS))->toContain('Could not save'));

    expect($project->fresh()->status)->toBe('planned');
    $page->assertSeeIn(writeAnswersCell('Status for Funded'), 'Planned')
        ->assertNoJavaScriptErrors();
});

it('snaps a reorder the server refuses back, and says so', function () {
    $project = Project::factory()->create(['name' => 'Wire protocol v3']);

    foreach (range(1, 4) as $index) {
        Task::factory()->create(['project_id' => $project->id, 'title' => sprintf('Task %02d', $index), 'done' => false, 'due_date' => null, 'position' => $index * 10]);
    }

    $page = showManagers(withoutMotion(visit("/oriel-projects/{$project->id}/edit?tasks%5Breordering%5D=1")));
    $page->script(WRITE_ANSWERS_RECORDER_JS);

    // A row the table showed is gone by the time the claim arrives, so the claim names a row the
    // table no longer shows.
    $project->tasks()->where('title', 'Task 04')->delete();
    $first = $project->tasks()->orderBy('id')->first();

    $page->click('[data-oriel-row-key="'.$first->id.'"] [data-oriel-row-reorder-down]');

    eventually(fn () => expect($page->script(WRITE_ANSWERS_TOASTS_JS))->toContain('Could not save the new order'));

    $titles = $page->script("Array.from(document.querySelectorAll('[data-oriel-row-key]')).map((row) => row.textContent.match(/Task \\d\\d/)?.[0]).join(',')");

    expect($titles)->toStartWith('Task 01,Task 02,Task 03')
        ->and($project->tasks()->orderBy('position')->pluck('title')->all())->toBe(['Task 01', 'Task 02', 'Task 03']);

    $page->assertNoJavaScriptErrors();
});

it('draws the cut of a limited list in the words core sent, and expands it', function () {
    $project = Project::factory()->create(['name' => 'Tagged', 'tags' => ['a', 'b', 'c', 'd', 'e']]);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}"))->assertSee('Tagged');

    $page->assertSee('Show 2 more')->assertDontSee('Show 2 less');
    expect($page->script("document.body.innerText.includes('d')"))->toBeTrue();

    $page->click('button:has-text("Show 2 more")')
        ->assertSee('Show 2 less')
        ->assertNoJavaScriptErrors();
});

it('keeps a since() cell in the application\'s language once the page has settled, with an English browser', function () {
    app()->setLocale('fr');
    $project = Project::factory()->create(['name' => 'Datée', 'created_at' => now()->subDays(3)]);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}")->withLocale('en-US'))->assertSee('Datée');

    // The renderer takes the cell over from the server's phrase after mount, so it is read after
    // the first tick, never before it.
    eventually(fn () => expect($page->script('document.body.innerText'))->toContain('il y a 3 jours'));
    expect($page->script('document.body.innerText'))->not->toContain('3 days ago');

    $page->assertNoJavaScriptErrors();
});

it('saves an edit form that keeps its stored upload, claiming the kept file for its own record', function () {
    Storage::fake('public');
    Storage::disk('public')->put('project-briefs/brief.pdf', 'bytes');
    $project = Project::factory()->create(['name' => 'Has a brief', 'brief_path' => 'project-briefs/brief.pdf']);

    $page = withoutMotion(visit("/oriel-projects/{$project->id}/edit"))->assertSee('brief.pdf');

    $page->fill('[placeholder="Project name"]', 'Renamed with a brief')->submit();

    eventually(fn () => expect($project->fresh()->name)->toBe('Renamed with a brief'));
    expect($project->fresh()->brief_path)->toBe('project-briefs/brief.pdf');

    $page->assertNoJavaScriptErrors();
});

<?php

declare(strict_types=1);

use App\Enums\HR\ExpenseStatus;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use Database\Seeders\HrProjectsSeeder;
use Database\Seeders\HrSeeder;

// The expense create wizard end to end: the details step is gated, a line's quantity and unit price recompute its amount and the total over the reactive round trip, and Create writes a draft with its line and lands on the view page. What each step validates and what the round trip answers is tests/Feature/HR/HrExpensesTest.php.

/** Records each reactive POST's body and status. */
const HR_EXPENSE_RECORDER = <<<'JS'
    (() => {
        window.__expense = [];
        if (window.__expenseProbe) return;
        window.__expenseProbe = true;
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__expense = { url: String(url), body: null, status: null };
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function (body) {
            const entry = this.__expense;
            entry.body = typeof body === 'string' ? body : null;
            window.__expense.push(entry);
            this.addEventListener('loadend', () => { entry.status = this.status; });
            return send.call(this, body);
        };
    })()
JS;

/** A labelled field's control. */
function hrExpenseField(string $label, string $control = 'input'): string
{
    return '[data-slot="field"]:has(label:text-is("'.$label.'")) '.$control;
}

/** The drawn values of the first line's amount and the total. */
function hrExpenseAmounts(mixed $page): array
{
    return (array) $page->script(<<<'JS'
        [
            document.querySelector('[data-slot="oriel-repeater-item"] input:disabled')?.value ?? null,
            [...document.querySelectorAll('[data-slot="field"]')].find((field) => field.querySelector('label')?.textContent.trim() === 'Total amount')?.querySelector('input')?.value ?? null,
        ]
    JS);
}

it('gates the details step, recomputes the line amount and the total live, and creates a draft onto its view page', function () {
    Employee::factory()->create(['name' => 'Grace Hopper']);

    $page = withoutMotion(visit('/hr/expenses/create'))->assertSee('Policy notice');

    $page->click('[data-slot="wizard-next"]')
        ->assertSee('The employee field is required.')
        ->assertNoAccessibilityIssues();

    $page->click('[data-oriel-select="employee_id"] input')
        ->type('[data-oriel-select="employee_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Travel')
        ->fill(hrExpenseField('Description', 'textarea'), 'Client visit')
        ->click('[data-slot="wizard-next"]')
        ->assertVisible('[data-slot="oriel-repeater-item"]');

    $page->script(HR_EXPENSE_RECORDER);
    $row = '[data-slot="oriel-repeater-item"]';
    // The row's inputs in column order: Description, Quantity, Unit Price, Amount, Date.
    $page->fill("{$row} input >> nth=0", 'Train')
        ->fill("{$row} input >> nth=1", '4')
        ->fill("{$row} input >> nth=2", '231.44')
        ->click("{$row} input >> nth=0");

    eventually(fn () => expect(hrExpenseAmounts($page)[0])->toBe('925.76'));

    $reactive = json_decode((string) $page->script('window.__expense.filter((request) => request.url.endsWith("/hr/expenses/create/_oriel/reactive")).at(-1).body'), true)['_oriel_reactive'];

    expect($reactive['updated'])->toBe('expenseLines.0.unit_price')
        ->and($reactive['state']['expenseLines'][0])->toMatchArray(['quantity' => '4', 'unit_price' => '231.44']);

    $page->assertNoAccessibilityIssues()
        ->click('[data-slot="wizard-next"]')
        ->assertVisible(hrExpenseField('Total amount'));

    expect(hrExpenseAmounts($page)[1])->toBe('925.76');

    $page->assertNoAccessibilityIssues()
        ->click('[data-slot="wizard-submit"]')
        ->assertSee('View EXP-');

    $expense = Expense::query()->sole();

    expect($expense->only(['status', 'total_amount', 'description']))->toEqual(['status' => ExpenseStatus::Draft, 'total_amount' => '925.76', 'description' => 'Client visit'])
        ->and($expense->expenseLines()->sole()->only(['description', 'quantity', 'amount']))->toEqual(['description' => 'Train', 'quantity' => 4, 'amount' => '925.76']);

    $page->assertPathIs("/hr/expenses/{$expense->id}")->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('sends the live blur from a line added on the client, and the line amount and the total follow it', function () {
    Employee::factory()->create(['name' => 'Grace Hopper']);

    $page = withoutMotion(visit('/hr/expenses/create'))
        ->click('[data-oriel-select="employee_id"] input')
        ->type('[data-oriel-select="employee_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Travel')
        ->fill(hrExpenseField('Description', 'textarea'), 'Client visit')
        ->click('[data-slot="wizard-next"]')
        ->assertVisible('[data-slot="oriel-repeater-item"]');

    $row = '[data-slot="oriel-repeater-item"]';
    $page->fill("{$row} >> nth=0 >> input >> nth=0", 'Train')
        ->fill("{$row} >> nth=0 >> input >> nth=2", '100')
        ->click("{$row} >> nth=0 >> input >> nth=0");
    eventually(fn () => expect(hrExpenseAmounts($page)[0])->toBe('100.00'));

    // The second line never met the server: no round trip has named it yet.
    $page->click('[data-slot="oriel-repeater-add"]')->assertCount($row, 2);
    $page->script(HR_EXPENSE_RECORDER);
    $page->fill("{$row} >> nth=1 >> input >> nth=0", 'Hotel')
        ->fill("{$row} >> nth=1 >> input >> nth=1", '2')
        ->fill("{$row} >> nth=1 >> input >> nth=2", '80.50')
        ->click("{$row} >> nth=1 >> input >> nth=0");

    eventually(fn () => expect($page->script("document.querySelectorAll('[data-slot=\"oriel-repeater-item\"]')[1].querySelector('input:disabled').value"))->toBe('161.00'));

    $sent = array_values(array_filter((array) $page->script('window.__expense'), fn (mixed $request): bool => str_ends_with(((array) $request)['url'], '/hr/expenses/create/_oriel/reactive')));
    $reactive = json_decode((string) ((array) end($sent))['body'], true)['_oriel_reactive'];

    expect($reactive['updated'])->toMatch('/^expenseLines\.[^.]+\.unit_price$/')
        ->and(array_values($reactive['state']['expenseLines'])[1])->toMatchArray(['description' => 'Hotel', 'quantity' => '2', 'unit_price' => '80.50']);

    $page->click('[data-slot="wizard-next"]')->assertVisible(hrExpenseField('Total amount'));

    expect(hrExpenseAmounts($page)[1])->toBe('261.00');
    $page->assertNoJavaScriptErrors();
});

it('recomputes the total when a line is added or deleted, sending the repeater\'s own round trip each time', function () {
    Employee::factory()->create(['name' => 'Grace Hopper']);
    $row = '[data-slot="oriel-repeater-item"]';
    $passes = fn (mixed $page): array => array_values(array_map(
        fn (mixed $request): array => json_decode((string) ((array) $request)['body'], true)['_oriel_reactive'],
        array_filter((array) $page->script('window.__expense'), fn (mixed $request): bool => str_ends_with(((array) $request)['url'], '/hr/expenses/create/_oriel/reactive') && ((array) $request)['status'] === 200),
    ));

    $page = withoutMotion(visit('/hr/expenses/create'))
        ->click('[data-oriel-select="employee_id"] input')
        ->type('[data-oriel-select="employee_id"] input', 'Grace')
        ->click('[role="option"] >> text="Grace Hopper"')
        ->click('[data-slot="toggle-buttons"] >> text=Travel')
        ->fill(hrExpenseField('Description', 'textarea'), 'Client visit')
        ->click('[data-slot="wizard-next"]')
        ->assertVisible($row);
    $page->fill("{$row} >> nth=0 >> input >> nth=0", 'Train')
        ->fill("{$row} >> nth=0 >> input >> nth=2", '100')
        ->click("{$row} >> nth=0 >> input >> nth=0");
    eventually(fn () => expect(hrExpenseAmounts($page)[0])->toBe('100.00'));

    $page->script(HR_EXPENSE_RECORDER);
    $page->click('[data-slot="oriel-repeater-add"]')->assertCount($row, 2);
    eventually(fn () => expect(array_column($passes($page), 'updated'))->toBe(['expenseLines']));

    $page->fill("{$row} >> nth=1 >> input >> nth=0", 'Hotel')
        ->fill("{$row} >> nth=1 >> input >> nth=2", '50')
        ->click("{$row} >> nth=1 >> input >> nth=0");
    eventually(fn () => expect(count($passes($page)))->toBe(2));

    $page->click('button[aria-label="Remove item 1"]')->assertCount($row, 1);
    eventually(fn () => expect(count($passes($page)))->toBe(3));

    $deleted = $passes($page)[2];

    expect($deleted['updated'])->toBe('expenseLines')
        ->and(array_column(array_values($deleted['state']['expenseLines']), 'description'))->toBe(['Hotel']);

    $page->click('[data-slot="wizard-next"]')->assertVisible(hrExpenseField('Total amount'));

    expect(hrExpenseAmounts($page)[1])->toBe('50.00');
    $page->assertNoJavaScriptErrors();
});

it('keeps the list\'s overflow inside its own box at 1280, every column drawn and the row menu reachable', function () {
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);

    $page = awaitMounted(visit('/hr/expenses'));
    resizeAndSettle($page, 1280);

    expect(listReach($page))->toBe(['pageOverflow' => 0, 'boxOverflows' => true, 'actionsReachable' => true, 'headers' => ['Expense number', 'Employee', 'Category', 'Status', 'Total amount', 'Project', 'Submitted at', 'Actions']]);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

it('draws a failed flag\'s errors in its modal when the lazy stats\' read lands between the flag and its redirect', function () {
    $expense = Expense::factory()->create(['status' => ExpenseStatus::Submitted]);

    // Opened from the view page, so the probe is in place before the list's first request.
    $page = withoutMotion(visit("/hr/expenses/{$expense->id}"))->assertSee($expense->expense_number);
    $page->script(holdBackgroundReads('/hr/expenses/_oriel/call/flag/'.$expense->id.'$'));
    $page->click('[data-slot="breadcrumb-link"] >> text=Expenses')->assertPresent("[data-slot=\"table-body\"] tr:has-text(\"{$expense->expense_number}\")");

    // The header stats ask after the list draws; the probe holds that read in the browser.
    eventually(fn () => expect(array_column(array_filter(backgroundReadRequests($page), fn (array $request): bool => $request['held'] && ! $request['aborted']), 'partial'))->toHaveCount(1));
    $page->assertDontSee('Pending Approval');

    $page->click("[data-slot=\"table-body\"] tr:has-text(\"{$expense->expense_number}\") [data-slot=\"dropdown-menu-trigger\"]")
        ->click('[role="menuitem"] >> text=Flag');
    awaitDialogOpen($page)->click('[role="dialog"] button >> text="Flag"');

    // Every request has ended, the held read included, which reached the server behind the flag.
    eventually(fn () => expect(collect(backgroundReadRequests($page))->every(fn (array $request): bool => $request['done'] && (! $request['held'] || $request['status'] !== null)))->toBeTrue());
    $requests = collect(backgroundReadRequests($page));
    $flag = $requests->sole(fn (array $request): bool => $request['method'] === 'POST' && str_ends_with($request['url'], '/_oriel/call/flag/'.$expense->id));
    $late = $requests->filter(fn (array $request): bool => $request['held']);

    expect($flag['status'])->toBe(200)
        ->and($late)->not->toBeEmpty()
        ->and($late->every(fn (array $request): bool => $request['status'] === 200 && $request['sentAt'] > $flag['sentAt']))->toBeTrue();

    $page->assertSeeIn('[role="dialog"]', 'The reason for flagging field is required.')->assertSee('Pending Approval')->assertNoJavaScriptErrors();
    expect($expense->fresh()->status)->toBe(ExpenseStatus::Submitted);
});

it('tints the row menu\'s success and warning items in their text colours and the EditAction preset\'s item in primary, as v5 does, and scans the open menu', function (string $mode) {
    $expense = Expense::factory()->create(['status' => ExpenseStatus::Submitted]);

    $page = withoutMotion($mode === 'dark' ? visit('/hr/expenses')->inDarkMode() : visit('/hr/expenses')->inLightMode())
        ->click("[data-slot=\"table-body\"] tr:has-text(\"{$expense->expense_number}\") [data-slot=\"dropdown-menu-trigger\"]")
        ->assertVisible('[role="menuitem"] >> text=Flag');

    // Each colour is resolved from its token through a probe, so the comparison is colour against colour.
    $colours = $page->script(<<<'JS'
        (() => {
            const token = (name) => { const probe = document.createElement('span'); probe.style.color = `var(${name})`; document.body.appendChild(probe); const colour = getComputedStyle(probe).color; probe.remove(); return colour; };
            const item = (label) => getComputedStyle([...document.querySelectorAll('[role="menuitem"]')].find((element) => element.textContent.trim() === label)).color;
            return { approve: item('Approve') === token('--success'), flag: item('Flag') === token('--warning-text'), edit: item('Edit') === token('--primary') };
        })()
    JS);

    expect($colours)->toBe(['approve' => true, 'flag' => true, 'edit' => true]);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
})->with(['light', 'dark']);

it('halts Submit in its before() hook for a zero total: the danger toast shows and the expense stays a draft', function () {
    $expense = Expense::factory()->create(['expense_number' => 'EXP-000777']);

    $page = withoutMotion(visit('/hr/expenses'))
        ->click('[data-slot="table-body"] tr:has-text("EXP-000777") [data-slot="dropdown-menu-trigger"]')
        ->click('[role="menuitem"] >> text=Submit');

    awaitDialogOpen($page)->click('[role="alertdialog"] button >> text=Confirm');

    $page->assertVisible('[data-sonner-toast][data-type="error"]')
        ->assertSee('Cannot submit an expense with no amount')
        ->assertDontSee('submitted for approval')
        ->assertNoJavaScriptErrors();

    expect($expense->fresh()->status)->toBe(ExpenseStatus::Draft);
});

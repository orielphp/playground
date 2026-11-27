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

it('fits the list at 1280 with the row menu in view, drawing Project from 2xl', function () {
    $this->seed([HrSeeder::class, HrProjectsSeeder::class]);
    $geometry = <<<'JS'
        (() => {
            const table = document.querySelector('[data-slot="table-body"]').closest('table');
            const scroller = table.parentElement;
            const menu = document.querySelector('[data-slot="table-body"] [data-slot="dropdown-menu-trigger"]').getBoundingClientRect();
            return {
                overflow: scroller.scrollWidth - scroller.clientWidth,
                menuInView: menu.right <= scroller.getBoundingClientRect().right,
                headers: [...table.querySelectorAll('thead th')].filter((th) => th.offsetWidth > 0).map((th) => th.textContent.trim()).filter(Boolean),
            };
        })()
    JS;

    $page = awaitMounted(visit('/hr/expenses'));
    resizeAndSettle($page, 1280);

    expect($page->script($geometry))->toBe(['overflow' => 0, 'menuInView' => true, 'headers' => ['Expense number', 'Employee', 'Category', 'Status', 'Total amount', 'Submitted at', 'Actions']]);

    resizeAndSettle($page, 1600);

    expect($page->script($geometry)['headers'])->toBe(['Expense number', 'Employee', 'Category', 'Status', 'Total amount', 'Project', 'Submitted at', 'Actions']);
    $page->assertNoAccessibilityIssues()->assertNoJavaScriptErrors();
});

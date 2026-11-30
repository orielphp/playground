<?php

use App\Enums\HR\ExpenseCategory;
use App\Enums\HR\ExpenseStatus;
use App\Models\HR\Employee;
use App\Models\HR\Expense;
use App\Models\HR\ExpenseLine;
use App\Models\HR\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Fields\Repeater;

// The HR expenses resource at the envelope layer: the list with its stats, tabs and summary, the status actions of each status and their guards, the three step create wizard with its live amounts, the edit form and the view page.

beforeEach(function (): void {
    Storage::fake('public');
});

/** @return array<string, mixed> The expenses table's props. */
function hrExpensesTable(string $query = ''): array
{
    return findFirstNodeOfType(shopProps('/hr/expenses'.$query)['envelope']['schema'], 'table')['props'];
}

/** One expense per status, each with one line, submitted a day apart. */
function hrExpensesByStatus(): array
{
    return collect(ExpenseStatus::cases())->mapWithKeys(function (ExpenseStatus $status, int $day): array {
        $expense = Expense::factory()->create(['status' => $status, 'submitted_at' => now()->subDays($day + 1), 'created_at' => now()->subDays($day + 1), 'expense_number' => sprintf('EXP-%06d', $day + 1)]);
        ExpenseLine::factory()->create(['expense_id' => $expense->id, 'quantity' => 1, 'unit_price' => 10 * ($day + 1)]);

        return [$status->value => $expense->refresh()];
    })->all();
}

/** @return array<string, mixed> A valid create or update body. */
function hrExpensePayload(array $overrides = []): array
{
    return [
        'expense_number' => 'EXP-123456',
        'employee_id' => Employee::factory()->create(['name' => 'Grace'])->id,
        'project_id' => Project::factory()->create()->id,
        'category' => 'travel',
        'description' => 'Client visit',
        'currency' => 'USD',
        'total_amount' => '1.00',
        'expenseLines' => [
            ['description' => 'Train', 'quantity' => 4, 'unit_price' => '231.44', 'amount' => '1.00', 'date' => '2026-11-20'],
            ['description' => 'Taxi', 'quantity' => 1, 'unit_price' => '20.00', 'amount' => '20.00', 'date' => '2026-11-21'],
        ],
        ...$overrides,
    ];
}

it('lists the demo\'s columns with the money summed, each row linking to its view page', function () {
    $expenses = hrExpensesByStatus();

    $table = hrExpensesTable();

    expect(array_column($table['columns'], 'key'))->toBe(['expense_number', 'employee.name', 'category', 'status', 'total_amount', 'project.name', 'submitted_at'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => (bool) ($column['toggleable'] ?? false)), 'key'))->toBe(['project.name', 'submitted_at'])
        ->and(array_column(array_filter($table['columns'], fn (array $column): bool => isset($column['visibleFrom'])), 'visibleFrom', 'key'))->toBe([])
        ->and(array_column($table['rows'], 'expense_number'))->toBe(['EXP-000001', 'EXP-000002', 'EXP-000003', 'EXP-000004', 'EXP-000005'])
        ->and(array_column(hrExpensesTable('?sort=submitted_at&direction=asc')['rows'], 'expense_number'))->toBe(['EXP-000005', 'EXP-000004', 'EXP-000003', 'EXP-000002', 'EXP-000001'])
        ->and($table['rows'][0])->toMatchArray(['total_amount' => '$10.00', 'project.name' => null, '_url' => "/hr/expenses/{$expenses['draft']->id}"])
        ->and(collect($table['columns'])->firstWhere('key', 'project.name')['placeholder'])->toBe('No project')
        ->and($table['rows'][0]['status'])->toBe(['value' => 'Draft', 'color' => 'gray', 'icon' => 'pencil'])
        ->and($table['rows'][0]['category'])->toBe(['value' => 'Travel', 'color' => 'info', 'icon' => 'globe'])
        ->and($table['summaries'])->toBe([['heading' => 'Total', 'values' => ['total_amount' => '$150.00']]])
        ->and(hrExpensesTable('?per_page=5')['summaries'])->toHaveCount(1)
        ->and($table['filters'] ?? [])->toBe([]);

    // The demo's created_at order, not Submitted at: the newest record leads though it was submitted longest ago.
    Expense::factory()->create(['submitted_at' => now()->subYear(), 'created_at' => now()->addMinute(), 'expense_number' => 'EXP-000099']);

    expect(hrExpensesTable()['rows'][0]['expense_number'])->toBe('EXP-000099');
});

it('draws the row menu each status draws, Flag on every one, and Delete selected in bulk', function () {
    hrExpensesByStatus();

    $table = hrExpensesTable();
    $hidden = array_combine(array_column($table['rows'], 'expense_number'), array_map(fn (array $row): array => $row['_hiddenActions'] ?? [], $table['rows']));

    expect(hrLabels($table['recordActions'][0]['children']))->toBe(['View', 'Edit', 'Approve', 'Reject', 'Submit', 'Reimburse', 'Flag', 'Delete'])
        ->and($hidden)->toBe([
            'EXP-000001' => ['approve', 'reject', 'reimburse'],
            'EXP-000002' => ['submit', 'reimburse'],
            'EXP-000003' => ['approve', 'reject', 'submit'],
            'EXP-000004' => ['approve', 'reject', 'submit', 'reimburse'],
            'EXP-000005' => ['approve', 'reject', 'submit', 'reimburse'],
        ])
        ->and(array_map(fn (array $action): ?string => $action['props']['color'] ?? null, $table['recordActions'][0]['children']))->toBe(['gray', 'primary', 'success', 'danger', 'info', 'success', 'warning', 'danger'])
        ->and(hrLabels($table['toolbarActions']))->toBe(['Delete selected']);
});

it('tabs the list by status with the demo\'s badge colours, and draws the four stats over the tab', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    $expenses = hrExpensesByStatus();
    $expenses['approved']->update(['approved_at' => now()->subDay()]);

    $stats = fn (string $query): array => collect($query === '' ? shopHeaderWidgets('/hr/expenses') : shopHeaderWidgetsAfterTableVisit('/hr/expenses'.$query))
        ->map(fn (array $stat): array => [$stat['props']['label'], $stat['props']['value'], isset($stat['props']['description']) || isset($stat['props']['chart'])])->all();

    expect(array_map(fn (array $tab): array => [$tab['key'], $tab['label']], hrExpensesTable()['tabs']))->toBe([['', 'All'], ['draft', 'Draft'], ['submitted', 'Submitted'], ['approved', 'Approved'], ['rejected', 'Rejected'], ['reimbursed', 'Reimbursed']])
        ->and($this->getJson('/hr/expenses/_oriel/tab-badges/expenses')->assertOk()->json())->toBe([
            '' => ['label' => '5'],
            'draft' => ['label' => '1', 'color' => 'gray'],
            'submitted' => ['label' => '1', 'color' => 'info'],
            'approved' => ['label' => '1', 'color' => 'success'],
            'rejected' => ['label' => '1', 'color' => 'danger'],
            // Primary is the badge's default colour, so the wire leaves it out.
            'reimbursed' => ['label' => '1'],
        ])
        ->and(array_column(hrExpensesTable('?tab=reimbursed')['rows'], 'expense_number'))->toBe(['EXP-000005'])
        ->and($stats(''))->toBe([
            ['Pending Approval', 1, false],
            ['Approved This Month', 1, false],
            ['Avg Expense', '$30', false],
            ['Total Reimbursed', '$50', false],
        ])
        ->and($stats('?tab=draft')[2][1])->toBe('$10');
});

/** The row action's call route on the list page, where the demo's closure runs. */
function expenseCall(string $action, Expense $expense): string
{
    return "/hr/expenses/_oriel/call/{$action}/{$expense->id}";
}

it('moves an expense along its flow with the demo\'s toasts, refusing a forged request for one in another status', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    $expense = Expense::factory()->create(['expense_number' => 'EXP-000042']);
    ExpenseLine::factory()->create(['expense_id' => $expense->id, 'quantity' => 2, 'unit_price' => 15]);
    $toast = fn (string $title): Closure => fn (array $toasts): bool => end($toasts)['title'] === $title;

    // A status action the row does not draw answers as a missing one.
    $this->post(expenseCall('approve', $expense))->assertNotFound();
    $this->post(expenseCall('submit', $expense))->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Expense EXP-000042 submitted for approval'));
    expect($expense->fresh()->only(['status', 'submitted_at']))->toEqual(['status' => ExpenseStatus::Submitted, 'submitted_at' => now()]);

    $this->post(expenseCall('submit', $expense))->assertNotFound();
    $this->post(expenseCall('reimburse', $expense))->assertNotFound();
    $this->post(expenseCall('approve', $expense))->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Expense approved'));
    expect($expense->fresh()->only(['status', 'approved_at']))->toEqual(['status' => ExpenseStatus::Approved, 'approved_at' => now()]);

    $this->post(expenseCall('reject', $expense), ['rejection_reason' => 'Late'])->assertNotFound();
    $this->post(expenseCall('reimburse', $expense))->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Expense reimbursed'));
    expect($expense->fresh()->status)->toBe(ExpenseStatus::Reimbursed);

    $this->post(expenseCall('flag', $expense))->assertSessionHasErrors('flag_reason');
    $this->post(expenseCall('flag', $expense), ['flag_reason' => 'Duplicate'])->assertRedirect()->assertSessionHas('oriel::notifications', $toast('Expense flagged and returned to draft'));
    expect($expense->fresh()->only(['status', 'notes']))->toEqual(['status' => ExpenseStatus::Draft, 'notes' => 'Duplicate']);
});

it('runs the view page header\'s status actions on that page\'s own call route', function () {
    $expense = Expense::factory()->create(['status' => ExpenseStatus::Submitted]);

    $this->post("/hr/expenses/{$expense->id}/_oriel/call/approve")->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Expense approved');

    expect($expense->fresh()->status)->toBe(ExpenseStatus::Approved);
});

it('rejects a submitted expense with its reason as the notes', function () {
    $expense = Expense::factory()->create(['status' => ExpenseStatus::Submitted]);

    $this->post(expenseCall('reject', $expense))->assertSessionHasErrors('rejection_reason');
    $this->post(expenseCall('reject', $expense), ['rejection_reason' => 'No receipt'])->assertRedirect()
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => end($toasts)['title'] === 'Expense rejected');

    expect($expense->fresh()->only(['status', 'notes']))->toEqual(['status' => ExpenseStatus::Rejected, 'notes' => 'No receipt']);
});

it('halts Submit in before() for an expense with no amount, with the demo\'s danger toast, and leaves it a draft', function () {
    $expense = Expense::factory()->create();

    $this->post(expenseCall('submit', $expense))->assertRedirect()
        ->assertSessionHas(ActionLifecycle::HALTED_FLASH_KEY, true)
        ->assertSessionHas('oriel::notifications', fn (array $toasts): bool => count($toasts) === 1 && $toasts[0]['title'] === 'Cannot submit an expense with no amount' && $toasts[0]['status'] === 'danger');

    expect($expense->fresh()->only(['status', 'submitted_at']))->toEqual(['status' => ExpenseStatus::Draft, 'submitted_at' => null]);
});

it('draws the create wizard as the demo\'s three steps, one default line and the policy notice', function () {
    $wizard = findFirstNodeOfType(shopProps('/hr/expenses/create')['envelope']['schema'], 'wizard');

    expect(array_map(fn (array $step): array => [$step['props']['label'], $step['props']['icon']], $wizard['children']))->toBe([['Details', 'info'], ['Line Items', 'list'], ['Review', 'circle-check']])
        ->and(shopFieldNames($wizard['children'][0]))->toBe(['expense_number', 'employee_id', 'project_id', 'category', 'description'])
        ->and(findFirstNodeOfType($wizard['children'][0], 'text-entry')['props'])->toMatchArray(['label' => 'Policy notice', 'value' => 'Expenses over $500 require manager approval. Expenses over $5,000 require VP approval.'])
        ->and(findFirstNodeNamed($wizard, 'text-input', 'expense_number')['props'])->toMatchArray(['disabled' => true])
        ->and(findFirstNodeNamed($wizard, 'text-input', 'expense_number')['props']['default'])->toMatch('/^EXP-\d{6}$/')
        ->and(shopFieldNames($wizard['children'][1]))->toContain('expenseLines', 'expenseLines.0.description', 'expenseLines.0.quantity', 'expenseLines.0.unit_price', 'expenseLines.0.amount', 'expenseLines.0.date')
        ->and(findFirstNodeNamed($wizard, 'text-input', 'expenseLines.0.quantity')['props']['default'])->toBe('1')
        ->and(findFirstNodeNamed($wizard, 'repeater', 'expenseLines')['props'])->toMatchArray(['addActionLabel' => 'Add to expense lines', 'reorderable' => false])
        ->and(array_column(findFirstNodeNamed($wizard, 'repeater', 'expenseLines')['props']['tableColumns'], 'label'))->toBe(['Description', 'Quantity', 'Unit Price', 'Amount', 'Date'])
        ->and(shopFieldNames($wizard['children'][2]))->toBe(['total_amount', 'currency', 'receipt_path', 'notes'])
        ->and(findFirstNodeNamed($wizard, 'select', 'currency')['props'])->toMatchArray(['disabled' => true, 'default' => 'USD']);
});

it('refuses the details step without an employee, a category or a description, and the lines step without a priced line', function () {
    $details = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'expense_number,employee_id,project_id,category,description'];
    $lines = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'expenseLines,expenseLines.0.description,expenseLines.0.quantity,expenseLines.0.unit_price,expenseLines.0.amount,expenseLines.0.date'];

    $this->withHeaders($details)->postJson('/hr/expenses', ['expense_number' => 'EXP-111111'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['employee_id', 'category', 'description'])
        ->assertJsonMissingValidationErrors(['expenseLines.0.unit_price']);
    $this->withHeaders($details)->postJson('/hr/expenses', hrExpensePayload())->assertNoContent();

    $this->withHeaders($lines)->postJson('/hr/expenses', hrExpensePayload(['expenseLines' => [['description' => 'Train', 'quantity' => 0, 'date' => '2026-11-20']]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['expenseLines.0.quantity', 'expenseLines.0.unit_price']);
    $this->withHeaders($lines)->postJson('/hr/expenses', hrExpensePayload())->assertNoContent();

    expect(Expense::query()->count())->toBe(0);
});

it('recomputes a line\'s amount and the total as a quantity or unit price changes, without saving', function () {
    $schema = $this->postJson('/hr/expenses/create/_oriel/reactive', [
        Page::REACTIVE_KEY => [
            'state' => ['expenseLines' => [['description' => 'Train', 'quantity' => '4', 'unit_price' => '231.44'], ['description' => 'Taxi', 'quantity' => '2', 'unit_price' => '10']]],
            'updated' => 'expenseLines.0.quantity',
            Page::REACTIVE_FORM_KEY => '/hr/expenses',
        ],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    expect(findFirstNodeOfType($schema, 'form')['props']['reactiveWrites'])->toEqualCanonicalizing(['expenseLines.0.amount', 'total_amount'])
        ->and(findFirstNodeNamed($schema, 'text-input', 'expenseLines.0.amount')['props']['default'])->toBe('925.76')
        ->and(findFirstNodeNamed($schema, 'text-input', 'total_amount')['props']['default'])->toBe('945.76')
        ->and(Expense::query()->count())->toBe(0);
});

it('recomputes the total when a line is added or deleted, as the demo\'s repeater hook does', function () {
    $pass = fn (array $lines): array => $this->postJson('/hr/expenses/create/_oriel/reactive', [
        Page::REACTIVE_KEY => ['state' => ['expenseLines' => $lines, 'total_amount' => '945.76'], 'updated' => 'expenseLines', Page::REACTIVE_FORM_KEY => '/hr/expenses'],
    ], ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    $deleted = $pass([['description' => 'Taxi', 'quantity' => '2', 'unit_price' => '10']]);
    $added = $pass([['description' => 'Taxi', 'quantity' => '2', 'unit_price' => '10'], ['description' => '', 'quantity' => '1'], ['description' => 'Hotel', 'unit_price' => '5']]);

    expect(findFirstNodeNamed($deleted, 'repeater', 'expenseLines')['props']['liveItems'] ?? null)->toBeTrue()
        ->and(findFirstNodeNamed($deleted, 'text-input', 'total_amount')['props']['default'])->toBe('20.00')
        ->and(findFirstNodeNamed($added, 'text-input', 'total_amount')['props']['default'])->toBe('25.00');
});

it('creates a draft with its lines, each amount and the total derived on the server whatever the browser sent', function () {
    $this->post('/hr/expenses', hrExpensePayload(['status' => 'approved']))->assertSessionHasNoErrors()->assertRedirect();

    $expense = Expense::query()->sole();

    expect($expense->only(['expense_number', 'status', 'category', 'currency', 'total_amount']))->toEqual(['expense_number' => 'EXP-123456', 'status' => ExpenseStatus::Draft, 'category' => ExpenseCategory::Travel, 'currency' => 'USD', 'total_amount' => '945.76'])
        ->and($expense->expenseLines()->orderBy('id')->pluck('amount')->all())->toBe(['925.76', '20.00']);
});

it('refuses the final create without the details step, however the steps before it were skipped', function () {
    $this->post('/hr/expenses', hrExpensePayload(['employee_id' => null, 'category' => null, 'description' => '']))
        ->assertSessionHasErrors(['employee_id', 'category', 'description']);
    $this->post('/hr/expenses', hrExpensePayload(['expenseLines' => [['description' => '', 'quantity' => 0, 'date' => '2026-11-20']]]))
        ->assertSessionHasErrors(['expenseLines.0.description', 'expenseLines.0.quantity', 'expenseLines.0.unit_price']);

    expect(Expense::query()->count())->toBe(0);
});

it('leaves another expense\'s line alone when an update names its key', function () {
    $other = ExpenseLine::factory()->create(['description' => 'Theirs', 'quantity' => 1, 'unit_price' => 5]);
    $this->post('/hr/expenses', hrExpensePayload());
    $expense = Expense::query()->whereKeyNot($other->expense_id)->sole();

    $this->put("/hr/expenses/{$expense->id}", hrExpensePayload(['employee_id' => $expense->employee_id, 'status' => 'draft', 'expenseLines' => [
        [Repeater::RECORD_KEY => $other->id, 'description' => 'Forged', 'quantity' => 9, 'unit_price' => '9', 'date' => '2026-11-20'],
    ]]));

    expect($other->fresh()->only(['expense_id', 'description', 'amount']))->toEqual(['expense_id' => $other->expense_id, 'description' => 'Theirs', 'amount' => '5.00'])
        ->and($other->expense->fresh()->total_amount)->toBe('5.00');
});

it('refuses a taken expense number and a currency other than USD', function () {
    Expense::factory()->create(['expense_number' => 'EXP-123456']);

    $this->post('/hr/expenses', hrExpensePayload())->assertSessionHasErrors('expense_number');
    $this->post('/hr/expenses', hrExpensePayload(['expense_number' => 'EXP-654321', 'currency' => 'EUR']))->assertSessionHasErrors('currency');

    expect(Expense::query()->count())->toBe(1);
});

it('draws the edit form in the demo\'s three sections with the status buttons, and recomputes the total as a line is edited or removed', function () {
    $this->post('/hr/expenses', hrExpensePayload());
    $expense = Expense::query()->sole();
    [$train, $taxi] = $expense->expenseLines()->orderBy('id')->get();

    $schema = shopProps("/hr/expenses/{$expense->id}/edit")['envelope']['schema'];

    expect(array_map(fn (array $section): ?string => $section['props']['heading'] ?? null, array_values(array_filter(findFirstNodeOfType($schema, 'form')['children'], fn (array $node): bool => $node['type'] === 'section'))))->toBe(['Details', 'Line Items', 'Summary'])
        ->and(shopFieldNames($schema))->toContain('status', 'expenseLines', 'total_amount', 'receipt_path')
        ->and(array_column(findFirstNodeNamed($schema, 'toggle-buttons', 'status')['props']['options'], 'label'))->toBe(['Draft', 'Submitted', 'Approved', 'Rejected', 'Reimbursed'])
        ->and(hrLabels(shopHeaderActions("/hr/expenses/{$expense->id}/edit")))->toBe(['View', 'Delete']);

    $this->put("/hr/expenses/{$expense->id}", hrExpensePayload(['employee_id' => $expense->employee_id, 'status' => 'submitted', 'expenseLines' => [
        [Repeater::RECORD_KEY => $train->id, 'description' => 'Train', 'quantity' => 1, 'unit_price' => '231.44', 'amount' => '0', 'date' => '2026-11-20'],
    ]]))->assertSessionHasNoErrors();

    expect($expense->fresh()->only(['status', 'total_amount']))->toEqual(['status' => ExpenseStatus::Submitted, 'total_amount' => '231.44'])
        ->and(ExpenseLine::query()->whereKey($taxi->id)->exists())->toBeFalse();
});

it('stores an uploaded receipt on save and keeps it on the next save', function () {
    $token = $this->post('/hr/expenses/receipts', ['field' => 'receipt_path', 'file' => UploadedFile::fake()->create('receipt.pdf', 10, 'application/pdf')])->assertOk()->json('value');

    $this->post('/hr/expenses', hrExpensePayload(['receipt_path' => $token]))->assertSessionHasNoErrors();
    $expense = Expense::query()->sole();

    expect($expense->receipt_path)->toStartWith('expense-receipts/');
    Storage::disk('public')->assertExists($expense->receipt_path);
});

it('shows the expense in the demo\'s two sections with its line items, and the header actions its status draws', function () {
    $expenses = hrExpensesByStatus();
    $draft = $expenses['draft'];
    $draft->expenseLines()->sole()->update(['description' => 'Hotel', 'quantity' => 3, 'unit_price' => 100]);

    $schema = shopProps("/hr/expenses/{$draft->id}")['envelope']['schema'];
    $json = json_encode($schema, JSON_UNESCAPED_SLASHES);
    $header = fn (ExpenseStatus $status): array => hrLabels(shopHeaderActions("/hr/expenses/{$expenses[$status->value]->id}"));

    expect($schema['children'][0]['children'][0]['props']['content'])->toBe('View EXP-000001')
        ->and(array_map(fn (array $section): string => $section['props']['heading'], findFirstNodeOfType($schema, 'infolist')['children']))->toBe(['Expense Details', 'Line Items'])
        ->and($json)->toContain('Hotel')->toContain('$300.00')->toContain('$100.00')->toContain('Not approved')->toContain('No project')->toContain('No notes')
        ->and(array_column(findFirstNodeOfType($schema, 'repeatable-entry')['props']['tableColumns'], 'label'))->toBe(['Description', 'Quantity', 'Unit Price', 'Amount', 'Date'])
        ->and($header(ExpenseStatus::Draft))->toBe(['Submit', 'Flag', 'Edit'])
        ->and($header(ExpenseStatus::Submitted))->toBe(['Approve', 'Reject', 'Flag', 'Edit'])
        ->and($header(ExpenseStatus::Approved))->toBe(['Reimburse', 'Flag', 'Edit'])
        ->and($header(ExpenseStatus::Reimbursed))->toBe(['Flag', 'Edit']);
});

it('deletes a selection of expenses with their lines', function () {
    $expenses = hrExpensesByStatus();

    $this->post('/hr/expenses/_oriel/call/deleteBulk?bulk=1', ['mode' => 'explicit', 'records' => [(string) $expenses['draft']->id, (string) $expenses['rejected']->id]])->assertRedirect();

    expect(Expense::query()->orderBy('id')->pluck('expense_number')->all())->toBe(['EXP-000002', 'EXP-000003', 'EXP-000005'])
        ->and(ExpenseLine::query()->count())->toBe(3);
});

it('finds an expense by its number in global search, linking to its view page', function () {
    $expense = Expense::factory()->create(['expense_number' => 'EXP-890517']);

    $results = collect($this->getJson('/oriel/search?search=890517')->assertOk()->json('groups'))->keyBy('label')['Expenses']['results'];

    expect($results)->toHaveCount(1)
        ->and($results[0])->toMatchArray(['title' => 'EXP-890517', 'url' => "/hr/expenses/{$expense->id}"])
        ->and($results[0]['details'] ?? [])->toBe([]);
});

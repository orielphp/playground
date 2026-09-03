<?php

declare(strict_types=1);

/**
 * THE VALIDATION-COMPOSITION CHECKPOINT MEASUREMENT (seventh election item 4),
 * in the ADR-0048 D1 spike's mould: run BEFORE the checkpoint so the two forks it
 * puts to the maintainer carry measured prices rather than estimates.
 *
 * Five timings per form, each the honest number for one question:
 *
 * (W) the WILDCARD rules walk: every named field once, an item template once
 *     under its `*` name (`lines.*.hours`). Zero state needed. This is what fork
 *     (b) or a wildcard-keyed (c) pays on every rules() call.
 * (X) the CONCRETE expansion: the item schema cloned and bound once PER ROW of
 *     the submitted payload (`lines.0.hours`, `lines.1.hours`, ...), which is
 *     exactly what serialization already does per row. Fork 2's "expansion pass".
 * (E) the SHIPPED SEAM, since ADR-0073: `Form::getValidationRules($request)`,
 *     which pushes the posted body as the form's state, walks every component,
 *     evaluates each visible()/hidden() condition with `$get` in hand, and
 *     returns the rules — an `exclude` for every field the SERVER computes as
 *     hidden. This row used to be a reflection walk standing in for a seam that
 *     did not exist; it now measures the real one, so the number is the price the
 *     application actually pays per rules() call.
 * (F) the FULL re-evaluation: (E)'s state work plus serializing the whole form,
 *     which is the ADR-0048 number this is compared against.
 * (V) Laravel validating the same payload against the application's FormRequest
 *     rules: the denominator, the cost the submit already pays. Since ADR-0073
 *     those rules are the COMPOSED ones, so (V) now also carries the per-row
 *     `Rule::forEach` compilation Laravel does at validator construction, which
 *     is why it is larger than the pre-composition figure recorded in the ADR.
 *
 * Reflection still reaches the item owners' private `itemFor` for rows (W) and
 * (X), which are hand-rolled approximations kept for comparison. Numbers go to
 * STDERR; the assertions pin only the directions the record's reasoning depends
 * on.
 */

use App\Http\Requests\ReactiveAccountRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Pages\OrielReactivePage;
use App\Resources\ProjectResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Support\FormState;

function spikeCall(object $target, string $method, mixed ...$args): mixed
{
    $ref = new ReflectionMethod($target, $method);

    return $ref->invoke($target, ...$args);
}

function spikeProp(Component $component, string $prop): mixed
{
    return spikeCall($component, 'propValue', $prop);
}

/** @return list<Field> */
function spikeFields(Component $root): array
{
    return array_values(array_filter($root->subtreeComponents(), static fn (Component $c): bool => $c instanceof Field));
}

/**
 * (W) One rule set per named field, v5's required/nullable shape, item templates
 * under their wildcard name.
 *
 * @return array<string, list<string>>
 */
function spikeWildcardRules(Form $form): array
{
    $rules = [];

    foreach ($form->seedComponents() as $component) {
        if (! $component instanceof Field) {
            continue;
        }

        $name = spikeProp($component, 'name');

        if (! is_string($name) || $name === '') {
            continue;
        }

        $rules[$name] = spikeProp($component, 'required') === true ? ['required'] : ['nullable'];

        if ($component instanceof OwnsSubtreeState) {
            $template = spikeCall($component, 'itemFor', '*', []);

            foreach (spikeFields($template) as $child) {
                $childName = spikeProp($child, 'name');

                if (is_string($childName)) {
                    $rules[$childName] = spikeProp($child, 'required') === true ? ['required'] : ['nullable'];
                }
            }
        }
    }

    return $rules;
}

/**
 * (X) The concrete expansion: one clone+bind per submitted row.
 *
 * @param  array<string, mixed>  $payload
 * @return array<string, list<string>>
 */
function spikeConcreteRules(Form $form, array $payload): array
{
    $rules = [];

    foreach ($form->seedComponents() as $component) {
        if (! $component instanceof Field) {
            continue;
        }

        $name = spikeProp($component, 'name');

        if (! is_string($name) || $name === '') {
            continue;
        }

        $rules[$name] = spikeProp($component, 'required') === true ? ['required'] : ['nullable'];

        if ($component instanceof OwnsSubtreeState) {
            $rows = $payload[$name] ?? [];

            foreach (is_array($rows) ? $rows : [] as $index => $row) {
                $item = spikeCall($component, 'itemFor', (string) $index, is_array($row) ? $row : []);

                foreach (spikeFields($item) as $child) {
                    $childName = spikeProp($child, 'name');

                    if (is_string($childName)) {
                        $rules[$childName] = spikeProp($child, 'required') === true ? ['required'] : ['nullable'];
                    }
                }
            }
        }
    }

    return $rules;
}

/**
 * (E) The shipped seam. The posted body goes in as the request, and the rules come
 * back with an `exclude` on every key the SERVER decided was hidden — per row for
 * an item field, through the wildcard the validator expands.
 *
 * @return array<string, mixed>
 */
function spikeComposedRules(Form $form, Request $request): array
{
    return $form->getValidationRules($request);
}

/**
 * The keys the pass excluded, expanded to the CONCRETE names Laravel reports
 * against. Read from a validator rather than from the returned map because the
 * item keys are wildcard-keyed (`lines.*` is one `Rule::forEach`) and only become
 * `lines.1.hours` when the validator compiles them against the submitted rows.
 *
 * @param  array<string, mixed>  $payload
 * @return array{hidden: list<string>, keys: int}
 */
function spikeExcludedKeys(Form $form, Request $request, array $payload): array
{
    $rules = $form->getValidationRules($request);
    $exploded = Validator::make($payload, $rules)->getRules();

    $hidden = [];

    foreach ($exploded as $key => $list) {
        foreach (is_array($list) ? $list : [$list] as $rule) {
            if (is_string($rule) && strtolower($rule) === 'exclude') {
                $hidden[] = $key;

                break;
            }
        }
    }

    return ['hidden' => $hidden, 'keys' => count($exploded)];
}

/**
 * @param  Closure(): mixed  $work
 * @return array{median_us: float, p95_us: float}
 */
function spikeTime(Closure $work, int $iterations = 60): array
{
    for ($i = 0; $i < 5; $i++) {
        $work();
    }

    $samples = [];

    for ($i = 0; $i < $iterations; $i++) {
        $started = hrtime(true);
        $work();
        $samples[] = (hrtime(true) - $started) / 1_000;
    }

    sort($samples);

    return [
        'median_us' => $samples[intdiv(count($samples), 2)],
        'p95_us' => $samples[(int) floor(count($samples) * 0.95) - 1],
    ];
}

function spikeReactiveForm(): Form
{
    // The page's own factory since ADR-0073, which is also what the FormRequest
    // calls: no reflection, and no risk of pricing a form the app does not use.
    return OrielReactivePage::accountForm();
}

function spikeProjectForm(): Form
{
    return ProjectResource::prepareForm(ProjectResource::form(Form::make('/spike')));
}

/** @return array<string, mixed> */
function spikeReactivePayload(int $rows): array
{
    $lines = [];

    for ($i = 0; $i < $rows; $i++) {
        $lines[] = ['description' => "Line {$i}", 'kind' => $i % 2 === 0 ? 'hours' : 'fixed', 'hours' => '8', 'rate' => '150'];
    }

    return [
        'type' => 'company',
        'company_name' => 'Ada Computing Ltd',
        'vat_number' => 'GB123',
        'billing_period' => 'annual',
        'country' => 'gb',
        'currency' => 'GBP',
        'lines' => $lines,
    ];
}

/** @return array<string, mixed> */
function spikeProjectPayload(): array
{
    $checklist = [];
    for ($i = 0; $i < 6; $i++) {
        $checklist[] = ['label' => "Step {$i}", 'state' => 'Todo', 'meta' => ['owner' => 'ada']];
    }
    $budget = [];
    for ($i = 0; $i < 8; $i++) {
        $budget[] = ['item' => "Item {$i}", 'kind' => 'material', 'amount' => '10'];
    }
    $content = [];
    for ($i = 0; $i < 6; $i++) {
        $content[] = match ($i % 3) {
            0 => ['type' => 'heading', 'data' => ['text' => 'H', 'level' => '2']],
            1 => ['type' => 'paragraph', 'data' => ['body' => 'Body']],
            default => ['type' => 'quote', 'data' => ['quote' => 'Q', 'sources' => []]],
        };
    }

    return [
        'name' => 'Apollo', 'status' => 'planned', 'due_date' => null, 'description' => 'd', 'body' => '<p>b</p>',
        'tags' => ['a', 'b'], 'owner_id' => null, 'reviewer_id' => null, 'stack' => ['laravel'],
        'brief_path' => null, 'attachments' => [],
        'checklist_items' => $checklist,
        'attendee_emails' => ['a@x.io', 'b@x.io', 'c@x.io', 'd@x.io', 'e@x.io'],
        'budget_lines' => $budget,
        'content' => $content,
    ];
}

it('measures the validation-composition checkpoint prices', function () {
    try {
        $lines = [];
        $report = function (string $label, array $t, string $extra = '') use (&$lines): void {
            $lines[] = sprintf('  %-52s median %8.1f us   p95 %8.1f us %s', $label, $t['median_us'], $t['p95_us'], $extra);
        };

        // ---- the reactive form (conditions + a repeater with a per-row condition)
        foreach ([2, 6, 50] as $rows) {
            $payload = spikeReactivePayload($rows);
            $lines[] = sprintf('[reactive form, %d rows]', $rows);

            $build = spikeTime(static fn () => spikeReactiveForm());
            $report('build the form (subtracted from nothing; context)', $build);

            try {
                spikeWildcardRules(spikeReactiveForm());
            } catch (Throwable $e) {
                fwrite(STDERR, "\nTRACE: ".$e->getMessage()."\n".$e->getTraceAsString()."\n");
                throw $e;
            }
            $w = spikeTime(static fn () => spikeWildcardRules(spikeReactiveForm()));
            $report('(W) wildcard rules walk, incl. build', $w, sprintf('keys=%d', count(spikeWildcardRules(spikeReactiveForm()))));

            $x = spikeTime(static fn () => spikeConcreteRules(spikeReactiveForm(), $payload));
            $report('(X) concrete expansion, incl. build', $x, sprintf('keys=%d', count(spikeConcreteRules(spikeReactiveForm(), $payload))));

            // The request is built once, outside the timing: what is being priced is
            // the composition pass, not Symfony's request construction.
            $request = ReactiveAccountRequest::create('/spike', 'POST', $payload);
            $e = spikeTime(static fn () => spikeComposedRules(spikeReactiveForm(), $request));
            $ex = spikeExcludedKeys(spikeReactiveForm(), $request, $payload);
            $report('(E) composed rules (SHIPPED seam), incl. build', $e, sprintf('rule keys=%d hidden=%s', $ex['keys'], implode(',', $ex['hidden'])));

            $f = spikeTime(static fn () => spikeReactiveForm()->reactive('/spike/_oriel/reactive')->state(FormState::make($payload))->toNode());
            $report('(F) full re-evaluation + serialize, incl. build', $f);

            $rules = $request->rules();
            $v = spikeTime(static fn () => Validator::make($payload, $rules)->passes());
            $report('(V) Laravel validate, composed FormRequest rules', $v, sprintf('rules=%d', count($rules)));

            // The exclusion pass must find exactly the individual branch and the
            // fixed-price rows' hours hidden, or it is not measuring the thing.
            expect($ex['hidden'])->toContain('full_name')
                ->and($ex['hidden'])->not->toContain('company_name')
                // Rows past the repeater's maxItems(6) compile to nothing (ADR-0073 D3:
                // the owner's own max: rule reports the flood), so at 50 posted rows only
                // rows 1, 3 and 5 can be hidden.
                ->and(array_filter($ex['hidden'], static fn (string $k): bool => str_starts_with($k, 'lines.')))->toHaveCount(intdiv(min($rows, 6), 2));
        }

        // ---- the largest form (ProjectResource, no conditions, three repeaters + a builder)
        $payload = spikeProjectPayload();
        $lines[] = '[largest form: ProjectResource, 6+5+8 rows + 6 blocks]';

        $build = spikeTime(static fn () => spikeProjectForm());
        $report('build the form (context)', $build);

        $w = spikeTime(static fn () => spikeWildcardRules(spikeProjectForm()));
        $report('(W) wildcard rules walk, incl. build', $w, sprintf('keys=%d', count(spikeWildcardRules(spikeProjectForm()))));

        $x = spikeTime(static fn () => spikeConcreteRules(spikeProjectForm(), $payload));
        $report('(X) concrete expansion, incl. build', $x, sprintf('keys=%d', count(spikeConcreteRules(spikeProjectForm(), $payload))));

        $projectRequest = StoreProjectRequest::create('/spike', 'POST', $payload);
        $e = spikeTime(static fn () => spikeComposedRules(spikeProjectForm(), $projectRequest));
        $ex = spikeExcludedKeys(spikeProjectForm(), $projectRequest, $payload);
        $report('(E) composed rules (SHIPPED seam), incl. build', $e, sprintf('rule keys=%d hidden=%d', $ex['keys'], count($ex['hidden'])));

        $rules = $projectRequest->rules();
        $v = spikeTime(static fn () => Validator::make($payload, $rules)->passes());
        $report('(V) Laravel validate, composed FormRequest rules', $v, sprintf('rules=%d', count($rules)));

        fwrite(STDERR, "\n[VALIDATION COMPOSITION CHECKPOINT MEASUREMENT] php ".PHP_VERSION."\n".implode("\n", $lines)."\n");

        expect($ex['hidden'])->toBe([]);
    } catch (Throwable $e) {
        fwrite(STDERR, "\nTRACE: ".$e->getMessage()."\n".$e->getTraceAsString()."\n");
        throw $e;
    }
});

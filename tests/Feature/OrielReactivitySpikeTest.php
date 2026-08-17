<?php

declare(strict_types=1);

/**
 * THE ADR-0048 D1 MEASUREMENT, kept in the ADR-0039 R6 mould.
 *
 * It began as a spike run BEFORE the checkpoint, so the mechanism was elected on
 * evidence rather than adjectives, and it stays because the numbers are only
 * trustworthy while the way they were reached is still runnable. It asserts a
 * DIRECTION rather than a number, for ADR-0039's reason: a number would pin the
 * demo's seed data rather than the mechanism. The figures themselves are reported
 * in the ADR.
 *
 * What is measured, and why each number is the honest one for the question:
 *
 * (A) One schema re-evaluation = one `only: ['envelope']` Inertia partial on the
 *     largest form the playground has (the ProjectResource edit page: 10 top
 *     level fields plus a Repeater and a Builder). That request is EXACTLY the
 *     work a state round trip would do, because rebuilding the form subtree with
 *     state in hand is rebuilding the form. Queries and response bytes use the
 *     ADR-0039 R6 idiom verbatim (one DB::listen for the whole test, reset per
 *     measurement; bytes are strlen of the real response body, not json_encode
 *     of an in-memory structure).
 *
 * (B) The initial-envelope delta = the serialized size of a condition object
 *     carried as a prop, times the number of conditions a form would carry.
 *     Zero requests per keystroke is a property of the design rather than a
 *     measurement, so what is measured here is the only cost B actually has.
 *
 * The request payload for (A) is the form's own state. It is measured off the
 * envelope's real field defaults rather than invented, so it is the size of the
 * state THIS form would post rather than a guess at a typical one.
 */

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

it('measures the ADR-0048 D1 candidates', function () {
    $project = Project::factory()->create(['name' => 'Apollo']);
    Task::factory()->count(3)->create(['project_id' => $project->id]);

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $measure = function (string $only) use ($project, &$queries): array {
        $queries = 0;
        $started = hrtime(true);

        $response = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
            'X-Inertia-Partial-Data' => $only,
            'X-Inertia-Partial-Component' => config('oriel.inertia.page_component'),
        ])->getJson("/oriel-projects/{$project->id}/edit")->assertOk();

        return [
            'queries' => $queries,
            'bytes' => strlen($response->getContent()),
            'ms' => (hrtime(true) - $started) / 1_000_000,
            'body' => $response->json(),
        ];
    };

    // Warm the caches (route, view, config) so the first-request penalty is not
    // reported as the steady-state cost of a reactive interaction.
    $measure('envelope');

    $envelopeOnly = $measure('envelope');
    $full = $measure('envelope,regions.tasks,regions.collaborators,regions.labels');

    // The form's own state, read off the envelope rather than invented: every
    // field node's name mapped to its serialized default. That map is what the
    // renderer seeds `useForm` with, so its JSON size is the size of the payload
    // a state round trip posts.
    $state = [];

    $collect = function (array $node) use (&$collect, &$state): void {
        $name = $node['props']['name'] ?? null;

        if (is_string($name)) {
            $state[$name] = $node['props']['default'] ?? null;
        }

        foreach ($node['children'] ?? [] as $child) {
            $collect($child);
        }

        foreach ($node['slots'] ?? [] as $slot) {
            foreach ($slot as $child) {
                $collect($child);
            }
        }
    };

    $collect($envelopeOnly['body']['props']['envelope']['schema']);

    $stateBytes = strlen((string) json_encode($state));

    // (B) A condition object as it would serialize. The vocabulary is the
    // candidate's own: one field path, one operator, one value.
    $condition = ['visibleWhen' => ['field' => 'status', 'operator' => 'equals', 'value' => 'active']];
    $conditionBytes = strlen((string) json_encode($condition));

    fwrite(STDERR, sprintf(
        "\n[ADR-0048 D1 MEASUREMENT] largest form = ProjectResource edit, %d state keys"
        ."\n  (A) re-evaluation, only=[envelope]      : %d queries, %d response bytes, %.1f ms"
        ."\n  (A) full visit, envelope + 3 regions    : %d queries, %d response bytes, %.1f ms"
        ."\n  (A) request payload = form state as JSON : %d bytes"
        ."\n  (A) round trip total on the wire        : %d bytes"
        ."\n  (B) one condition object as a prop      : %d bytes; %d conditions = %d bytes, 0 requests"
        ."\n",
        count($state),
        $envelopeOnly['queries'], $envelopeOnly['bytes'], $envelopeOnly['ms'],
        $full['queries'], $full['bytes'], $full['ms'],
        $stateBytes,
        $stateBytes + $envelopeOnly['bytes'],
        $conditionBytes, 4, $conditionBytes * 4,
    ));

    // Every region this measurement ASKS for has to come back, or the "full
    // visit" it compares against is not the full visit. Found 2026-08-17 by the
    // depth-coverage sweep: this test requested `regions.project-labels` while
    // ProjectLabelsRelationManager::getQueryStringIdentifier() returns `labels`,
    // so Inertia filtered the key out and the labels region was never resolved.
    // The cheaper-than assertions below still passed, because two regions is
    // already more than none — which is exactly how a measurement understates
    // its own subject and stays green. Assert the keys resolve, not just that
    // one number is smaller than another.
    foreach (['tasks', 'collaborators', 'labels'] as $region) {
        expect($full['body']['props']['regions'] ?? [])->toHaveKey($region);
    }

    // The claim the election rested on: a re-evaluation is strictly cheaper than the
    // full visit it replaces, in both queries and bytes. If that ever reverses, the
    // mechanism's justification has moved and this fails rather than going quiet.
    expect($envelopeOnly['queries'])->toBeLessThan($full['queries'])
        ->and($envelopeOnly['bytes'])->toBeLessThan($full['bytes'])
        // And the payload it posts is smaller than the schema it gets back, which is
        // what makes the round trip a read rather than an upload.
        ->and($stateBytes)->toBeLessThan($envelopeOnly['bytes'])
        ->and(count($state))->toBeGreaterThan(5);
});

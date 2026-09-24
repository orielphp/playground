<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Project;
use App\Pages\OrielDeferredFormPage;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;

// ADR-0103 at the request, on the real demo page: a layout deferred inside a
// page form. What the renderer does before the section arrives (it holds the
// submit) is the browser suite's; this pins what each response carries and
// what the server does with a submit that arrives without the section.

function seedDeferredFormDemo(): Project
{
    return Project::factory()->create(['name' => 'Wire protocol v2', 'status' => 'active', 'budget' => 120000]);
}

/**
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function deferredFormHeaders(array $headers = []): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request()),
        ...$headers,
    ];
}

/**
 * @return array<string, string>
 */
function deferredFormPartial(string $loaded): array
{
    return [
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => (string) config('oriel.inertia.page_component'),
        Page::LOADED_HEADER => $loaded,
    ];
}

/**
 * @return array<string, mixed>
 */
function deferredFormNode(TestResponse $response): array
{
    return $response->assertOk()->json('props.envelope.schema.children.2');
}

/**
 * The texts and field names a form node renders, in document order.
 *
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function deferredFormContents(array $node): array
{
    $found = [];

    foreach ($node['children'] ?? [] as $child) {
        $found[] = $child['props']['name'] ?? $child['props']['content'] ?? $child['type'];

        foreach (deferredFormContents($child) as $inner) {
            $found[] = $inner;
        }
    }

    return $found;
}

it('withholds the budget section on the first response, while the note reading the budget shows', function (): void {
    seedDeferredFormDemo();

    $form = deferredFormNode($this->withHeaders(deferredFormHeaders())->getJson('/oriel-form-deferral'));
    $section = $form['children'][3];

    expect($section['key'])->toBe(OrielDeferredFormPage::BUDGET_SECTION_KEY)
        ->and($section['props']['withheld'])->toBe('visible')
        ->and($section)->not->toHaveKey('children')
        ->and(deferredFormContents($form))->toBe(['name', 'status', 'Budgets above 100,000 need a second approver.', 'section']);
});

it('builds the arriving section against the posted status when the follow-up is the form\'s re-evaluation', function (): void {
    seedDeferredFormDemo();

    $form = deferredFormNode($this->withHeaders(deferredFormHeaders(deferredFormPartial(OrielDeferredFormPage::BUDGET_SECTION_KEY)))
        ->postJson('/oriel-form-deferral/'.Page::REACTIVE_SEGMENT, [
            Page::REACTIVE_KEY => ['state' => ['name' => 'Wire protocol v2', 'status' => 'done'], 'updated' => null, Page::REACTIVE_FORM_KEY => '/oriel-form-deferral'],
        ]));

    expect(deferredFormContents($form))->toContain('budget', 'A finished project keeps its budget for the record.')
        // Not yet sent, the budget still reads as the record's.
        ->and(deferredFormContents($form))->toContain('Budgets above 100,000 need a second approver.');
});

it('refuses a submit that arrives without the budget, however it was sent', function (): void {
    $project = seedDeferredFormDemo();

    $this->put('/oriel-form-deferral', ['name' => 'Renamed', 'status' => 'active'])
        ->assertRedirect('/oriel-form-deferral')
        ->assertSessionHasErrors(['budget']);

    expect($project->fresh()->name)->toBe('Wire protocol v2');
});

it('saves a submit that carries the budget', function (): void {
    // The positive control for the refusal above.
    $project = seedDeferredFormDemo();

    $this->put('/oriel-form-deferral', ['name' => 'Renamed', 'status' => 'done', 'budget' => '95000'])
        ->assertRedirect('/oriel-form-deferral')
        ->assertSessionHasNoErrors();

    expect($project->fresh()->only(['name', 'status', 'budget']))->toEqual(['name' => 'Renamed', 'status' => 'done', 'budget' => 95000]);
});

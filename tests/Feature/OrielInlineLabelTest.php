<?php

use App\Http\Requests\InlineLabelRequest;
use App\Pages\OrielInlineLabelPage;
use Inertia\Testing\AssertableInertia;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

// The inlineLabel() cascade at the server: the section declares it once and the page's fields and
// entries carry the resolved prop, bar those that opted out. The repeater is never sent it: it keeps its label above.

/** @return array<string, array<string, mixed>> every leaf node's props, keyed by label */
function inlineLabelLeaves(array $tree): array
{
    $found = [];
    $walk = function (array $node) use (&$walk, &$found): void {
        if (isset($node['props']['label'])) {
            $found[$node['props']['label']] = $node['props'];
        }

        foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
            $walk($child);
        }
    };
    $walk($tree);

    return $found;
}

it('resolves the section cascade onto each field and entry, and leaves the opt outs bare', function () {
    $this->get(route('oriel-inline-label'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('OrielPage')
            ->where('envelope.schema', function ($schema) {
                $leaves = inlineLabelLeaves(json_decode(json_encode($schema), associative: true));

                foreach (['Full name', 'Topic', 'Newsletter', 'I accept the terms', 'Short biography', 'Name', 'Interests', 'Steps'] as $inherited) {
                    expect($leaves[$inherited]['inlineLabel'] ?? null)->toBeTrue($inherited);
                }

                foreach (['Email address', 'Role', 'Steps stacked', 'Addresses'] as $optedOut) {
                    expect($leaves)->toHaveKey($optedOut)
                        ->and($leaves[$optedOut])->not->toHaveKey('inlineLabel');
                }

                return true;
            }),
        );
});

it('refuses an empty submission with an error on the field, the demo endpoint storing nothing', function () {
    $this->from(route('oriel-inline-label'))
        ->post(route('oriel-inline-label.store'), [])
        ->assertRedirect(route('oriel-inline-label'))
        ->assertSessionHasErrors(['name', 'email']);
});

it('sends the rules the request refuses on, from the page\'s own fields', function () {
    $this->get(route('oriel-inline-label'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('envelope.schema', function ($schema) {
                $leaves = inlineLabelLeaves(json_decode(json_encode($schema), associative: true));

                expect($leaves['Full name']['maxLength'] ?? null)->toBe(80)
                    ->and($leaves['Email address']['required'] ?? null)->toBeTrue()
                    ->and($leaves['Email address']['inputType'] ?? null)->toBe('email');

                return true;
            }),
        );
});

it('composes the request from the page\'s fields, so a rule changed on the field changes what it refuses', function () {
    $name = ['name' => 'Ada', 'email' => 'ada@example.com'];

    $this->postJson(route('oriel-inline-label.store'), [...$name, 'name' => str_repeat('a', 81)])
        ->assertStatus(422)->assertJsonValidationErrors(['name']);
    $this->postJson(route('oriel-inline-label.store'), [...$name, 'email' => 'not an email'])
        ->assertStatus(422)->assertJsonValidationErrors(['email']);
    $this->postJson(route('oriel-inline-label.store'), $name)->assertRedirect();

    $rules = InlineLabelRequest::create('/', 'POST')->rules();
    $form = OrielInlineLabelPage::form();
    $form->walk(fn ($component) => $component instanceof TextInput ? $component->maxLength(10) : null);
    $narrowed = (new class extends InlineLabelRequest
    {
        public static Form $narrowedForm;

        protected function schema(): Form
        {
            return self::$narrowedForm;
        }
    });
    $narrowed::$narrowedForm = $form;

    expect($rules['name'])->toContain('max:80')
        ->and($narrowed::create('/', 'POST')->rules()['name'])->toContain('max:10')->not->toContain('max:80');
});

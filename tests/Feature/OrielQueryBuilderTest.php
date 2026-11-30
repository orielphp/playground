<?php

use Database\Seeders\QueryBuilderSeeder;

/**
 * The query builder's refusal over HTTP: a tree the page never declared, or a related key no
 * record carries, is answered 422 with no row in the body, never a silently unfiltered table.
 */
function qbCrafted(array $rule): string
{
    return '/oriel-query-builder?'.http_build_query(['qb' => ['filter' => ['queryBuilder' => ['rules' => [$rule]]]]]);
}

beforeEach(function (): void {
    (new QueryBuilderSeeder)->run();
    // The debug error page quotes this file's source, row names included, in its stack frames.
    config(['app.debug' => false]);
});

it('draws the seeded rows when nothing is refused, the control for the two below', function (): void {
    $this->get('/oriel-query-builder')->assertOk()->assertSee('API gateway')->assertSee('Renderer audit trail');
});

it('refuses a constraint the page never declared with a 422 that draws no row', function (): void {
    $response = $this->get(qbCrafted(['type' => 'password_hash', 'operator' => 'contains', 'settings' => ['text' => 'a']]))->assertStatus(422);

    expect($response->getContent())->not->toContain('API gateway')->not->toContain('Renderer audit trail');
});

it('refuses a crafted related key with a 422, leaking no row from the response body', function (): void {
    $response = $this->get(qbCrafted(['type' => 'tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => [999999]]]))->assertStatus(422);

    expect($response->getContent())->not->toContain('API gateway')->not->toContain('Renderer audit trail');
});

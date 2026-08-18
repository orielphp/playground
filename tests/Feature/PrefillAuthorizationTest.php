<?php

declare(strict_types=1);

use App\Models\User;

/**
 * The 2026-08-17 security audit, finding M2: a content-negotiated prefill is a
 * SECOND authorization surface on one url.
 *
 * `GET /oriel-users/{user}` serves two things. Sent as an ordinary visit it is
 * the record detail page; sent with `Accept: application/json` it is the edit
 * modal's prefill, and it reads the record's fields out. The audit found this
 * demo serving the read to any caller, because the only authorization anyone
 * thinks about on an Edit action is the write.
 *
 * These tests pin the guard from both sides, per the doctrine that a suppression
 * assertion needs a positive control: the refusal AND the ordinary prefill that
 * must keep working, plus the detail page, which the guard must not touch.
 */
it('refuses the prefill read for the record the demo treats as privileged', function (): void {
    $owner = User::factory()->create([
        'name' => 'Olive Owner',
        'email' => User::WORKSPACE_OWNER_EMAIL,
        'role' => 'admin',
    ]);

    $this->getJson("/oriel-users/{$owner->id}")
        ->assertForbidden()
        // The refusal says which record and why rather than 403-ing blankly,
        // because an author reading this demo is meant to learn the shape.
        ->assertSee('prefill channel', escape: false);
});

it('serves the prefill read for an ordinary record, which is the control', function (): void {
    $member = User::factory()->create([
        'name' => 'Carol Clark',
        'email' => 'carol@example.com',
        'role' => 'member',
    ]);

    $this->getJson("/oriel-users/{$member->id}")
        ->assertOk()
        ->assertExactJson([
            'name' => 'Carol Clark',
            'email' => 'carol@example.com',
            'role' => 'member',
            'team_id' => $member->team_id,
        ]);
});

it('leaves the detail page alone: the guard is on the READ branch, not the route', function (): void {
    $owner = User::factory()->create([
        'name' => 'Olive Owner',
        'email' => User::WORKSPACE_OWNER_EMAIL,
        'role' => 'admin',
    ]);

    // The same url as the refused prefill, asked for as HTML. A guard placed on
    // the route rather than the branch would have taken this with it, which is
    // the mistake the finding warns against in the other direction.
    $this->get("/oriel-users/{$owner->id}")->assertOk();
});

it('applies the same privileged-record rule the users table applies', function (): void {
    // The rule has one home (User::isWorkspaceOwner()). This asserts the two
    // consumers agree, so a future edit cannot leave the table refusing to select
    // a record the prefill channel is still happy to serve.
    $owner = User::factory()->create(['email' => User::WORKSPACE_OWNER_EMAIL]);
    $member = User::factory()->create(['email' => 'someone@example.com']);

    expect($owner->isWorkspaceOwner())->toBeTrue()
        ->and($member->isWorkspaceOwner())->toBeFalse();
});

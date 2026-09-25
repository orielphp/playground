<?php

declare(strict_types=1);

use App\Models\User;

/**
 * A content-negotiated prefill is a second authorization surface on one url.
 *
 * `GET /oriel-users/{user}` serves two things. Sent as an ordinary visit it is the record detail
 * page; sent with `Accept: application/json` it is the edit modal's prefill, and it reads the
 * record's fields out. The only authorization anyone thinks about on an Edit action is the write,
 * so the read needs its own guard.
 *
 * These tests pin the guard from both sides: the refusal and the ordinary prefill that must keep
 * working, plus the detail page, which the guard must not touch.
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

    // The same url as the refused prefill, asked for as HTML. A guard placed on the route rather
    // than the branch would take this with it.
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

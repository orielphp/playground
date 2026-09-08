<?php

namespace App\Schema;

use Oriel\Oriel\Schema\Component;

/**
 * A node whose type NO renderer registers, on purpose.
 *
 * It exists so the Check page can demonstrate the tolerant runtime's least
 * pleasant branch (ADR-0002, ADR-0077 D4): what a reader sees when a node's
 * component is missing. Until 2026-09-08 the answer in production was NOTHING
 * — a `console.warn` and a silently absent node — which is why this demo is
 * worth having on a diagnostics page rather than only in a unit test.
 *
 * It is an ordinary application-owned node type, which is the seam
 * `docs/09-extending.md` documents; the only unusual thing about it is that
 * the matching Vue component is deliberately never registered.
 */
final class UnregisteredNode extends Component
{
    public static function make(): static
    {
        $node = self::instantiate();
        $node->configure();

        return $node;
    }

    protected function type(): string
    {
        return 'playground:deliberately-unregistered';
    }
}

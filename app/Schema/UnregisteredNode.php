<?php

namespace App\Schema;

use Oriel\Oriel\Schema\Component;

/**
 * A node whose type no renderer registers, on purpose, so the Check page shows what a reader sees
 * when a node's component is missing. An ordinary application-owned node type (the seam
 * `docs/advanced/extending.mdx` documents) whose Vue component is deliberately never registered.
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

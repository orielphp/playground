<?php

namespace App\Schema;

use Oriel\Oriel\Schema\CustomComponent;

/**
 * An application-owned node type with a class of its own (ADR-0077 D3).
 *
 * The REGISTERED half of the component hatch, and the sibling of
 * UnregisteredNode: both are ordinary application node types, and the only
 * difference between them is that this one has a Vue component registered
 * under its name in resources/js/pages/OrielPage.vue.
 *
 * It is the worked example docs/09-extending.md teaches, built here so the
 * page proves what the page says. The type is declared once in nodeType() and
 * the props are shaped by typed setters, so a caller cannot misspell a prop
 * name and cannot pass a value that would not survive the wire.
 */
final class StatCard extends CustomComponent
{
    public function heading(string $heading): static
    {
        return $this->prop('heading', $heading);
    }

    public function value(string $value): static
    {
        return $this->prop('value', $value);
    }

    /**
     * A composite prop, so the demo shows more than a pair of strings crossing
     * the wire. It stays an array rather than a DateTimeImmutable or a value
     * object on purpose: the base refuses an object JSON has no defined answer
     * for, which is the guard this demo exists partly to exercise.
     *
     * @param  'up'|'down'  $direction
     */
    public function trend(string $direction, int $percentage): static
    {
        return $this->prop('trend', ['direction' => $direction, 'percentage' => $percentage]);
    }

    protected function nodeType(): string
    {
        return 'playground:stat-card';
    }
}

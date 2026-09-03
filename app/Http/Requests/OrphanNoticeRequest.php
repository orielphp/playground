<?php

namespace App\Http\Requests;

use App\Pages\OrielReactivePage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * ADR-0074: a request that deliberately OUTLIVES one of its own fields.
 *
 * The schema hides `tax_reference` on the individual branch, so the composed
 * rules derive `exclude` for it (ADR-0073). This request then replaces that
 * derived entry with a bare `required`, which is the authority ADR-0005 gives an
 * application over any key it names itself, and which ADR-0073 D8 identified as
 * the one shape whose 422 has nothing on the page to land on.
 *
 * It is a demo of a MISUSE, on purpose. The point is not that an application
 * should write this; it is that when one does, the reader is told rather than
 * handed a save button that silently does nothing.
 *
 * @return array<string, mixed>
 */
class OrphanNoticeRequest extends SchemaFormRequest
{
    /** @var string */
    protected $redirectRoute = 'oriel-reactive';

    protected function schema(): Form
    {
        return OrielReactivePage::orphanNoticeForm();
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        return [
            // The override. On the company branch this is the same verdict the
            // schema would have derived, and it is drawn beside the field; on the
            // individual branch it is a rule about a field that is not there.
            'tax_reference' => ['required', 'string', 'max:32'],
        ];
    }
}

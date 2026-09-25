<?php

namespace App\Http\Requests;

use App\Pages\OrielReactivePage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/**
 * A request that deliberately outlives one of its own fields. The schema hides `tax_reference` on
 * the individual branch, so the composed rules derive `exclude` for it; this request replaces that
 * entry with a bare `required`, which an application may do for any key it names, and whose 422
 * has nothing on the page to land on.
 *
 * A demo of a misuse, on purpose: when an application writes this, the reader is told rather than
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

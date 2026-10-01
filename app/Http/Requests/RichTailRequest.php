<?php

namespace App\Http\Requests;

use App\Pages\OrielRichTailPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

class RichTailRequest extends SchemaFormRequest
{
    protected $redirectRoute = 'oriel-rich-tail';

    protected function schema(): Form
    {
        return OrielRichTailPage::form();
    }
}

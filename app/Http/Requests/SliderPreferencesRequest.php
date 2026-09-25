<?php

namespace App\Http\Requests;

use App\Pages\OrielSliderPage;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

class SliderPreferencesRequest extends SchemaFormRequest
{
    protected $redirectRoute = 'oriel-slider';

    protected function schema(): Form
    {
        return OrielSliderPage::preferencesForm();
    }
}

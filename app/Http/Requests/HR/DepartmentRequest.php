<?php

namespace App\Http\Requests\HR;

use App\Models\HR\Department;
use App\Resources\HR\DepartmentResource;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

/** Composed from the department modals' form, for the create and the edit route. */
class DepartmentRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make()->record($this->department())->schema(DepartmentResource::fields());
    }

    /**
     * @return array<string, mixed>
     */
    protected function ownRules(): array
    {
        // The demo's relationship query: only a top level department, never the department itself.
        return ['parent_id' => ['nullable', Rule::exists('hr_departments', 'id')->whereNull('parent_id')->whereNot('id', $this->department()?->getKey() ?? 0)]];
    }

    private function department(): ?Department
    {
        $department = $this->route('department');

        return $department instanceof Department ? $department : null;
    }
}

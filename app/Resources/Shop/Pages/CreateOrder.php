<?php

namespace App\Resources\Shop\Pages;

use App\Http\Requests\Shop\OrderRequest;
use App\Resources\Shop\OrderResource;
use Illuminate\Http\Request;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Operation;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CreateOrder extends CreateRecord
{
    /**
     * shortcut: CreateRecord::store() lets a passing FormRequest's 204 abort escape Precognition::answer() without its `Precognition` header, so the renderer reports every wizard step on a resource create page as unchecked; this override answers a passing step itself, and the core fix to Precognition::answer() unlocks deleting it.
     */
    public function store(Request $request): Response
    {
        if (! $request->isAttemptingPrecognition()) {
            return parent::store($request);
        }

        OrderResource::authorizeWrite('create');
        Form::shareRequestContext($request, Operation::Create, null);

        return Precognition::answer($request, static function (): void {
            try {
                app(OrderRequest::class);
            } catch (HttpException $passed) {
                throw_unless($passed->getStatusCode() === 204, $passed);
            }
        });
    }
}

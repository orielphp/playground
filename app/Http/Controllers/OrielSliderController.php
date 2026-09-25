<?php

namespace App\Http\Controllers;

use App\Http\Requests\SliderPreferencesRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

class OrielSliderController extends Controller
{
    public function store(SliderPreferencesRequest $request): RedirectResponse
    {
        /** @var array{budget: array{0: int|float, 1: int|float}, rating: int|float, distance: int|float} $preferences */
        $preferences = $request->validated();

        // Nothing is stored: the demo's point is the round trip, so the notice
        // says back what the server validated.
        Notification::make()
            ->title('Preferences saved')
            ->body(sprintf(
                'Between %s and %s a night, at least %s stars, within %s km.',
                $preferences['budget'][0],
                $preferences['budget'][1],
                $preferences['rating'],
                $preferences['distance'],
            ))
            ->success()
            ->send();

        return back();
    }
}

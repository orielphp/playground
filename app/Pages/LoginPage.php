<?php

namespace App\Pages;

use Database\Seeders\DemoUserSeeder;
use Oriel\Oriel\Pages\SimplePage;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The demo's Sign in page (filamentphp/demo `app/Filament/Pages/Auth/Login.php`, v5's `Auth\Pages\Login` form): the demo
 * account filled in, Show password, Remember me on, one button. Fortify's GET /login renders it and its POST /login signs
 * the reader in; signing in is optional here, so the page offers no register or reset link.
 */
class LoginPage extends SimplePage
{
    protected static ?string $title = 'Login';

    public function getHeading(): string
    {
        return 'Sign in';
    }

    /** @return array<Component> */
    protected function content(): array
    {
        $status = session('status');

        return [
            ...(is_string($status) ? [Text::make($status)->key('status')->color('success')->size('sm')] : []),
            Form::make(route('login.store', absolute: false))->key('login')->submitLabel('Sign in')->schema([
                // v5's autocomplete() and autofocus() are not in Oriel's TextInput, so the attributes ride extraInputAttributes().
                TextInput::make('email')->label('Email address')->email()->required()->default(DemoUserSeeder::EMAIL)
                    ->extraInputAttributes(['autocomplete' => 'email', 'autofocus' => true]),
                TextInput::make('password')->label('Password')->password()->revealable()->required()->default(DemoUserSeeder::PASSWORD)
                    ->extraInputAttributes(['autocomplete' => 'current-password']),
                Checkbox::make('remember')->label('Remember me')->default(true),
            ]),
        ];
    }
}

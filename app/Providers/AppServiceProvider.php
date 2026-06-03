<?php

namespace App\Providers;

use Filament\Forms\Components\Field;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Filament setzt :attribute standardmäßig per Str::lcfirst($label),
        // was im Deutschen Nomen kleinschreibt ("Das Feld betreff …").
        // Wir verwenden stattdessen das Label in Originalschreibung, sodass
        // Validierungsmeldungen korrekt lauten ("Das Feld Betreff …").
        // Lazy als Closure, damit das erst nachträglich gesetzte Label greift.
        Field::configureUsing(function (Field $field): void {
            $field->validationAttribute(fn (Field $component) => $component->getLabel());
        });
    }
}

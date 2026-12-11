<?php

namespace Tests;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Zaštita: RefreshDatabase briše sve tabele. Pre toga proveravamo da smo
     * zaista na test bazi, da se nikad ne bi obrisali pravi podaci.
     */
    protected function setUpTraits()
    {
        $database = config('database.connections.' . config('database.default') . '.database');

        if ($database !== 'laravel_testing') {
            throw new RuntimeException(
                "Testovi smeju da rade samo na bazi 'laravel_testing', a povezani su na '{$database}'. " .
                'Proveri phpunit.xml i da li je config keširan (php artisan config:clear).'
            );
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Symfony test zahtevu sam dodaje "Accept-Language: en-us" — kao i frontend, šaljemo jezik
        // izričito (srpski); test koji proverava engleski šalje svoje zaglavlje.
        $this->withHeader('Accept-Language', 'sr');
    }

    protected function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** Odobren i aktivan oglas, vidljiv javnosti. */
    protected function makeAd(?User $owner = null, array $attributes = []): Ad
    {
        $owner ??= User::factory()->create();

        return Ad::create(array_merge([
            'user_id'    => $owner->id,
            'type'       => 'venue',
            'status'     => Ad::STATUS_APPROVED,
            'title'      => 'Test sala',
            'content'    => 'Opis sale',
            'location'   => 'Beograd',
            'capacity'   => 200,
            'paid_until' => now()->addMonth(),
        ], $attributes));
    }
}

<?php

namespace Tests;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Safeguard: RefreshDatabase wipes every table. Before that we check that we are
     * really on the test database, so real data can never be deleted.
     */
    protected function setUpTraits()
    {
        $database = config('database.connections.' . config('database.default') . '.database');

        if ($database !== 'laravel_testing') {
            throw new RuntimeException(
                "Tests may only run on the 'laravel_testing' database, but they are connected to '{$database}'. " .
                'Check phpunit.xml and whether the config is cached (php artisan config:clear).'
            );
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Tests run in English (the language of the code). Symfony already adds "Accept-Language: en-us";
        // it is set explicitly here, and LocalizationTest checks Serbian (the default site language).
        $this->withHeader('Accept-Language', 'en');
    }

    protected function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    /** An approved and active ad, visible to the public. */
    protected function makeAd(?User $owner = null, array $attributes = []): Ad
    {
        $owner ??= User::factory()->create();

        return Ad::create(array_merge([
            'user_id'    => $owner->id,
            'type'       => 'venue',
            'status'     => Ad::STATUS_APPROVED,
            'title'      => 'Test venue',
            'content'    => 'Venue description',
            'location'   => 'Beograd',
            'capacity'   => 200,
            'paid_until' => now()->addMonth(),
        ], $attributes));
    }
}

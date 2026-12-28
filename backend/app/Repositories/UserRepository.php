<?php

namespace App\Repositories;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Database access for users and their API tokens.
 */
class UserRepository
{
    /**
     * Creates a user.
     *
     * @param  array{name: string, email: string, password: string}  $data  the password already hashed
     * @return User
     */
    public function create(array $data): User
    {
        return User::create($data);
    }

    /**
     * Sets attributes that are not mass assignable (locale, blocked_at, ...) and saves them.
     *
     * @param  User  $user
     * @param  array<string, mixed>  $attributes
     * @return void
     */
    public function forceUpdate(User $user, array $attributes): void
    {
        $user->forceFill($attributes)->save();
    }

    /**
     * Marks the user's email address as verified now.
     *
     * @param  User  $user
     * @return void
     */
    public function markEmailVerified(User $user): void
    {
        $user->markEmailAsVerified();
    }

    /**
     * The user with the given ID.
     *
     * @param  int|string  $id
     * @return User
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findOrFail(int|string $id): User
    {
        return User::findOrFail($id);
    }

    /**
     * The user with the given email address, if any.
     *
     * @param  string  $email
     * @return User|null
     */
    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    /**
     * Number of all users.
     *
     * @return int
     */
    public function count(): int
    {
        return User::count();
    }

    /**
     * Number of administrators.
     *
     * @return int
     */
    public function countAdmins(): int
    {
        return User::where('is_admin', true)->count();
    }

    /**
     * Users sorted by total spent, with ad and payment counts, for the admin panel.
     *
     * @param  array{search: string, role: ?string}  $f  role admin|user|null
     * @param  int  $perPage
     * @return LengthAwarePaginator
     */
    public function paginateBySpending(array $f, int $perPage): LengthAwarePaginator
    {
        $query = User::withCount('ads')
            ->withSum('payments as total_spent', 'amount')
            ->withCount(['payments as payments_count']);

        if ($f['search'] !== '') {
            $search = $f['search'];
            $query->where(fn ($q) =>
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
            );
        }
        if ($f['role'] === 'admin') $query->where('is_admin', true);
        if ($f['role'] === 'user')  $query->where('is_admin', false);

        return $query->orderByDesc('total_spent')->paginate($perPage);
    }

    /**
     * Loads the user's ads (with revenue, payment count and views since the given day and in total)
     * and payments (with the ad), newest first.
     *
     * @param  User  $user
     * @param  CarbonInterface  $since  first day of views_30d
     * @return User
     */
    public function loadAdsAndPayments(User $user, CarbonInterface $since): User
    {
        return $user->load([
            'ads' => fn ($q) => $q->withSum('payments as revenue', 'amount')
                ->withCount('payments')
                ->withSum(['dailyStats as views_30d' => fn ($s) => $s->where('date', '>=', $since->toDateString())], 'views')
                ->withSum('dailyStats as views_total', 'views')
                ->latest(),
            'payments' => fn ($q) => $q->with('ad:id,title')->latest('paid_at'),
        ]);
    }

    /**
     * Creates an API token valid until the given moment.
     *
     * @param  User  $user
     * @param  CarbonInterface  $expiresAt
     * @return string  the plain-text token
     */
    public function createToken(User $user, CarbonInterface $expiresAt): string
    {
        return $user->createToken('auth_token', ['*'], $expiresAt)->plainTextToken;
    }

    /**
     * Deletes the token the current request was made with.
     *
     * @param  User  $user
     * @return void
     */
    public function deleteCurrentToken(User $user): void
    {
        $user->currentAccessToken()->delete();
    }

    /**
     * Deletes all of the user's tokens (logs out every session).
     *
     * @param  User  $user
     * @return void
     */
    public function deleteAllTokens(User $user): void
    {
        $user->tokens()->delete();
    }
}

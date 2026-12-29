---
name: new-endpoint
description: Add or change a backend API endpoint in Prvenac across all layers (route, form request, controller, service, repository, resource, test, translations). Use when the user asks for a new API route, a new action on ads/users/admin, or to change what an endpoint returns or validates.
---

# Adding a backend endpoint

Work in this order. Look at a neighbouring endpoint of the same kind first (e.g. `AdController::stats` → `AdStatsRequest` → `AdStatsService::daily` → `AdDailyStatRepository`) and match its style, including the PHPDoc on every method.

## 1. Route — `backend/routes/api.php`

- Public routes at the top, logged-in routes inside `Route::middleware('auth:sanctum')`, admin routes inside the `admin` + `prefix('admin')` group.
- Public or abusable endpoints get a named limiter: `->middleware('throttle:<name>')`. New limiters are defined in `AppServiceProvider`.
- Use route model binding (`{ad}` → `Ad $ad`).

## 2. Form request — `backend/app/Http/Requests/<Area>/`

- Validation rules and who may call it. For an action on the owner's own ad, extend `Ads\OwnedAdRequest`: it returns 403 for someone else's ad before validation runs.
- Authorization failures throw `ServiceException(__('Access denied.'), 403)` so the error has the standard shape.
- Allowed values come from model/service constants (`Rule::in(AdStatsService::RANGES)`), not repeated literals.

## 3. Controller — `backend/app/Http/Controllers/`

One line per method, with a PHPDoc that states the HTTP method + path, params and the `data`/`meta` shape:

```php
return ApiResponse::success(new SomeResource($this->service->do($ad, $request->validated())));
return ApiResponse::created($data, __('Message.'));
return ApiResponse::fromResult($this->service->do(...), SomeResource::class); // when the service returns ServiceResult
```

No queries, no business rules, no field mapping here.

## 4. Service — `backend/app/Services/`

- Business rules only. Inject repositories/other services through the constructor.
- A rule that blocks the action: `throw new ServiceException(__('English message.'), <status>)` (422 default, 403, 404, 409, 503 …).
- Return a model/collection/paginator, or `new ServiceResult($data, __('Message.'), ['extra' => …])` when the message or meta depends on the outcome.
- Concurrent writes to the same ad go through `AdRepository::withLock($ad, fn (Ad $locked) => …)`.

## 5. Repository — `backend/app/Repositories/`

All Eloquent queries and writes. No business rules, no `__()` messages. Prefer single atomic queries (`upsert`, `increment`) over read-then-write.

## 6. Resource — `backend/app/Http/Resources/`

Decide the exposed fields. Public endpoints must never return moderation/ownership fields (see `PublicAdResource::PRIVATE_FIELDS`). Admin resources go in `Resources/Admin/`.

## 7. Translations

Every new `__('…')` string needs a Serbian entry in `backend/lang/sr.json`. Use the `translate` skill.

## 8. Test — `backend/tests/Feature/`

- Add to the existing test class for that area (or a new `<Area>Test` with `RefreshDatabase`).
- Helpers from `Tests\TestCase`: `$this->admin()`, `$this->makeAd($owner, $attributes)`.
- Cover: the happy path with `assertJsonPath('data.…')`, a 403 for another user's resource, a 401 when logged out (if protected), 422 for bad input, and each `ServiceException` branch.
- Run: `docker compose exec app php artisan test --filter=<TestClass>`, then the full suite.

## 9. Frontend (if the UI uses it)

Call it through `frontend/src/api/axios.js` (`api.get('/api/…')`); the payload is in `response.data.data`, the message in `response.data.message`. New UI text goes through `t()`.

## 10. Docs

If the endpoint changes behaviour described in `README.md` (payments, stats, proxies, response format), update that section.

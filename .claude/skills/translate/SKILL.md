---
name: translate
description: Add or check Serbian translations for user-facing text in Prvenac (backend lang/sr.json, frontend src/i18n/sr.js), including plurals and grammatical forms. Use after adding or changing any UI text, API message or email text, or when the user asks to translate or find missing translations.
---

# Translations (English key → Serbian)

The code always contains the English text; it is also the translation key. Serbian is the default site language, so every new string needs a Serbian entry, otherwise Serbian users see English.

## Find the new strings

Look at the diff (`git diff origin/main...HEAD` plus uncommitted changes) for:
- Backend: `__('…')` and `trans_choice('…')` in PHP and Blade
- Frontend: `t('…')`, `tn(n, '…')`, `tc('context', '…')` in `.jsx`/`.js`

Check each one against the Serbian file; only add the ones that are missing.

## Backend — `backend/lang/sr.json`

```json
"The listing has been approved.": "Oglas je odobren.",
"Hello :name,": "Zdravo :name,"
```

- Placeholders are `:name`; keep them unchanged in Serbian.
- Plurals use `trans_choice` and three Serbian forms separated by `|` (1 / 2–4 / 5+): `"(i još :count greška)|(i još :count greške)|(i još :count grešaka)"`.
- Laravel's own messages (validation etc.) are in `backend/lang/sr/*.php`; validation attribute names go in `lang/sr/validation.php` → `attributes`.
- Keep the file valid JSON (no trailing comma).

## Frontend — `frontend/src/i18n/sr.js`

Add the entry under the section comment (`// ─── … ───`) of the page/component it belongs to.

```js
'Save changes': 'Sačuvaj izmene',
'Try again in {retry} s.': 'Pokušajte ponovo za {retry} s.',      // placeholders are {name}
'{n} guest|{n} guests': '{n} gost|{n} gosta|{n} gostiju',          // tn(): English 2 forms → Serbian 3 (1 / 2–4 / 5+)
'accusative|Terms of Service': 'Uslove korišćenja',                // tc('accusative', 'Terms of Service')
```

- Use `tc(context, text)` when the same English text needs a different Serbian case/gender/number in another sentence; the key is `"context|text"`.
- Don't split sentences into pieces to translate separately; translate the whole sentence with placeholders, because Serbian word order differs.

## Style

- Serbian Latin script, formal "Vi" form to the user (`Pokušajte`, `Sačuvajte`), matching existing entries.
- Reuse existing wording for the same concept: search `sr.js` / `sr.json` before inventing a term (e.g. "oglas" for listing).

## Verify

- `docker compose exec app php artisan test --filter=LocalizationTest` for backend messages.
- In the frontend dev build a missing key logs `[i18n] missing translation: "…"` in the browser console.

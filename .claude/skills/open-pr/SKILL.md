---
name: open-pr
description: Commit the current work in Prvenac to a branch off main, push it and open a GitHub pull request, following this repo's rules (English commit messages, pre-push test hook, protected main with squash merges). Use when the user asks to commit, push, or open a PR.
---

# Commit, push and open a PR

`main` is protected: nothing is pushed to it directly, PRs need both CI jobs green, and PRs are squash-merged. Never merge the PR yourself.

## 1. Check the state

```bash
git status --short --branch
git fetch -q origin
git log --oneline origin/main..HEAD
gh pr list --head "$(git branch --show-current)" --state all
```

- On `main`, or on a branch whose PR is already **merged**: create a new branch from `origin/main` (`git switch -c <type>/<short-name> origin/main`) and bring the work over (uncommitted changes come along; for commits use `git cherry-pick`).
- Because of squash merges, old commits of merged branches always show up as "not in main"; compare content with `git diff origin/main...<branch>` instead of counting commits.
- Branch names: `feature/…`, `fix/…`, `refactor/…`, `docs/…`, `ci/…`.

## 2. Commit

- Commit messages in **English**, imperative, describing the change for the reader ("Count ad views in daily counters …"). The body explains why, if it is not obvious.
- Stage only the files that belong to the change; never `.env` or `.claude/settings.local.json`.
- End the message with the Co-Authored-By line from the current attribution instructions.

## 3. Push

```bash
git push -u origin <branch>
```

The pre-push hook (`.githooks/pre-push`) runs the backend tests in the `app` container and cancels the push if one fails.
- If it says the container is not running: `docker compose up -d`, then push again.
- If tests fail: fix them; don't use `--no-verify` unless the user asks (it is meant for docs-only pushes).

## 4. Open the PR

```bash
gh pr create --base main --head <branch> --title "<short title>" --body-file - <<'EOF'
<what changes and why, as a short list>

<anything the reviewer must know: migrations to run, .env changes, manual steps>

<PR attribution line from the current attribution instructions>
EOF
```

- Call out migrations explicitly. If an existing migration was edited or removed instead of adding a new one, say which databases need `migrate:fresh` or manual cleanup.
- Mention `.env` / `.env.example` changes and any `docker compose restart` needed.

## 5. Report

Give the user the PR link and say that the GitHub checks (backend PHPUnit + frontend build) must pass before it can be merged, and that they merge it.

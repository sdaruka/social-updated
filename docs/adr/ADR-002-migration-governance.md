# ADR-002: Migration Governance

## Status
Accepted

## Date
2026-02-21

## Context
- The migration history includes redundant/no-op artifacts and duplicate intent names.
- These increase uncertainty for fresh installs and make schema evolution harder to reason about.

## Decision
- Adopt explicit migration governance checks:
  - no empty `up()` bodies
  - no no-op `Schema::table()` blocks
  - no duplicate intent signatures (same action suffix after timestamp)
- Enforce checks through `scripts/check-migrations.php` and Composer script `check:migrations`.
- Keep historical migrations in place for compatibility, but classify them in a migration audit document.

## Consequences
- Schema drift and accidental placeholder migrations are caught earlier.
- Duplicate intent migrations become visible in CI/local checks.
- Fresh install reliability improves when migration quality remains enforced.

## Non-Goals
- This ADR does not rewrite historical migrations immediately.
- This ADR does not replace migration review with auto-fixes.

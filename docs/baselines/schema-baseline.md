# Schema Baseline (Migration Governance)

Date: 2026-02-21

## Scope
This baseline documents migration quality signals relevant to stabilization, not a full ERD.

## Known Duplicate/Overlapping Intents
- `create_posts_tables` and `create_posts_table` both appear in history.
- `add_title_to_posts_table` appears more than once.
- `change_avatar_to_text_in_social_accounts_table` appears more than once.
- `add_limits_to_plans_table` appears more than once.

## Known No-Op Migration Artifacts
- `2025_12_04_040022_change_avatar_to_text_in_social_accounts_table.php`
- `2025_12_06_023237_add_title_to_posts_table.php`
- `2026_02_01_124057_add_limits_to_plans_table.php`
- `2026_02_04_051307_add_ai_balance_to_users_table.php`

## Guardrail
- `php scripts/check-migrations.php` is required to pass before merge.

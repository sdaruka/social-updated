# Token Operations Runbook

## Scope
Operational runbook for OAuth token health, refresh retries, auto-remediation, and alerts.

## Signals
- Dashboard token widgets:
  - `expiring_24h`
  - `refresh_failures_24h`
  - `reconnect_required`
  - `stale_credential_bindings`
- API:
  - `GET /api/v1/admin/metrics`
  - `GET /api/v1/admin/metrics/token-health`
- Command:
  - `php artisan social-accounts:refresh`
  - `php artisan social-accounts:refresh --dry-run`

## Alert Channels
Configured in `config/observability.php` via `observability.token_ops.alerts`.
- `log`
- `slack` (uses `logging.channels.slack.url`)
- `email` (uses `TOKEN_OPS_ALERT_EMAILS`)

## Incident Triage
1. Run dry-run to inspect refresh candidates:
   - `php artisan social-accounts:refresh --dry-run`
2. Inspect failing accounts:
   - `GET /api/v1/admin/metrics/token-health?is_active=1`
3. Check stale binding summary:
   - `stale_credential_summary` in token-health response.
4. Retry manually:
   - single account:
     - `POST /api/v1/admin/token-ops/accounts/{socialAccount}/retry-refresh`
   - bulk provider:
     - `POST /api/v1/admin/token-ops/retry-refresh` with `{ "provider": "facebook", "limit": 100 }`

## Auto-Remediation Policy
- Controlled by:
  - `TOKEN_OPS_AUTO_DISABLE_ENABLED`
  - `TOKEN_OPS_AUTO_DISABLE_AFTER_FAILURES` (default `5`)
- Only credential-like failures are auto-disabled (invalid/expired/reconnect/token auth markers).
- Non-credential transient failures (timeouts/network) do not auto-disable.

## Recovery
1. Fix provider credentials/secrets if stale or rotated.
2. Re-run bulk retry for affected provider.
3. Re-enable accounts auto-disabled by policy:
   - Use existing account toggle endpoint/UI.
4. If refresh token is permanently invalid, reconnect account once.

## Secret Rotation Safety
- Keep previous secret during rotation window.
- Refresh and debug flows attempt current secret then previous secret.
- Remove old secret after traffic stabilizes.

## Post-Incident Checklist
1. Confirm `refresh_failures_24h` returns below threshold.
2. Confirm `reconnect_required` is near baseline.
3. Confirm `stale_credential_bindings` is zero.
4. Record root cause and corrective actions in ops notes.


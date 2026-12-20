# ADR-001: API Contract Canonicalization

## Status
Accepted

## Date
2026-02-21

## Context
- Duplicate API endpoint declarations existed for billing routes (`/api/v1/invoices*`) with mixed controller namespaces.
- Transaction endpoint previously used legacy controller wiring under v1 routes.
- Frontend admin router contained duplicate route entries for payment settings.
- These issues caused contract ambiguity and increased risk of route shadowing regressions.

## Decision
- Keep invoice endpoints canonical under `App\Http\Controllers\Api\V1\InvoiceController`.
- Route `/api/v1/transactions` to `App\Http\Controllers\Api\V1\TransactionController`.
- Keep response envelope for v1 user billing endpoints in the shape:
  - `success`
  - `data`
  - `meta`
- Remove duplicate admin payment settings route entry from Vue router.
- Treat legacy API-like controllers as compatibility-only and mark them deprecated.

## Consequences
- Route ownership is explicit and deterministic for billing APIs.
- API consumers receive consistent top-level response envelope fields.
- Duplicate frontend route registration warnings and maintenance drift are reduced.
- Legacy controller code remains available for temporary compatibility but is no longer part of canonical v1 contracts.

## Deployment Freeze Policy
- No production deployment for route-sensitive changes unless all are green:
  - `php artisan test`
  - `php scripts/check-migrations.php`

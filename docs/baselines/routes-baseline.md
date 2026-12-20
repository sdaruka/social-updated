# Routes Baseline (Stability Wave)

Date: 2026-02-21

## Canonical User Billing Routes (API v1)
- `GET /api/v1/invoices` -> `App\Http\Controllers\Api\V1\InvoiceController@index`
- `GET /api/v1/invoices/{id}` -> `App\Http\Controllers\Api\V1\InvoiceController@show`
- `GET /api/v1/invoices/{id}/download` -> `App\Http\Controllers\Api\V1\InvoiceController@download`
- `GET /api/v1/transactions` -> `App\Http\Controllers\Api\V1\TransactionController@index`

## Canonical Admin Billing Settings Route
- `GET /api/v1/admin/payment-settings`
- `PUT /api/v1/admin/payment-settings`

## Guardrail
- Duplicate method + URI definitions are disallowed for v1 public contracts.

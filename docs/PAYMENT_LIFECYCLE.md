# Payment lifecycle (Sprint 3)

This document describes the payment flow as built. It belongs with
ADR-0013, which records the decisions; this document explains the flow.

> **No real money.** In this release only the built-in sandbox PSP is
> active (`payments.allow_live=false`). A concrete PSP adapter is a
> separate step: see `docs/PSP_LEGAL_DEPENDENCIES.md`.

## 1. Flow from basket to ticket

```
Buyer                 Storefront API                 PSP (sandbox)            Queue worker
  │ POST /checkout          │                             │                         │
  │ (Idempotency-Key)       │                             │                         │
  │────────────────────────▶│ TX: reservation + order     │                         │
  │                         │     + snapshot (§3)         │                         │
  │                         │ commit                      │                         │
  │                         │ createPayment ─────────────▶│  (outside DB TX)        │
  │◀──── 201 order +        │                             │                         │
  │      checkout_url       │                             │                         │
  │──────── redirect ──────────────────────────────────────▶ hosted checkout       │
  │                         │                             │ webhook (signed) ──────▶│ POST /webhooks/payments/sandbox
  │◀──────── redirect to /orders/{id}/return ─────────────│                         │ verify signature, store event once
  │ GET /orders/{id} (poll) │                             │                         │ job: retrievePayment ──▶ PSP
  │────────────────────────▶│ (stale? retrievePayment) ─────▶│                         │ TX + order lock:
  │                         │                             │                         │   payment → paid
  │◀──── paid + tickets ────│                             │                         │   order → paid
  │                         │                             │                         │   issue tickets (idempotent)
  │                         │                             │                         │ mail + PDF (queue)
```

Core rules:
- **The PSP decides.** A browser redirect or a webhook body only triggers
  a status fetch at the provider (`retrievePayment`). It never counts as
  payment proof.
- **Tickets are issued only** in the transaction that records the
  payment as `paid`, under the order row lock. The other case is an
  explicitly free order.
- **PSP calls happen outside DB transactions.** The order or refund is
  committed first, then the PSP is called.

## 2. Statuses

### Order

| Status | Meaning | Next |
| ------ | ------- | ---- |
| `pending_payment` | Order created, stock reserved, waiting for the PSP | `paid`, `expired`, `cancelled` |
| `paid` | PSP confirmed, tickets issued | `partially_refunded`, `refunded`, `cancelled` |
| `partially_refunded` | Part refunded (confirmed by the PSP) | `refunded` |
| `refunded` | Fully refunded | — |
| `expired` | Not paid before the deadline; stock released | `paid` (late payment + reclaim) |
| `cancelled` | Cancelled by the organizer | — |

Every transition goes into `order_status_history` (actor, reason).

### Payment (local mirror of the PSP)

Rank: `created 0 < open 1 < pending 2 < creation_failed | failed | canceled | expired 3 < paid 4`.

- The status only moves forward.
- `paid` always wins.
- Duplicate, late and out-of-order events therefore lead to the same
  end result.

### Refund

`requested → processing → refunded`, or `failed`. A failed refund can be
retried with the same record.

## 3. Webhooks

| Step | Behaviour | Proof (test) |
| ---- | --------- | ------------ |
| Body > 64 KB | `413 payload_too_large` | `WebhookProcessingRetryTest` |
| Invalid or old signature | stored as `rejected` without `provider_event_id`, answered `401` | `PaymentLifecycleTest` |
| Valid, new event | stored once, `200`, processed in a queue job | `PaymentLifecycleTest` |
| Same event again | `200 {duplicate:true}`, not processed again | `PaymentLifecycleTest`, `ParallelPaymentTest` (30 processes) |
| Events out of order | status only moves forward | `PaymentLifecycleTest` |
| Processing error | job retries with backoff (8 tries); the sync job is the safety net | `WebhookProcessingRetryTest` |

Sandbox signature: `X-Sandbox-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<body>")>`,
with a tolerance of 300 seconds. The secret belongs to the payment
account and is stored encrypted.

## 4. Safety nets and scheduled jobs

| Command | Interval | Purpose |
| ------- | -------- | ------- |
| `ticketos:payments-sync` | every minute | Fetches the status of open payments and refunds from the PSP (missed webhooks). |
| `ticketos:orders-expire` | every minute | Syncs open payments first, then expires unpaid orders and releases their stock. |
| `ticketos:reservations-expire` | every minute | Releases expired reservations (Sprint 2). |
| `ticketos:sandbox-psp expire` | every minute (sandbox only) | Lets unfinished sandbox payments expire, like a real PSP. |
| `ticketos:domains-verify` | every 5 minutes | Re-checks custom domains (`docs/DNS_TLS.md`). |

## 5. Edge cases

| Situation | Result |
| --------- | ------ |
| PSP unreachable at checkout | Order is `pending_payment` with `payment_error=payment_provider_unavailable`. The buyer can pay again via `POST /storefront/orders/{id}/payments`. |
| No active account for the payment route | Order is created with `payment_error=payment_method_unavailable`. The reservation expires. |
| Payment failed, cancelled or expired at the PSP | Order stays `pending_payment` until its deadline. The buyer can try again (max `payments.max_attempts_per_order`). |
| Payment arrives after expiry, stock available | `reclaim` claims the stock again; the order becomes `paid` and tickets are issued. |
| Payment after expiry, sold out / event closed / order cancelled | Automatic **unallocated refund** of the full amount. No ticket. |
| Second successful payment for the same order | Unallocated refund of the second payment. |
| Browser lands on the return page without PSP confirmation | Shows "waiting for confirmation". No ticket. |
| Manipulated price or discount in the request | Ignored; the server computes everything. |
| 30 parallel refund requests | At most the paid amount; the rest gets `422 refund_exceeds_balance`. |

## 6. Refund and cancellation (organizer)

- `POST /organizations/{org}/orders/{order}/refunds` (`finance.manage`,
  `Idempotency-Key` required):
  - empty body → full refund of the remaining balance; tickets become
    `refunded`, QR tokens are revoked, stock is returned;
  - `ticket_ids` → those tickets at their paid share;
  - `amount_minor` → a partial amount; tickets stay valid.
- `POST …/cancel`:
  - an open order: closes it and cancels open payments;
  - a paid order: full refund plus ticket revocation (also needs
    `finance.manage`).
- `POST …/refunds/{refund}/retry`: only for `failed`.
- The order's money totals (`refunded_minor`, status) only change after
  the PSP confirms.

## 7. What is not here yet

- **Ledger postings, commission, invoices, payouts, reconciliation:**
  Sprint 5. Payment and refund records are designed so that postings can
  be derived from them later (amounts in minor units, currency, provider
  references, timestamps).
- **Chargebacks/disputes:** these need a concrete PSP.
- **A real PSP adapter:** see `docs/PSP_LEGAL_DEPENDENCIES.md`.

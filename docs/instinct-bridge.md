# Instinct ↔ Cursor bridge

Shared memory between Instinct AI reviews and Cursor agent follow-ups.
**Update this file every time either side acts on a review.**

## How to use

- **Instinct:** Read deferred items and prior decisions before flagging the same finding again. Add new findings under “Open from latest review” or confirm closed ones.
- **Cursor:** After each fix round, move items from open → fixed this round, keep deferred with reasons, note HEAD.

---

## Latest context (newsletter choice persistence, theme 1.9.36)

**Newsletter persistence** — toggling the step-5 newsletter box saves `data.newsletter` (top-level boolean) in the draft and persists it at once. `syncNewsletter()` in `assets/js/entry.js` restores that choice with `selectedBy` `applicant` on reload and Open draft. A draft without the key, including `fresh()` and Clear draft, opens ticked with `selectedBy` `default`. Draft version stays `GGAIA2027-2`; `resetConsent()` still only clears `#truth` and `#terms`.

**Cursor decisions (Mohammad may revise):** one top-level key carries both the tick and `selected_by`. `valid()` rejects a non-boolean `newsletter`.

---

## Latest context (newsletter pre-tick, theme 1.9.35)

**Newsletter pre-tick** — the step-5 newsletter box starts ticked on a fresh form, a restored draft, Open draft and Clear draft (`resetNewsletter()` in `assets/js/entry.js`). `resetConsent()` now only clears `#truth` and `#terms`, so edits keep the applicant's newsletter choice. The choice is not saved in the draft. Wording is now "You can unsubscribe at any time."; older entries keep their stored text.

**Decision (Mohammad, 27 Dec 2026, option b):** both submit scripts send `consent_newsletter_selected_by`, stored as `payload.consent.newsletter.selected_by` (`default` | `applicant`). MailerLite still subscribes everyone whose box is ticked.

**Cursor decisions (Mohammad may revise):** `GGAIA_NEWSLETTER_CONSENT_VERSION` → `2027-entry-v2`. A missing or unknown `selected_by` is stored as `default`. Open draft and Clear draft in the same session return the box to the default. The Entries Newsletter line now shows how the box was ticked and the stored text. `languages/ggaia.pot` left as is (not kept current since 1.9.17).

---

## Latest context (submission limits admin page, theme 1.9.34)

**Submission limits** — Entries → **Submission limits** (`inc/limits.php`): editable cycle limits (administrators only), live counters read from `ggaia_counters` (not the 300-entry `ggaia_limiter_ips` index), search + pagination, payment-intent column, per-address and clear-all (audited). Entries and Settings → Award cycle link here. Removed dead `delete_transient()` calls in `ggaia_clear_limits_for_ip()`; clear now also deletes `ggaia_pi_*`.

**Cursor decisions (Mohammad may revise):** limit *editing* stays `manage_options`; view/clear stays `ggaia_view_entries`. Expired DB rows are not purged (still deferred #13); optional “Include expired counters” filter only. PI counter shown and cleared with other keys.

---

## Latest context (applicant emails + newsletter, theme 1.9.33)

**Applicant emails** — two `wp_mail()` messages, Settings → Award cycle switches, on by default: confirmation after insert; receipt only when `ggaia_entry_mark_paid()` transitions. Failures logged; entry never rolled back.

**Newsletter** — optional step-5 checkbox when `GGAIA_MAILERLITE_*` and switch are on. Consent in `payload.consent.newsletter`; MailerLite upsert after insert (`inc/mailerlite.php`), never `resubscribe`.

---

## Latest context (category name snapshot, theme 1.9.22)

Instinct follow-up after staging3 on 1.9.21: keep `category` as the slug; snapshot the title at submit; show that name in the Entries table and the notification email; strip tags from titles when the form list is built. Live lookup was rejected so a later rename cannot rewrite an archive. Old rows with an empty snapshot still show the slug.

---

## Latest context

| Field | Value |
|-------|--------|
| Last Instinct review | `gaia-rereview-50aefb3-6c289517.md` |
| HEAD reviewed | `50aefb35fb04cfa2aea2f174a04ab5b72f200ccf` |
| Parent | `85a36c9897984a863244e48a95488dc6ea761e92` |
| Suite at review | 82 tests, 82 passed |
| Last N1 note | `ggaia-n1-multiproject-note.md` (multi-project legacy refs) |
| Follow-up after `43b82ac` | synthesise refs for any count when no valid refs present |
| Bridge purpose | Instinct + Cursor shared memory; update on every review/fix round |

---

## Fixed on `50aefb3` (launch blockers — do not re-open without new evidence)

1 Live payment path (code; live hand-proof still ops) · 2 Audit on webhook · 3 Admin lockout IP-scoped · 4 Counter refund on failed submit · 5 InnoDB counters schema · 7 Key-date notices user-scoped · 8 PDF↔project binding · 9 Single route map · 10 Byte-budget constant wired · 11 Dead webhook helper removed · 17 Draft-id idempotency · 20 Behavioural login tests · 21 partial (upload/draft unit tests; counter still no `$wpdb`)

---

## Fixed this follow-up round (post-`50aefb3`, theme 1.9.18)

| ID | Change |
|----|--------|
| N1 | `ggaia_entry_pdf_refs_from_payload()` synthesises index refs when no valid refs present (flat or `projects_detail` without `ref`, any count: `00000001`, `00000002`, …). Explicit `pdf_refs` / `ref` still win. |
| N3 | Live-keys-under-test `ggaia_log_security()` gated by hourly transient `ggaia_stripe_live_keys_logged`; admin notice still every load. |
| N4 | `style.css` Version → **1.9.18** (`GGAIA_VERSION` follows). |
| N5 | README go-live requires replacing `GGAIA_STRIPE_WEBHOOK_SECRET` with live `whsec_`. |
| N2 (docs) | README: deploy PHP + `entry-submit.js` + `entry-payment.js` together; note `filemtime` cache bust. |
| 21 (docs) | README: counters need InnoDB; not covered by unit suite. |
| Tests | Flat + multi-project legacy refs + pdf_refs precedence covered. |
| N1 (multi) | Staging JS with `projects_detail` and no `ref` + `pdf[]` no longer gets `ggaia_bad_payload`; still deploy PHP+JS together (N2). |

---

## Deferred — do not change unless a new review shows real harm

| ID | Topic | Why deferred |
|----|--------|----------------|
| 6 | Settings date silently discards when key date owns role | Soft disagreement: UI already `readonly` + “Effective from Key date” + Edit link in `inc/settings.php`. Server keep-fallback is intentional ownership. |
| 12 | Duplicate `ggaia_build_key_date_roles` / `ggaia_key_date_role_owner` | Same query/rule, two return shapes; low risk, not launch. |
| 13 | Counter rows never pruned | Slow growth; prune is ops hygiene, not correctness. |
| 14 | No-op `wp_parse_args( …, array() )` in settings sanitize | Cosmetic. |
| 15 | Duplicate counter read then add in payment-intent | Harmless; add is authoritative. |
| 16 | First-use counter insert race | Rare; needs upsert redesign. |
| 18 | Byte-wise `strtolower` on project names | Edge case for non-ASCII case folding. |
| 19 | Admin search `LIKE` on payload | Fine at hundreds of entries. |
| 21 (remainder) | No unit tests for `ggaia_counter_add` / `refund` | Harness has no `$wpdb`; verify on server / document server-only. |
| 22 | Escaping stubs are pass-through | Harness limit, not production. |
| 23 | `test-path` depends on fake `ABSPATH` | Harness quirk. |
| N6 | Draft-id replay returns `access_token` | Noted by Instinct; 32-bit id + per-IP limits; no code change requested. |

---

## Ops / verification Instinct or ops must re-check after deploy

- [ ] Staging redeployed with **PHP +** `entry-submit.js` + `entry-payment.js` together (hashes on `50aefb3`: payment `52e44494…`, submit `4e187bd1…`; re-hash after follow-up commit).
- [ ] Theme version string bumped for build identity (follow-up → 1.9.18).
- [ ] `SELECT ENGINE … ggaia_counters` → `InnoDB`.
- [ ] Live-mode hand proof: `GGAIA_STRIPE_LIVE`, live keys, live `whsec_`, one charge, webhook audit row, refund.
- [ ] Lockout: five fails from IP A; correct password from IP B still works.
- [ ] `php tests/run.php` green before deploy.

---

## Agreement notes (Cursor on Instinct re-review)

- Agree on fixed scorecard and N1–N5.
- Soft disagree on #6 severity (UI indication already present).
- N6 accept-as-is per Instinct.

# Findings

## TC-FULL-039 — requirement mismatch (open dispatch)

The Excel case requires an expired individual offer to be rejected. Actual `OfferAcceptService` accepts an own offer with past `expires_at` while the order search window is still valid. The current `MatchingService` creates offers with `expires_at=NULL` and enforces an order-level five-minute search window. Wrong-owner and cancelled-order requests were rejected. Treat this as a requirement/test-policy mismatch pending confirmation, not an automatic decision to restore a 60-second offer timeout. Evidence: `TC-FULL-039.json`, `TC-FULL-039.stdout.log`.

## TC-FULL-074 — login validation error has no input association

Keyboard Tab and accessible login labels pass. Submitting blank login by keyboard displays an alert, but the alert has no ID and the invalid identifier input has no `aria-describedby`, `aria-errormessage` or `aria-invalid`. The required error association fails. Evidence: `TC-FULL-074.json`, `TC-FULL-074-error.png`.

## TC-FULL-075 — order-linked notification has no target action

The Shipper notification popup renders an order-linked item, but offers only a mark-read button. Clicking the title does not open the linked order or navigate away from offers. Backend read/unread and ownership checks for three roles passed separately; the target-opening step fails. Evidence: `TC-FULL-075.json`, `TC-FULL-075-backend.json`, `TC-FULL-075-target.png`.

## Additional accessibility observation

`#offerSort` in the Shipper offers page has no accessible label. This was found during the broader UI scan. Evidence: `full-ui/summary.json` and `full-ui/shipper-offers-390-empty.png`.

## Original-suite drift retained

- `person3_backend`: Admin file listing omitted the `ADMIN` argument and hit the default Customer role. The supplementary fixture corrects the role and expected privacy error code; the original FAIL remains recorded.
- `shipper_matching`: expects a 60-second individual-offer deadline, whereas current open dispatch uses no per-offer deadline. New matching and real process race checks passed; TC-FULL-039 records the Excel mismatch separately.
- `shipper_policy_workflows`: old fixture adds delivery proof before arrival. Supplementary fixture records actual GPS/arrival first and then passes.
- `person3_upload_http`: old fixture forbids Customer KYC upload, while current onboarding allows it. Adapted multipart checks validate the current contract, proof ownership, MIME/size and filename handling.
- `person3-browser`: old fixture supplies only a masked bank number but current owner editor reads `account_number`. The current dedicated bank browser passed. This legacy browser run remains failed in the raw logs.

Supplementary fixtures are test artifacts under this run folder; application source and Git HEAD were not changed.

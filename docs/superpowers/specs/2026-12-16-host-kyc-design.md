# Host ID check (light KYC)

## Intent
A joiner should feel safer sending money because someone checked who the host is. joinr.ph never holds the money, so the check cannot recover it. It ties the receiving account to a real, identified person.

## Goals
- A host can send a government ID and a selfie holding it, with consent.
- An admin approves or rejects, after comparing the name on every payout account with the ID.
- A joiner sees, where payment options are shown, whether this host was checked, plus a disclaimer.

## Non-goals
- No block on publishing or taking payments for unchecked hosts.
- No paid or automatic KYC service.
- No business-name verification: an account under a name other than the ID holder's is not approved.

## Anti-goals
- Never imply that joinr.ph guarantees, holds or refunds money.
- Never make an ID photo reachable by a public URL.

## Constraints
- Philippine Data Privacy Act: consent is recorded, only admins can open the files.
- No new dependencies.

## Approaches
- A, badge only: least work, but joiners may not notice a missing tick.
- **B, badge plus a note where the joiner pays (chosen):** hosts keep operating and joiners decide knowingly.
- C, no check, no payments: safest, but review speed blocks new hosts.

## Design

### Host side (Payments, Accounts tab)
One "ID check" card with four states: not sent, waiting, verified, rejected (with the reason and a way to send again). The form takes the ID type, an ID photo, a selfie holding the ID and a consent tick. It needs at least one complete payout account first. The host is emailed on approval and rejection.

### Admin side
A "Verify" tab in the admin console with a pending count. Each request shows the two photos beside the host's payout accounts (method, number, account name, QR). Approve sets `host_profiles.verified_at`. Reject needs a reason.

### Data
`host_verifications`: user, status (pending, approved, rejected), ID type, ID path, selfie path, consented at, reason, reviewed by, reviewed at. Files go on the private `local` disk under a folder per host and are streamed only through an admin route.

### Losing the tick
Adding a payout account, or changing an account's method, number, name or QR, clears `verified_at`; the host has to send a new check. Removing an account or switching one off and on does not. This lives in `HostProfile`'s saving hook so no screen can skip it. The host is warned before saving.

### Retention
Rejected photos are deleted at the decision. Approved photos are kept while the host account exists, so there is evidence if a joiner reports a scam, and are deleted with the account.

### What joiners read
On the booking page, beside the payment accounts:
- Checked: "ID checked by joinr.ph. The account names matched their ID."
- Unchecked: "joinr.ph hasn't checked this host's ID. Only send money if you know and trust them."
- Always: "joinr.ph doesn't hold or refund payments. Check the account name in your payment app before you send."

On the public host page, under the payment types, the checked or unchecked line in short form and "joinr.ph doesn't hold payments."

The existing "Verified host" tick on cards and pages is unchanged and now has something that sets it.

## Left to the builder
Layout of the card and the admin tab, using the existing console card look; mail wording; upload limits (images, 5 MB, as for QR codes).

## Deploy
Production needs `migrate`.

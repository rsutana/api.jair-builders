# Security: threat model and OWASP check

For the people who own, run and develop Jair Builders IMS. Checked on 2026-12-28.

**In short:** 22 weaknesses were found and fixed. No way around sign-in, no SQL injection and no cross-site scripting was found. The most important step left is a second factor for the Owner's sign-in.

**How it was checked:** all API routes, sign-in, sales, reports and admin code were read; dependencies were scanned; the production package ran on a local Apache with HTTPS and a real browser; simultaneous requests were fired at MySQL. It was not a penetration test by an outside party, and the live Hostinger account has not been checked. That is what the list in [deploy-hostinger.md](deploy-hostinger.md) is for.

## What is worth protecting

| Asset | If it goes wrong |
|---|---|
| Sales, stock, customer balances | Theft or loss nobody notices |
| Owner PIN and password | Someone approves their own discounts, voids and refunds |
| Costs and margins | Competitors and suppliers learn them |
| Employees' location, mobile numbers, emergency contacts | Privacy breach under the Data Privacy Act |
| Backups (all of the above in one file) | Everything at once |

## Who might attack, and where

| Boundary | Example |
|---|---|
| Internet → sign-in | Password guessing from many addresses |
| Clerk → Owner PIN | Guessing the PIN, reusing an approval, changing the price in the browser |
| Manager → Owner | Resetting the Owner's password, giving themselves permissions |
| Store → store | Reading or changing another store's records |
| Anyone at an unattended counter | Using the session that is still open |
| Typed text → Excel | A customer name that is a formula in the Owner's report |
| Hostinger account → everything | Whoever has it has the database and `.env` |

## Threats and answers (STRIDE)

| | Threat | Answer |
|---|---|---|
| **S**poofing | Guessed password or PIN | Locked for 15 minutes after 5 tries per account and address, 25 per account, 50 per address. Easy PINs refused. Temporary passwords open nothing but the page to replace them |
| | Open session at the counter | Password sign-ins end after 2 hours without activity. Only phones (PIN) stay signed in, for 30 days |
| **T**ampering | Prices or totals changed in the browser | The server works out all money; the browser sends products, quantities and discount percents |
| | Two requests at the same moment | Row locks. Tested on MySQL with 6 to 8 at once: credit limit, payment, refund, void, approval and double posting each count once |
| | Reused approval | Single use, 5 minutes, one clerk, one store |
| **R**epudiation | "I never approved that" | Approvals keep the real amount, reason, clerk and approver. Sign-ins, locks, password and PIN changes, user changes and backup downloads are audited with IP address and browser |
| **I**nformation disclosure | Costs seen by staff | Left out by the server without the *view cost* permission, also in reports, CSV files and sort order |
| | Backups lying around | Deleted after 7 days, downloads audited, passwords and PINs never included |
| | Cached or framed pages | `no-store`, `X-Frame-Options`, Content Security Policy, HTTPS only |
| **D**enial of service | Locking the Owner out on purpose | The lock counts per address, so guesses elsewhere don't lock the Owner until 25 tries |
| | Flooding | Limits per user, stricter for import, export and password changes. A large attack is up to the host |
| **E**levation of privilege | A manager becomes Owner | Nobody can grant permissions or stores they don't have, or change a user or role that has more |

## OWASP Top 10 (2021)

| | Result | Evidence |
|---|---|---|
| A01 Broken access control | Fixed | Permission check in every request class; `EnsureStoreAccess`; `PrivilegeGuard`; `EnsureSecretIsChanged`; `tests/Feature/Stores/StoreAccessTest.php`, `tests/Feature/Security/PrivilegeTest.php` |
| A02 Cryptographic failures | OK | bcrypt for passwords and PINs; HTTPS with HSTS; encrypted sessions; `__Host-`, `Secure`, `HttpOnly` session cookie. Backups are not encrypted, so they are short-lived |
| A03 Injection | Fixed | Bound SQL parameters; no `v-html`; CSP without inline scripts; `CsvWriter` disarms formulas |
| A04 Insecure design | Fixed | Limits on PIN guessing, row locks, server-side prices |
| A05 Security misconfiguration | Fixed | `SecurityHeaders`, `.htaccess`, debug off, development ports on this computer only, versions hidden |
| A06 Vulnerable components | Fixed | `composer audit`: none. `pnpm audit`: 3 moderate, in build and test tools that never reach the browser. Checked weekly in CI, updates by Dependabot |
| A07 Authentication failures | Fixed, 2FA open | See Spoofing above; one message and equal work for known and unknown accounts |
| A08 Integrity failures | OK | Lockfiles, pinned GitHub Actions, idempotent posting |
| A09 Logging and monitoring | Fixed, alerts open | `audit_logs` with IP; `storage/logs/security-*.log` for 90 days. Nobody is alerted automatically |
| A10 Server-side request forgery | Not applicable | The server fetches no address that a user enters |

## Findings

| # | Severity | What was wrong | Now |
|---|---|---|---|
| H1 | High | Packages with known holes, among them a file upload flaw (CVE-2026-149603) and 3 critical ones in web build tools | Updated |
| H2 | High | Docker opened database, Redis, mail and PHP to the whole network (development only) | This computer only; PHP port closed |
| H3 | High | A temporary password worked on the whole API, forever | Opens only the page that replaces it |
| H4 | High | Anyone managing users could take over the Owner's account | Refused |
| M1 | Medium | Unlimited guesses across accounts; anyone could lock the Owner out | Limits per account and address |
| M2 | Medium | "Keep me signed in" lasted 400 days and was on by default, also at the counter | Phones only, 30 days; 2 hours idle elsewhere |
| M3 | Medium | Excel formulas in CSV reports and backups | Disarmed |
| M4 | Medium | Costs and profit visible with only the reports permission | Hidden |
| M5 | Medium | Sign-ins, locks and backup downloads left no trace | Audited and logged |
| M6 | Medium | About 860 PIN guesses a day possible | 15 a day per clerk, then locked until tomorrow |
| M7 | Medium | The approval log kept the amount the browser named | The server's amount |
| M8 | Medium | Backups kept forever | 7 days |
| M9 | Medium | Another cashier's request key returned their sale | Refused |
| M10 | Medium | Simultaneous sales could pass the credit limit (6 of 8 went through), simultaneous payments could be booked 5 times | Once |
| L1 | Low | No security headers | Set on API and pages |
| L2 | Low | A new PIN left other phones signed in | They are signed out |
| L3 | Low | Every user could list roles and permissions | Only who manages users |
| L4 | Low | No general request limits | Added |
| L5 | Low | No automatic check of packages | Weekly in CI |
| L6 | Low | Server versions shown, 100 MB uploads | Hidden, 8 MB |
| L7 | Low | Sign-in accepted a redirect to `//other-site` | Refused |
| L8 | Low | Password reset told which emails have an account, by its message and its speed | One message, mail goes out after the answer |

## What remains

1. **Second factor for the Owner** (next). Someone who learns the Owner's password still gets in from anywhere.
2. **The Owner types the PIN on the clerk's screen.** A dishonest clerk can watch, or alter that computer. Look at the approvals on the dashboard, and change the PIN now and then. Approving on the Owner's own phone would solve it.
3. **Phones can fake their location.** Treat the time clock's location as a hint, not proof.
4. **Shared hosting.** The Hostinger account is the master key: two-factor sign-in, few people, a copy of the backups elsewhere.
5. **Nobody is told about an attack.** Read `security-*.log` weekly, or add a mail alert.
6. **Personal data has no end date.** Locations and IP addresses in time records and the audit log are kept forever. The Philippine Data Privacy Act (RA 10173) asks for a purpose and a retention period, and for telling employees. That is the business owner's decision, best taken with someone who knows the law.
7. **Icons come from `api.iconify.design`** when one isn't built in. It sees the visitor's IP address and the icon's name, nothing else.

## Keep it this way

- New route: permission in the request class, store check for records of a store, a test for who is refused.
- New list: only the fields its table shows. Notes and emergency contacts of a user (`GET /users/{user}`, `manage-users`) and the location, phone and IP address of a punch (`GET /time-records/{entry}`, `TimeEntryPolicy`: `manage-time-records` and a store the user may open) are sent only for the record that is opened.
- New report with costs: `needs_cost` in `ReportService::LIBRARY`.
- New file for download: through `CsvWriter`.
- New secret column: `ExportStoreData::SECRET_COLUMNS`.
- Balance or stock read inside a transaction to decide something: read it with a lock. On MySQL a plain read may show the state from before the lock.
- Check again before every major release, and have an outsider test it once a year.

# rules.md: business rules extracted from the prototype

Source: `validate()`, `validateHub()`, `validateCareer()`, `validateKids()`, `validateConsult()`, payment and hub helpers in `tfn-academy-website-v6.html`.
These rules were client-side only. **The backend must enforce all of them.** Anything not listed here or in AGENTS.md must not be invented; list it as an open question.

## 1. Shared validators

| Rule | Definition |
|---|---|
| Nigerian phone | Strip spaces and dashes, then match `^(\+234\|234\|0)[789][01]\d{8}$`. Normalise to `+234XXXXXXXXXX` on save. |
| Generic phone (hub, careers, consult) | `^\+?\d[\d\s-]{7,16}$` (at least 8 digits) |
| Email | `name@domain.tld`, TLD at least 2 chars |
| Full name | At least 2 words (first and last) where noted below |
| Age | Computed from DOB against today. Valid range 0 to 100. Under 18 = minor |
| Consent | Must be `true`. Store `consented_at`, `consent_version`, IP |
| Message / free text | Minimum lengths stated per form |

Error message tone (keep friendly), examples: "Enter an email address like name@example.com.", "Enter a Nigerian number starting with 07, 08 or 09, or +234.", "Choose one option."

## 2. Application (paid or scholarship)

Fields: `type` (paid | scholarship), `scholarship_code` (if scholarship), `programme_slug`, `starting_point`, `name`, `gender`, `dob`, `guardian_name`, `guardian_phone`, `email`, `phone`, `whatsapp`, `state`, `address`, `education_level`, `current_status`, `heard_about`, `environment`, `motivation`, `supporting_info`, `financial_circumstances`, `document` (file), `consent`.

Validation:
1. Scholarship type requires `scholarship_code`.
2. `programme_slug` required, must be a published programme.
3. `starting_point` required **only if** the programme has 2 levels (Beginner and Advanced). Single-course programmes default to `Beginner`.
4. `name`: 2+ words. `gender`, `state`, `education_level`, `current_status`: required, from lookups.
5. `dob`: required, valid, age 0 to 100.
6. `email`: valid. `phone`: Nigerian phone rule. `whatsapp`: optional; if given must pass Nigerian phone rule; if blank, use `phone`.
7. `address`: required.
8. **If age < 18**: `guardian_name` (2+ words) and `guardian_phone` (Nigerian phone) are required.
9. `environment`: only `inperson` accepted. `remote` must be rejected with a "coming soon" message.
10. `consent`: must be true.
11. If scholarship type: `motivation` min 30 characters, `supporting_info` min 10 characters; `financial_circumstances` min 10 characters when the scholarship has `requires_financial_circumstances = true`.
12. Scholarship eligibility (server-side, see `scholarships.json`):
    - `merit` (Merit Excellence Award): age must be 18 to 30 inclusive.
    - `women` (Women in Tech): gender must be Female.
    - `young` (Young Innovators Bursary): age must be under 18.

Reference codes: paid = `TFN-` + 5 digits; scholarship = `SCH-` + 5 digits. Unique, collision-safe.

Suggested status lifecycle (enforce transitions in an Action):
- Paid: `submitted` -> `awaiting_payment` -> `paid` -> `enrolled`; side exits `withdrawn`, `expired`, `rejected`.
- Scholarship: `submitted` -> `under_review` -> `assessment_pending` -> `assessed` -> `awarded` | `declined`.

## 3. Scholarship maths and decision

- `coverage_kobo = round(course_fee_kobo * percent / 100)`; `balance_kobo = course_fee_kobo - coverage_kobo`.
- After submission: applicant receives the aptitude test link (about 45 minutes), then a decision within **5 working days** (skip Saturday and Sunday). Store `decision_due_at`.
- Awarded 100%: no payment needed, goes straight to enrolment. Awarded partial: balance is paid by the normal payment flow.
- Only holders of `scholarship-applications.decide` can award or decline.

## 4. Payments

- Course fee: `15,000,000` kobo (NGN 150,000) for every programme by default. Overridable per cohort. Fee is data, never hardcoded.
- Methods: `online` (gateway) and `transfer`.
- **Discount**: percent = `round(fee * pct / 100)`; flat = `min(flat, fee)`. `due = max(0, fee - discount)`.
- Promo code lookup is case-insensitive and trimmed. Messages: empty -> "Enter a discount code."; unknown/expired -> "That code isn't valid or has expired."
- **Bank transfer**:
  - On choosing transfer, create a payment with `expires_at = now + 30 min` and a unique narration like `TFN-12345`. Response includes bank name, account name, account number, amount, narration, and seconds remaining.
  - "I've made the transfer" only moves the payment to `awaiting_verification`. It never marks it paid. Finance (`payments.confirm-transfer`) or an automated bank/gateway match confirms.
  - If the window expires unpaid, status becomes `expired` and any held seat is released. The user can request a new window (new narration, new expiry).
- **Online**: gateway initialises a transaction; only a verified webhook (and/or server verify call) marks it paid. Webhooks are idempotent.
- On paid: application -> `paid`, seat converted from reserved to taken, receipt generated (PDF), confirmation sent with the cohort WhatsApp community link, admissions notified.
- Receipt contains: reference, date, applicant name/email/phone, programme, starting point, training location, fee, discount, amount paid, method, status.

## 5. Seats and cohorts

- A cohort belongs to a programme and has `seats_total`, `seats_reserved`, `seats_taken`. `seats_available = total - reserved - taken`.
- Public programme data exposes `seats_available`. The UI shows "filling fast" when below 8.
- Reserve seats inside a transaction with a row lock. Return 409 when there are none left.
- Cohort dates, durations and fees are **not stated anywhere in the prototype on purpose**; they are entered by admissions as data.

## 6. Kids & Teens registration

Required: parent name (2+ words), child first name, email, Nigerian phone, age group (`Kids (7 to 12)` or `Teens (13 to 17)`), programme of interest (from `kids-and-corporate.json`), consent. No minimum age policy. Notify admissions.

## 7. Hire-talent consultation

Required: name, company, email, generic phone, `need` (a programme short name or "Not sure yet"), engagement type, budget range (from `hub.json` budget list), message min 10 chars. Optional `talent_code` reference. Assignable to staff; statuses `new`, `contacted`, `matched`, `closed`.

Talent profiles are public only when published **and** consent is recorded.

## 8. Careers application

Required: role (a role code or `general`), name 2+ words, email, generic phone, message min 10 chars. Optional: link, CV (PDF, DOC, DOCX; private storage; 5 MB limit).

## 9. Contact message

Required: name, email, topic (from lookups), message min 10 chars.

## 10. Corporate training proposal

The prototype routes this through the contact form with topic "Corporate training" and a prefilled template: Organisation, Industry, Team size, Training focus, Preferred format (on-site or online). Build a dedicated endpoint with those as real fields plus contact name, email, phone. Statuses in `kids-and-corporate.json`.

## 11. TFN Hub booking

Spaces, capacity and prices: `hub.json`.

Validation:
1. `space` required. `plan` required: hourly, daily, monthly or annual. **Flexi desk has no hourly plan.**
2. `start_date` required, not in the past.
3. `start_time` required. The hub closes at **18:00**.
   - Hourly: `start_time + hours` must be <= 18:00.
   - Other plans: `start_time` must be before 18:00.
4. `units` (duration) between 1 and the plan max: hourly 10, daily 30, monthly 12, annual 5.
5. `guests` between 1 and the space capacity.
6. `name`, `email`, generic `phone` required.

Computation:
- **End date**: hourly = start date; daily = start + (units - 1) days; monthly = start + units months minus 1 day; annual = start + (units x 12) months minus 1 day. When adding months, clamp to month end (e.g. 31 Jan + 1 month = 28/29 Feb) before subtracting the day.
- **End time**: hourly = start_time + units hours; otherwise 18:00.
- **Seats** = `guests` for the flexi desk, otherwise 1.
- **Total** = `price_kobo(space, plan) x units x seats`. Server computes; the client value is ignored.
- Booking is a **request**; the hub team confirms. Prevent overlaps that exceed capacity. Status `requested` -> `confirmed` | `cancelled` -> `completed`. Reference `HUB-` + 5 digits.

## 12. Certificate verification

Public lookup by number, trimmed and uppercased. Returns number, holder name, programme, level, status (and issue date). Anything else is not exposed. Invalid input returns a friendly "We couldn't verify that number" response with a 404. Throttle to 10/min per IP. Revoked certificates return `status: revoked`.

## 13. Blog

Public list supports category filter and text search across title, excerpt and category. The first result is "featured" on the unfiltered list (UI concern only). Body is structured blocks (`paragraph`, `heading`, `list`).

## 14. Programme search

Public search `q` is case-insensitive and matches across: name, tagline, tags, tools text, certifications, module names and module descriptions. Filter by category.

## 15. Programme recommender (optional)

The prototype ranks 3 programmes from two answers (interest and technical level). Optional endpoint `POST /programmes/recommend`. Interest maps to programme slugs; the technical preference is 0 (creative/people), 1 (mixed), 2 (very technical). Score = 3 + bonus for position in interest list (0.4 down to 0.1) if matched, plus `2 - |tech_level_of_programme - preference|`. Return top 3. Mapping tables are in the prototype (`INT_MAP`, `TECH`); treat as low priority.

## 16. Open decisions to treat as assumptions (from the prototype's review notes)

- OD-03 programme content needs expert review and certification availability checks.
- OD-04 single fee, gateway, promo codes, bank details, 30-minute window and WhatsApp link are placeholders.
- OD-05 testimonials, talent, blog and certificates are sample content.
- OD-09 online learning is "coming soon".
- OD-10 hub prices, seat counts and booking ownership are placeholders.
- OD-14 three scholarships (Young Innovators, Access & Inclusion, Career Switcher) are draft additions.

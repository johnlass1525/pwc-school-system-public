# Accounting Module: Fees & Assessment

Code: `app/Modules/Accounting`, migrations: `database/migrations/accounting`, tests: `tests/Feature/Accounting`.

## Enrollment flow (from the school)
1. **Admission → Registration**: create the student, with course and curriculum.
2. **Downpayment or promissory note (PN)**: the cashier takes the downpayment on **Payment**, choosing the term
   ("downpayment before enrollment"), or a **Promissory note** is filed for the term.
3. **Registrar → Enrollments**: enroll. Enrollment is refused without a downpayment of at least the smallest scheme
   downpayment of the school year (2,500.00 for 2026-2027), or an active PN for that term. The enrollment form shows
   the status. On enrolling, the term's downpayments move onto the new enrollment's account.
4. **Assessment**: assess the enrollment. Print the **Certification of Registration** (the assessment printout).
5. Payments, adjustments (grants such as "Personnel TF Privilege, 100% of tuition") and the ledger follow.

The rule is `config('fees.require_downpayment')` (env `FEES_REQUIRE_DOWNPAYMENT`, default on; off in phpunit.xml
except in tests/Feature/Accounting/EnrollmentFlowTest.php).

## Pages
The sidebar has two groups right after **Admission**, following the old system's menu:

| Group | Page | What it does |
|---|---|---|
| Fees & Assessment | **Assessment** | Assess an enrollment: tuition, miscellaneous, other charges, other school fees, school facilities fees, payment scheme, installments. Prints the Certification of Registration. |
| | **Payment** (cashier) | One official receipt (OR): downpayment before enrollment, payment on account (assessed fees, back accounts) and/or non-tuition sales. Cash, check or card / e-pay. Prints the OR. |
| | **Promissory notes** | PN no. (PN-YYYY-NNNN), student, term, amount promised, pay-by date, reason, approved by. Active / settled / cancelled. |
| | **Official receipts** | Every OR, filter by date, method, cashier, status. Re-print OR, cancel OR (reason required). |
| | **Fee adjustments** | Discounts, scholarships / grants (amount or percent of tuition), added charges and refunds on a term account. |
| | **Student ledger** | Like the old ledger page: SY-term, student ID, show ledger from start, only tuition / only non-tuition. Rows: Date, Particulars, Collected by, Debit, Credit, Balance, with OLD ACCOUNTS (earlier terms' balance). Print ledger. |
| | **Daily cash collection** | Payments of a day (or range) by cashier and method, cancelled ORs shown apart. PDF. |
| Fee maintenance | **Fees** | Set up **per course / strand**: filters on top (School year, Course / strand, Year level, Semester), then tabs Tuition fees, Miscellaneous fees, Other charges (hands-on / subject fees are other charges linked to a subject), Other school fees, School facilities fees. Rows grouped by year level ("All year" first) with totals, and columns as the old Other Charges Maintenance page: fee, charge type, sem, charged to (new / old / returnee), once, foreign, yearly, optional. "All courses (default list)" in the course filter = fees with no course. New fee takes the filtered course / level / semester; fee names can be picked from existing ones. Actions: **Copy fees from another course** (or from the default list, chosen categories, optional % change; fees the course already has are skipped), row **Copy**, **Print list** (PDF like the old "List of miscellaneous fees / other charges" of a course), and "Copy all fees to another school year". |
| | **Excluded subjects** | Subjects whose units are not charged tuition. |
| | **Payment schemes** | Per school year: tuition discount %, downpayment upon enrollment, installments after the downpayment (label, due date, share). |

## Certification of Registration (assessment printout)
Same layout as the old system's: school, department (+ EVENING), semester and SY, student ID / name / type (New,
Old, Transferee...), course / major, year level, gender; subjects with schedule, section / room, lec/lab units, units
taken, total load units; FEE DETAILS (tuition, each miscellaneous fee, each other charge, totals, total assessment,
discounts availed, total balance due); PAYMENT DETAILS (payment mode, amount paid, first payment's date, type and OR
no., then the remaining installments = balance due split by the scheme's shares); advised by / printed by.
Page 2: registration confirmation with the refund rules (`pdf/partials/registration-confirmation.blade.php`).

## Data
- `fees`: school_year, category, name, basis (per_unit, fixed = "per type", per_subject = hands-on), amount `decimal(12,2)`,
  optional department / program (course) / grade level / `term_type` (semester) (blank = all), subject (hands-on fees),
  parameters `charge_to` (new / old / returnee, blank = all), `foreign_only`, `yearly` (charged once a year),
  `charged_once` (once even if several of its subjects are taken), `is_optional`, `counts_as_tuition`, is_active, remarks.
- `assessments.optional_fee_ids`: optional fees ticked for that assessment (kept on re-assess).
- `fee_excluded_subjects`: school_year + subject + reason.
- `payment_schemes`: school_year, name, tuition discount %, downpayment, installments (label, due date, share).
- `assessments` (one per enrollment) with `assessment_lines` and `assessment_installments`.
- `fee_adjustments`: enrollment, type (discount, scholarship, charge, refund), description, amount, percent of tuition (optional), reason, by.
- `payments` (ORs): OR no. (unique), student, paid_on, method, check no./bank/date, card reference, payer, total,
  received_by, status (valid / cancelled with reason, by, when).
- `payment_lines`: payment, kind (downpayment, account, other), term, enrollment (set once enrolled; null for
  non-tuition sales), description, amount.
- `promissory_notes`: pn_no, student, term, amount, promised_on, reason, approved_by, status, created_by.
- All money is `decimal(12,2)`; fees, schemes, assessments, adjustments, payments and PNs are audited.

## Rules
- **Which fees apply.** Department, course, grade level and semester blank or matching. **Per-course lists:** a course
  with any active fee of its own in a category (school year) is charged only its own fees in that category; a course
  without its own fees there gets the "All courses" fees. For the same category + name (+ subject) the most specific
  wins (program > grade level > department > all).
- **Parameters.** Only new enrollees = no earlier enrollment here and not a returnee; only old students = enrolled here
  in an earlier term; only returnees = entry status Returnee. Foreign only = nationality set and not Filipino. Yearly =
  skipped when the same fee name was assessed on an earlier term of the same school year. Charged only once = one line
  even when several of its subjects are carried. Optional = charged only when ticked on the Assessment page.
- **Tuition units** = units carried (dropped / withdrawn left out), minus excluded subjects.
- **Scheme discount** = percent of the tuition (tuition fees plus fees set as tuition).
- **Installments**: the scheme's downpayment first, then the rest by the installment shares (last takes the rounding).
  The Certification of Registration shows the *remaining* schedule: the current balance due split by the shares.
- Re-assessing replaces the lines and installments; payments and adjustments stay.
- **Balance of a term account** = assessment net + charges + refunds - discounts - scholarships - valid payments on
  that account (downpayments included). Negative = overpayment.
- **Non-tuition sales** (e.g. "Sales (Non-Food)") are charged and paid on the same OR: on the ledger as a debit then
  the OR's credit, so the balance doesn't change. They are filed under the chosen term, else the latest enrollment's.
- Paying on account goes to the oldest term with a balance first unless a term is chosen; more than the balance is
  refused. A term not enrolled yet (or enrolled but not assessed) takes a downpayment of any amount.
- A cancelled OR keeps its number, drops out of the ledger balance and collection totals, and needs a reason.
- OR number defaults to the last numeric OR + 1 and can be typed (pre-printed booklets); it must be unique.

## Permissions (`fees.*`)
- `view`, `setup` (fee maintenance), `assess`, `collect` (payments, re-print ORs), `adjust`, `cancel` (ORs),
  `promissory` (promissory notes).
- Roles: cashier = view, collect, promissory; accountant = all; registrar = view, assess; school head = view.

## Fee table loaded (database/seeders/FeeTable20262027Seeder.php)
College 2026-2027 from the old system's Certification of Registration (BSIT 1st year evening, 1st semester,
19,797.00): tuition 550.00/unit (BSIT), 15 miscellaneous fees (3,390.00), other charges incl. BSIT membership,
PSITS, program fee, and subject fees (ITCC 001 2,150.00; GECC 002 150.00; GEPE 001 Fitness Center 400.00).
Scheme "Installment": downpayment 2,500.00, then Prelim / Midterm / Finals equal.
The seeder loads this list as the own list of each BSIT program. In the live database (2026-12-01 migration) each
course that already had fees of its own in a category got a copy of the default list for that category, so totals did
not change; BSIT miscellaneous fees still come from the default list until BSIT gets its own.
**BSIT (regular) 2026-2027** (`database/seeders/BsitFees20262027Seeder.php`, loaded 2026-12-01), from the old
system's "List of miscellaneous fees / other charges 2026-2027, BSIT": its own miscellaneous list (15 fees, 5,877.00)
and other charges (21 general, 4th year Alumni / Graduation 1st sem, 5th year Retreat, 33 hands-on fees linked to
subjects), with the old list's parameters (yearly, only new, only foreign, 1st sem). BSIT - EP keeps the evening list.
Hands-on fees whose subject isn't in the subject list yet are not loaded (`SKIPPED_HANDS_ON`: Advance Computer, Advance
Database Systems 1/2, Contact Center, Database Management 2, Final Defense - Research 2, Final Defense Fee, Introduction
to Computer Education, Proposal Defense Fee (SAD), Proposal Defense Fee: Capstone Project, Proposal Defense: Software
Engineering, Systems Analysis and Design, Visual Graphics and Computer Animation).
**To confirm:** amounts read from a screenshot (check against the printed list); Fitness Center Fee = GEPE 001 / 2 =
GEPE 002 and Introduction to HCI = ITPC 021 (matched by name); the cash payment discount.

## Not built yet (from the old system menu)
Variable load rate, below-minimum-enrollees surcharge, enrollment date parameter (late fee), post charges in bulk,
cash deposit, old student account management (importing old balances), school facilities ledger,
listing for examination (exam permits by installment paid), chart of accounts and journal entries.

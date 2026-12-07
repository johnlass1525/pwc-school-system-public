# Accounting Module: Fees & Assessment

Code: `app/Modules/Accounting`, migrations: `database/migrations/accounting`, tests: `tests/Feature/Accounting`.

## Enrollment flow (from the school)
1. **Admission → Registration**: create the student, with course and curriculum.
2. **Downpayment or promissory note (PN)**: the cashier takes the downpayment on **Payment**, choosing the term
   ("downpayment before enrollment"), or a **Promissory note** is filed for the term.
3. **Enrollment → Advising & Scheduling → Advise a student**: enroll. Enrollment is refused without a downpayment of at least the smallest scheme
   downpayment of the school year (2,500.00 for 2026-2027), or an active PN for that term. The enrollment form shows
   the status. On enrolling, the term's downpayments move onto the new enrollment's account.
4. **Assessment**: assess the enrollment. Print the **Certification of Registration** (the assessment printout).
5. Payments, adjustments (grants such as "Personnel TF Privilege, 100% of tuition") and the ledger follow.

The rule is `config('fees.require_downpayment')` (env `FEES_REQUIRE_DOWNPAYMENT`, default on; off in phpunit.xml
except in tests/Feature/Accounting/EnrollmentFlowTest.php).

## Pages
The sidebar has the **Fees & Assessment** menu right after **Admission**, following the old system's menu. **Fee maintenance** (Fees, Excluded subjects, Payment schemes, Fee adjustment types) is a dropdown inside it, like Payment, no longer a menu of its own (user request 2026-12-03; `App\Support\Filament\SidebarSection`). The pages:

**Fees & Assessment > Payment** is a dropdown (a sub module, styled like Edtr: click to open or close, open while one of its pages is shown, pages listed without tree dots) with its pages in the old system's PAYMENT order (user decisions 2026-12-02, `App\Modules\Accounting\Filament\PaymentMenu`; the dropdown is the shared sidebar section view, turned on by the `data-sidebar-section` attribute):

| Under Payment | Opens |
|---|---|
| **Assessed Fees (Enrollment)** | The Payment (cashier) page below (title "Assessed fees (Enrollment)", still at `/admin/payment`). |
| **Installment Fees** | Pay the remaining balance of an assessed term. Shows each term with a balance and its installment schedule (downpayment, then the scheme's installments; added charges as one more row): amount, paid, remaining, status Paid / Due / Not yet due. Payments and later discounts are applied to the installments in order. Pick the term, the amount defaults to what is due now (or the next installment), then the OR. `InstallmentService`. |
| **Other School Fees** | Pick the **school year and semester** the fees are for (starts on the student's level default: the current semester for College, the Full year for Pre-Nursery to Grade 10 and Senior High; only the terms the level enrolls in are listed; saved on each OR line). Pay fees from that school year's list of other school fees (books, uniforms, tours, IDs...): add fees, quantity, amount (list price × qty; fees listed at ₱1.00 / ₱0.00 have the amount typed in), one OR with a line per fee (non-tuition). `OtherSchoolFeeService`. Non-tuition payments always carry a semester (the one paid for, else the student's latest enrollment, else the default term for the level), and show on that term's **Student ledger** (a debit and the OR that paid it) and on the **Assessment** page under **Other fees paid this term**; they are not part of the term balance (`LedgerService::otherPayments`). The list is the Other school fees of Fees setup marked **Paid at the cashier when needed** (`fees.pay_at_cashier`), which are never assessed. 2026-2027: 412 fees from the old system's list (E:\OTHER SCHOOL FEES.pdf, `database/data/other-school-fees-2026-2027.csv`, `OtherSchoolFees20262027Seeder`); 258 are listed at ₱1.00 and 18 at ₱0.00. |
| **Check Payment Mgmt** | Official receipts filtered to check payments. |
| **Credit Card/E-Pay Mgmt** | Official receipts filtered to card / e-pay payments. |
| **Fee Adjustments** | Fee adjustments. |
| **Modifications** | Payment modification (moved here from Fee maintenance). |
| **Cancel OR** | Official receipts filtered to valid ORs (Cancel OR action); shown only with `fees.cancel`. |
| **Re-print OR** | Official receipts (all), with Re-print OR. |
| **Re-print Student Assessment** | The Assessment page (Print assessment). |

Each entry shows only to users who may open its page; the Payment menu shows when at least one does. Installment Fees and Other School Fees use the same access as Assessed Fees (Enrollment) (cashier, `fees.collect`). Not built yet from the old menu: Multiple Payment, Tuition-NonTuition Payment, School Facilities Fees, Back Accounts, Educational Plans, Refund/Debit/Credit.

| Group | Page | What it does |
|---|---|---|
| Fees & Assessment | **Assessment** | Assess an enrollment: tuition, miscellaneous, other charges, other school fees, school facilities fees, payment scheme, installments. Prints the Certification of Registration. |
| | **Payment** (cashier) | One official receipt (OR): downpayment before enrollment, payment on account (assessed fees, back accounts) and/or non-tuition sales. Cash, check or card / e-pay. Prints the OR. |
| | **Promissory notes** | PN no. (PN-YYYY-NNNN), student, term, amount promised, pay-by date, reason, approved by. Active / settled / cancelled. |
| | **Official receipts** | Every OR, filter by date, method, cashier, status. Re-print OR, cancel OR (reason required). |
| | **Fee adjustments** | As the old Fee adjustments page: student, school year, semester (shows name, course / major, year); pick the **Fee adjustment type** (or type a percent): a discount / scholarship is only a **percent** of the tuition fee or of tuition + miscellaneous fees, and the amount is worked out from the saved assessment (the term must be assessed). Shows tuition fee, miscellaneous fee, total tuition fee, discount (with this one), total amount payable, and warns when the student already has a discount. Added charges and refunds are still an amount. |
| | **Student ledger** | Like the old ledger page: SY-term, student ID, show ledger from start, only tuition / only non-tuition. Rows: Date, Particulars, Collected by, Debit, Credit, Balance, with OLD ACCOUNTS (earlier terms' balance). Print ledger. |
| | **Daily cash collection** | Payments of a day (or range) by cashier and method, cancelled ORs shown apart. PDF. |
| Fee maintenance | **Fees** | Two pages under **Fee maintenance > Fees** (user request 2026-12-07): **College** (College fees, College courses and year levels) and **BED / SHS** (Preschool, Elementary, Junior High and Senior High fees, SHS strands and grades), so each is created, edited and checked on its own. A fee shows on the page of its department (or its course's / year level's); fees for all departments (no department, course or year level, e.g. the cashier's other school fees) show on both. A new fee on the College page is a College fee; on BED / SHS the department is required. Course filters, copy and Print list use only the page's courses (the default list printout is the page's). On each page: set up **per course / strand**: filters on top (School year, Course / strand, Year level, Semester), then tabs Tuition fees, Miscellaneous fees, Other charges (hands-on / subject fees are other charges linked to a subject), Other school fees, School facilities fees. Rows grouped by year level ("All year" first) with totals, and columns as the old Other Charges Maintenance page: fee, charge type, sem, charged to (new / old / returnee), once, foreign, yearly, optional. "All courses (default list)" in the course filter = fees with no course. New fee takes the filtered course / level / semester; fee names can be picked from existing ones. Actions: **Copy fees from another course** (or from the default list, chosen categories, optional % change; fees the course already has are skipped), row **Copy**, **Print list** (PDF like the old "List of miscellaneous fees / other charges" of a course), and "Copy all fees to another school year". |
| | **Excluded subjects** | Subjects whose units are not charged tuition. |
| | **Payment schemes** | Per school year: tuition discount %, downpayment upon enrollment, installments after the downpayment (label, due date, share). |
| | **Fee adjustment types** | (Old "List of fee adjustment".) The discounts and scholarships to choose on Fee adjustments: name, sub-assistance, discount or scholarship, **percent or fixed amount (Php)**, discount on (tuition fee / misc fee / tuition + misc / tuition + misc + other charges), all semesters, active. Also created with **New adjustment type** on Fee adjustments. Loaded: the 30 types of the old list's page 1 (`FeeAdjustmentTypesSeeder`); pages 2-3 still to add. |
| | **Payment modification** | Old system's "Payment modification main page": only for errors in payment encoding. Pick the OR (or **Modify** on Official receipts), then: change amount paid (per line, up to the term's balance; OR total follows), date of payment (not future), payment mode (full or installment = the term's payment scheme; re-assesses), payment school year information (moves a line to another term: an enrolled + assessed term is paid on account, otherwise it becomes that term's downpayment), OR number (downpayment ORs; cashier operation), payment schedule information (which installment the payment is for, printed on the OR), payment info (cash / check / card details), OR number (any OR; needs `fees.cancel`). Each change needs a reason and is listed in the modification history. Cancelled ORs can't be changed. |

## Certification of Registration (assessment printout)
Same layout as the old system's: school, department (+ EVENING), semester and SY, student ID / name / type (New,
Old, Transferee...), course / major, year level, gender; subjects with schedule, section / room, lec/lab units, units
taken, total load units; FEE DETAILS (tuition, each miscellaneous fee, each other charge, totals, total assessment,
discounts availed, total balance due); PAYMENT DETAILS (payment mode, amount paid, first payment's date, type and OR
no., then the remaining installments = balance due split by the scheme's shares); advised by / printed by.
Page 2: registration confirmation with the refund rules (`pdf/partials/registration-confirmation.blade.php`).

## Data
- `fees`: school_year, category, name, basis (per_unit, fixed = "per type", per_subject = hands-on), amount `decimal(12,2)`,
  optional department / program (course) / grade level / `term_type` (semester) (blank = all), hands-on `subject_category`
  (charged for each carried subject of that category, ignoring case / extra spaces) or one `subject` instead,
  parameters `charge_to` (new / old / returnee, blank = all), `foreign_only`, `yearly` (charged once a year),
  `charged_once` (once even if several of its subjects are taken), `is_optional`, `counts_as_tuition`, is_active, remarks.
- `assessments.optional_fee_ids`: optional fees ticked for that assessment (kept on re-assess).
- `fee_excluded_subjects`: school_year + subject + reason.
- `payment_schemes`: school_year, name, tuition discount %, downpayment, installments (label, due date, share).
- `assessments` (one per enrollment) with `assessment_lines` and `assessment_installments`.
- `fee_adjustments`: enrollment, educational assistance, type (discount, scholarship, charge, refund), description, amount (for discounts / scholarships = percent × basis), percent, basis (tuition / tuition_misc), reason, by.
- `educational_assistances` (fee adjustment types): name, sub_assistance, type, percent or fixed_amount, basis (tuition, misc, tuition_misc, tuition_misc_other), all_semesters, is_active (soft deletes, audited). A fixed amount is capped at the fees it is on; "other charges" = everything in the assessment except tuition and misc.
- `payments` (ORs): OR no. (unique), student, paid_on, method, check no./bank/date, card reference, payer, total,
  received_by, status (valid / cancelled with reason, by, when).
- `payment_lines`: payment, kind (downpayment, account, other), term, enrollment (set once enrolled; null for
  non-tuition sales), description, amount.
- `promissory_notes`: pn_no, student, term, amount, promised_on, reason, approved_by, status, created_by.
- `payment_modifications`: payment, enrollment, operation, old / new values, reason, user (not editable).
  `payments.schedule`: which installment the payment is for (e.g. Prelim).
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
  `promissory` (promissory notes), `modify` (Payment modification; accountant).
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
and other charges (21 general, 4th year Alumni / Graduation 1st sem, 5th year Retreat, and all 46 hands-on fees tied to
the old list's subject categories), with the old list's parameters (yearly, only new, only foreign, 1st sem). BSIT - EP
keeps the evening list (its 3 hands-on fees are tied to single subjects: ITCC 001, GECC 002, GEPE 001).
Categories as in the college subject listing: "Net Working 1" there is "Networking 1"; "Advance Database Systems 2" and
"Research 2" have no subjects yet.
**To confirm:** amounts read from a screenshot (check against the printed list); the cash payment discount.

**Tuition 2026-2027** (`database/seeders/TuitionFees20262027Seeder.php`, loaded 2026-12-01) from the old system's
lists (E:\TUITION FEE.pdf, E:\TUITION FEE BED.pdf):
- College: all 93 rows (66 course codes) in `database/data/tuition-college-2026-2027.csv`. "All courses" College tuition
  791.03 per unit (regular rate). Courses in the system get their own tuition when their code matches (ignoring case /
  spaces; a course without its own row takes its majors' rate): BSIT 791.03, BSEd 791.03, BSIT - EP per year level
  550 / 500 / 450 / 400 / 350. Evening / WkC courses not yet in the system need their own rows: re-run the seeder after
  adding them. DPS-FT / HRST / TMST have a total tuition (38,310 / 38,195 / 38,620).
- Basic ed: yearly tuition per grade level for all strands (Pre-Nursery / Nursery / Kinder 35,473; Grade 1-6 34,628; Grade 7-10
  35,534; Grade 11-12 36,301), set "charged once a year" so Senior High pays it on the first semester enrolled. Senior
  High students marked "From a public school" pay the (Public) rate: Grade 11 16,037, Grade 12 15,779 (fee parameter
  "Only students from a public school"; a fee for some students wins over the same fee for everyone).
- One rate per grade level for everyone (decided 2026-12-01): Pre-Nursery (grade level added) 35,473; the old list's
  Sunday High (7,600) and Ciudades (34,374 / 34,628) rates are not used. The 2027-2028 copy still has the old BSIT
  tuition (550).

**Basic ed miscellaneous fees 2026-2027** (`database/seeders/BedMiscFees20262027Seeder.php`, loaded 2026-12-01) from
E:\MISC FOR BED.pdf, kept in `database/data/misc-bed-2026-2027.csv` (491 fees): Pre-Nursery to Grade 10 (e.g. Grade 1
16,916.25; Grade 10 23,537.00) and Grade 11 "Academics" / "Tech Pro" (the same list, 10,781.00) with its "(Public)"
list (5,710.00). As decided by the school: the other Grade 11 / 12 lists (ABM, HUMSS, STEM, TVET, HE, ICT, IA, Arts and
Design), Sunday High and Ciudades are not used. The PDF has no Grade 12 "Tech Pro" / "Academics" lists, so Grade 12 has
no miscellaneous fees yet. Loaded as the "All courses" list per grade level (all strands), charged once a school year;
"Foreign Students Fee" only for foreign students; SUM = summer only. Senior High: the regular list only for students
from a private school (fee parameter "Only private school students"), the (Public) list only for
students from a public school.

**Senior High fees per strand** (2026-12-01): Grade 11 / 12 tuition and miscellaneous fees are the own list of each
active strand (Academics, Tech Pro), not the "All courses" list; the regular rows are "Only students not from a public
school students" and the (Public) rows "Only public school students". On the Fees page the **Year level** dropdown lists
Senior High as "Grade 11 - Academics", "Grade 11 - Tech Pro", "Grade 12 - Academics", "Grade 12 - Tech Pro" (filter value
"{level id}-{program id}"; choosing one also picks the strand); group headings and the subheading say the strand too.

## Not built yet (from the old system menu)
Variable load rate, below-minimum-enrollees surcharge, enrollment date parameter (late fee), post charges in bulk,
cash deposit, old student account management (importing old balances), school facilities ledger,
listing for examination (exam permits by installment paid), chart of accounts and journal entries.

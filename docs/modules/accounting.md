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
| Fee maintenance | **Fees** | Two pages under **Fee maintenance > Fees** (user request 2026-12-07): **College** (College fees, College courses and year levels) and **BED / SHS** (Preschool, Elementary, Junior High and Senior High fees, SHS strands and grades), so each is created, edited and checked on its own. A fee shows on the page of its department (or its course's / year level's); fees for all departments (no department, course or year level, e.g. the cashier's other school fees) show on both. A new fee on the College page is a College fee; on BED / SHS the department is required. Course filters, copy and Print list use only the page's courses (the default list printout is the page's). On each page: set up **per course / strand**: filters on top (School year, Course / strand, Year level, Semester), then tabs Tuition fees, Miscellaneous fees, Other charges (hands-on / subject fees are other charges linked to a subject), Other school fees, School facilities fees. Rows grouped by year level ("All year" first) with totals, and columns as the old Other Charges Maintenance page: fee, course (code:::major, "All courses" for the default list; beside the fee name since 2026-12-11), charge type, sem, charged to (new / old / returnee), once, foreign, yearly, optional. "All courses (default list)" in the course filter = fees with no course; the filter starts blank = the fees of every course of the page, told apart by the Course column (always shown), "All courses" first in each year level, then by course code (2026-12-11). Year level subtotals count only that year level's fees. New fee takes the filtered course / level / semester; fee names can be picked from existing ones. Actions: **Copy fees from another course** (or from the default list, chosen categories, optional % change; fees the course already has are skipped), row **Copy**, **Print list** (PDF like the old "List of miscellaneous fees / other charges" of a course), and "Copy all fees to another school year". |
| | **Tuition list** | Fee maintenance > Fees > **Tuition list** (user request 2026-12-11; also the **Tuition list** button on College fees): the old "List of tuition fee for <school year>". Every College course (code, `:::major`), regular and evening (EVENING tag; filter All / Regular / Evening, course search), with Fee Type (Per unit / Total tuition), Compute Per Hr?, ALL and 1st to 6th Year. A course's tuition = its own Tuition fees without a semester / charge-to parameter; courses without any show in italics with the "All courses" rate. **Edit** (fees.setup) sets one rate for all years or a rate per year level (other tuition rows of the course are removed, all blank = use the default list; audited) (`TuitionListService`). **Print list**: the same table as a landscape PDF, only courses with their own tuition. |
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
- College synced with E:\TUITION FEE1.pdf (regular and evening courses, 2026-12-11): same rates as the first list. Added
  the missing BSIT (791.03), BSIT - EP (550 / 500 / 450 / 400 / 350) and BFA FD - WkC 5th year (350: a major's row takes
  the year levels it leaves blank from the course's own row). `loadCollege()` reloads only the college tuition. DPS
  total tuition is kept for all year levels (the new list shows it in the 1st Year column; these are no-enrollee
  diploma courses, and a year without its own tuition would fall back to 791.03 per unit).
- Basic ed: yearly tuition per grade level for all strands (Pre-Nursery / Nursery / Kinder 35,473; Grade 1-6 34,628; Grade 7-10
  35,534; Grade 11-12 36,301), set "charged once a year" so Senior High pays it on the first semester enrolled. Senior
  High students marked "From a public school" pay the (Public) rate: Grade 11 16,037, Grade 12 15,779 (fee parameter
  "Only students from a public school"; a fee for some students wins over the same fee for everyone).
- One rate per grade level for everyone (decided 2026-12-01): Pre-Nursery (grade level added) 35,473; the old list's
  Sunday High (7,600) and Ciudades (34,374 / 34,628) rates are not used. The 2027-2028 copy still has the old BSIT
  tuition (550).

**College miscellaneous fees 2026-2027** (`database/seeders/CollegeMiscFees20262027Seeder.php`, loaded 2026-12-11) from
the old system's "List of miscellaneous fees for 2026 - 2027", one page per course (E:\MISC FOR TED.pdf, 120 pages), in
`database/data/misc-college-2026-2027.csv`. Before this, College had only the "All courses" list with the evening
amounts (3,390.00), so regular students were charged the evening list; BSIT's own list from 2026-12-01 was gone.
- "All courses" College list: the pages without a course (22 fees, 5,635.00), used by courses without a page of their own: DP-DAA / FD /
  HRT / PA, TVET-COK and TVET-DP-* use it.
- Each course whose name (and major) matches a page has that page as its own list: 45 regular courses 15 fees 5,877.00
  (Registration 415, Library 695, Energy 695, Development 550, Internet 500, ...); 37 evening / weekend courses 15 fees
  3,390.00 (Registration 415, Flexible Learning 450, Energy 440, Library 405, ...); TVET / certificate courses 7 fees
  1,382.00; BSEntrep DB LIT and BSIT SE LIT 24 fees 7,191.00; BSIT SA LIT 4 fees 980.00; DPS-FT / HRST / TMST 700.00
  (350 all years + 350 1st year, 1st semester). BSEd (no page of its own) takes its majors' regular list.
- 20 pages are of courses not in the system yet (ladderized "... leading to ...", Senior High seamless, BSTM weekend);
  re-run the seeder after adding them. Saved assessments change only when re-assessed.

**College other charges 2026-2027** (`database/seeders/CollegeOtherCharges20262027Seeder.php`, loaded 2026-12-11) from the
old system's "List of other charges for 2026 - 2027", one list per course (E:\OTHER CHARGES.pdf, 213 pages; a course's
list may run over several pages), in `database/data/other-charges-college-2026-2027.csv`. Before this, College had only
the "All courses" list from the BSIT evening registration form (20 fees, 5,807.00).
- "All courses" College list: the pages without a course (13 fees, 4,763.00).
- Each course whose name (and major) matches a list has it as its own (97 courses, e.g. BSIT 70 fees, BSIT - EP 64,
  BSEd from its majors' list), the same matching as the miscellaneous fees. 20 lists are of courses not in the system.
- Columns: HANDSON SUB CATG = charged per carried subject of that subject category (1,851 hands-on fees; 2 spellings
  taken from the subjects: "Net Working 1" -> "Networking 1", "Capstone Project-Application Development"; 26 categories
  have no subjects yet and apply once subjects get them). The ticks (drawn as check images on the printout): Yearly,
  Foreign only, New only (Old only and Charged once are not ticked anywhere). SEM "1ST" = 1st semester only; YEAR
  LEVEL = that year only. Rows the printout cut at a page break (no type / sem) = per type, all semesters.
- As printed, BS Entrep lists "Purposive Communication fee" twice (charged twice per subject); check with Accounting.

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

## Old balances (Fees & Assessment > Receivables > Old Balances, 2026-12-14)
What students still owed in the old system, carried over once (`OldBalanceService`).
- **Import from Excel** (.xlsx, .xls, CSV with a header row): Student No, School Year (2024-2025, "SY 2024-25" and
  "2024" are read too), Semester (1st / 2nd / Summer or Midyear; blank = full school year), Year Level (optional; else
  the student's last level), Amount, Description (optional). **Download template** gives the layout. Every row is
  checked and previewed (unknown student, school year, semester, level, amount, repeated in the file, already has an
  old balance for that term, or enrolled in that term in this system: then it is an added charge there); only rows
  without an error are imported, as of the cut-off date (default: the day before the current school year starts).
- **Add old balance**: one at a time, with the same checks.
- Each is an `old_balance` fee adjustment (`AdjustmentType::OldBalance`) on an old-record term account (the school
  year / semester it is from, `is_old_record`, remarks "Old balance", like Old Student Data's), so the Student Ledger,
  receivables (overdue since the end of that term / school year), statements of account (old accounts) and the
  dashboard include it. Books: Dr Accounts Receivable - Students, Cr Retained Earnings, dated as of the cut-off.
- Terms are ordered by school year (`Term::sortKey()`), not id, so an old school year added later still comes first:
  a payment on account settles old balances first.
- The list shows each old balance with what is still owed; **Remove** (soft delete, books entry reversed, the
  old-record term goes too when nothing else is on it) is refused once an OR paid part of it. Old balances are not
  listed or entered on Fee Adjustments.
- Access: viewing needs fees.view and the page (accountants); importing, adding and removing need fees.adjust.
  Migration `accounts/2026_12_31_370000_register_old_balances_page`.

## Collection reports (Fees & Assessment > Collections, 2026-12-14)
`CollectionReportService`; filters: period (from / to) and cashier; valid ORs count, cancelled ORs are shown apart.
Each page prints a PDF of the same filters (`collection-documents.*`). The dropdown also holds Daily cash collection.
- **Collection Summary**: by day, month, cashier or payment method: ORs, cash / check / card, total and share.
- **Collections by Fee Type**: payments on account and downpayments per department, and each non-tuition fee sold
  (OR line description, e.g. books, uniforms, ID).
- **OR Register**: every OR of the period in number order with status (cancel reason), and the OR numbers missing
  between the first and last OR of each series (same prefix and length; at most 300 listed).
- **Discounts & Scholarships** (a semester): payment scheme discounts and discount / scholarship fee adjustments,
  grouped by kind with each student.
- Access: accountant all; cashier Collection Summary and OR Register; school head Summary, by Fee Type, Discounts.

## Dashboard (home page widgets, 2026-12-14)
Only for administrators (super_admin) and accounting (accountant), user request 2026-12-14; cashiers, the school head
and others don't see the money figures. Each card also needs the page behind it: **Collections & receivables** cards (collected today with a 7-day
sparkline, this month, this school year; receivable balance and % collected and overdue for the current school year;
enrolled students not yet assessed; promissory notes due / overdue / kept), **Collections per month** (bar chart, 6
or 12 months) and **Balances to follow up** (the largest overdue balances, linking to the Student Ledger).

## Receivables reports (Fees & Assessment > Receivables, 2026-12-14)
`ReceivablesService` computes every term account (enrollment with an assessment, payments or adjustments) in bulk,
with the same balance as the Student Ledger (`LedgerService::account`), and ages its unpaid installments
(`InstallmentService::schedule`: payments and discounts cover the installments in order, downpayment first) by days
past the due date: not yet due, 0-30, 31-60, 61-90, over 90. An installment without a due date (downpayment, full
payment, added charges) counts from the assessment date. Filters on every page: school year / semester, department,
course, year level, section. Each page prints a PDF of the same filters (`receivables-documents.*`).
- **Receivables Summary**: per department, course, year level or section: accounts, assessed, discounts (scheme
  discount + discounts / scholarships), added charges, net receivable, collected, balance, overdue and % collected;
  the aging totals; overpayments (credit balances) shown apart, not netted against the balance.
- **Students with Balances**: accounts with a balance and their aging, by name, highest balance or most overdue; all
  semesters (old accounts) and overdue-only options. Student IDs open the Student Ledger.
- **Statements of Account**: the statement for parents: assessment, discounts, other charges, payments, balance this
  semester, balance of previous semesters, installments with due dates and status, ORs received, and the amount due
  now (unpaid installments already due + previous semesters). One student (also the **Statement of account** button
  on the Student Ledger) or all students of the filters, one page each.
- **Promissory Note Monitoring**: active notes by pay-by date with what the student paid on that semester since the
  note and the semester balance: Overdue, Due this week, Not yet due, or Kept (paid the promised amount or the
  semester is paid; settle it in Promissory notes).
- Access: accountant all; cashier Students with Balances, Statements, Promissory Note Monitoring; school head
  Summary, Students with Balances, Promissory Note Monitoring (`page.fees.*`, fees.view).

## Books of accounts (Accounting menu, 2026-12-14)
The **Accounting** menu (after Fees & Assessment): Chart of Accounts, General Journal, General Ledger, Trial Balance,
Income Statement, Balance Sheet. Permissions `books.view` (accountant, school head) and `books.manage` (accountant:
change accounts, post / reverse manual entries); page access `page.books.*`.
- **Data**: `chart_accounts` (code unique, name, type asset / liability / equity / revenue / expense, contra, parent,
  `system_key`, active; audited, soft deletes), `journal_entries` (JE-YYYY-NNNNNN by the entry date's year, date,
  description, kind auto / manual / reversal, source_type + source_id, reference, reverses_id / reversed_by_id, total,
  posted_by; audited) and `journal_lines` (account, debit, credit, memo, student_id for student receivable lines).
  Default school chart loaded by the migration (1010 Cash on Hand ... 5190 Miscellaneous Expense).
- **Automatic posting** (`BooksPostingService`, on the model events of assessments, ORs, OR lines and fee
  adjustments, after the transaction commits):
  - Assessment (dated assessed): Dr 1110 Accounts Receivable - Students (net) + Dr 4110 Tuition Discounts (scheme
    discount); Cr 4010 Tuition (and fees counted as tuition), 4020 Miscellaneous, 4030 Other Charges, 4050 other
    assessed fees. Re-assessing to the same amounts posts nothing.
  - OR (dated paid on): Dr 1010 Cash on Hand (cash) / 1015 Checks on Hand (check) / 1020 Cash in Bank (card / e-pay);
    Cr 1110 receivable (payments on account and downpayments; a downpayment before assessment leaves a credit
    balance for the student) and 4040 Other School Fees and Sales (non-tuition items).
  - Fee adjustment: discount Dr 4120 / scholarship Dr 4130, Cr 1110; added charge Dr 1110, Cr 4060 Other Income;
    refund Dr 1110, Cr 1010 Cash on Hand.
  - A change (re-assessment, OR modification, cancelled OR, edited / deleted adjustment) reverses the entry, dated the
    day of the change (not before the original), and posts the corrected one. `php artisan pwc:sync-books` posts or
    corrects every record (run once on 2026-12-14 for the existing records; safe to re-run).
- **Rules**: entries balance (debits = credits), at least two lines, each line a debit or a credit; manual entries use
  active accounts only. Entries are never edited or deleted: **Reverse** (manual entries only; automatic ones follow
  their source) posts the opposite entry. Accounts the system posts to can be renamed / renumbered but not deleted,
  deactivated or retyped; an account with entries can't be deleted.
- **Reports**: General Ledger (account, period: opening balance, entries with links, running and closing balance),
  Trial Balance (as of a date; shows Balanced or the difference), Income Statement (period: revenue less contra
  accounts, expenses, net income), Balance Sheet (as of: assets, liabilities, equity + net income to date, since the
  books are not closed yearly yet).
- **Printing** (PDF in a new tab, `BooksDocumentController`, `books-documents.*`): Chart of Accounts (with balances),
  General Journal (a date range), journal voucher (each entry, with prepared / checked / approved by), General
  Ledger, Trial Balance, Income Statement and Balance Sheet (the page's filters; prepared by / noted by).

## Not built yet (from the old system menu)
Variable load rate, below-minimum-enrollees surcharge, enrollment date parameter (late fee), post charges in bulk,
cash deposit, old student account management (importing old balances), school facilities ledger,
listing for examination (exam permits by installment paid). Books: year-end closing, bank deposits / reconciliation,
disbursement vouchers.

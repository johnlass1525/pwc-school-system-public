# Payroll Module

Status: **built** (2026-12-14). Code in `app/Modules/Payroll/`, migrations in `database/migrations/payroll/`, tests in
`tests/Feature/Payroll/`, rates on the **Payroll Setup** page (`payroll_rates`; defaults in `config/payroll.php`). Pay frequency: **semi-monthly** (user decision 2026-12-14):
1st cut-off the 1st-15th (paid the 15th), 2nd cut-off the 16th-end of month (paid the last day).

## Data
- **payroll_pay_items**: recurring allowances and deductions per employee: kind (earning / deduction), name, amount
  per cut-off `decimal(12,2)`, taxable (earnings), cut-off (both / 1st / 2nd), effective from / to, remarks. Audited,
  soft deletes. Loans and salary deductions are deductions here. A deduction with a **loan amount** (added
  2026-12-15) is a loan; `paused` (default off) leaves the item out of every payroll until turned back on.
- **payroll_pay_item_skips** (added 2026-12-15): cut-offs (year, month, cut-off) in which a pay item is left out,
  with a reason and who entered it. Audited.
- **payroll_loan_payments** (added 2026-12-15): advance or full payments of a loan: method `cash` (outside payroll:
  amount, date paid, OR / reference) or `payroll` (a cut-off: year, month, cut-off; an amount, or `full_balance`),
  remarks, entered by. Audited, soft deletes (cancelled).
- **payroll_overtimes** (added 2026-12-15): approved overtime: employee, date (one entry per employee and date),
  hours `decimal(5,2)`, reason, entered by. Audited, soft deletes. Locked once a posted payroll covers the date.
- **payroll_runs**: type `regular` (one per month and cut-off) or `thirteenth_month` (one a year, cut-off 0, Jan 1 -
  Dec 31): period from / to, pay date, `dtr_deductions` (regular runs; off = no DTR deductions for anyone in the
  cut-off), `overtime_pay` (regular runs; off = no overtime paid in the cut-off), `payees` (added 2026-12-16; regular
  runs: `employees` or `consultants`, one run of each per cut-off), status (draft / posted), posted by / at, journal entry. Audited, soft deletes (drafts only).
- **payroll_lines**: one per employee in the run: pay basis and rate used, basic pay, absence deduction (late,
  undertime, AWOL, leave without pay), other earnings, gross, SSS (EE / ER / EC), PhilHealth (EE / ER), Pag-IBIG
  (EE / ER), PERAA (EE / ER), withholding tax, other deductions, net pay; `details` (DTR figures and each earning / deduction) and
  `adjustments` (one-off items entered on the run). Audited.
- **payroll_rates**: Payroll Setup tables, effective-dated: kind (sss / philhealth / pagibig / peraa / tax / general / loans),
  effective from, settings (json; rates as fractions), remarks, saved by. Audited, soft deletes. Started with the
  config values (SSS 2025-01-01, PhilHealth 2024-01-01, Pag-IBIG 2024-02-01, tax and general 2023-01-01;
  PERAA 2023-01-01, school 4%, employee 0%). Loans (loan cap, added 2026-12-16) has no saved version until one is
  saved; the config default is used (on, 30%).

## Asset & Inventory

**Asset & Inventory** is a separate sidebar menu directly below Payroll. Viewing its three inventory management pages requires `payroll.view` and the corresponding page permission. Recording or editing requires `payroll.manage`.

- **Asset Register** tracks tagged equipment, serial number, acquisition date and cost, condition, status, room, office, and employee custodian. Mark retired assets as Retired to keep their records. Changes are audited.
- **Inventory Items** tracks one on-hand balance per item code, with unit of measure, storage location, and a reorder level. The low-stock filter shows active items at or below that level. Inactive items keep their history and cannot receive new movements until reactivated.
- **Stock Movements** records receipts, issues, and adjustments in whole units. Enter opening stock as a receipt. An adjustment requires a reason, and recorded movements remain in the history. Use an adjustment to correct a balance. Posting saves the movement and updates the item's balance together, with the date, recorder, and resulting balance. Issues and decreases cannot take stock below zero.

**Inventory Reports** includes the asset register, stock balance and low stock, and stock movement history. The stock balance shows current on-hand, reserved, and available quantities.

### Warehousing

- **Warehouse Stock** shows on-hand, reserved, and available quantities for the school's shared inventory. The warehouse custodian can maintain the item catalog and open **Stock Movements**.
- **Department Requests** lets staff with an active employee department request one or more items. Department staff see their own department's requests. The warehouse custodian reviews requests and issues approved stock. Approval reserves quantities, issuance deducts them, and cancelling an approved request releases the reservation. Manual issues and decreases respect reservations.
- **Procurement Requests** lets the warehouse custodian request replenishment for any department to draw from later. The custodian can also request replenishment directly from a pending department request, with shortages prefilled and the source request linked. A Procurement Officer reviews the request and compares suppliers in **Procurement → Canvassing** using quoted item prices, totals, validity, and lead times. Procurement can attach the seller’s PDF or image to a quotation. Requesters can open the attachment after Procurement shares the quotation, and the assigned approver can open the selected quotation while reviewing it. Print the comparison from the canvassing request to include all quotations and identify the selected supplier. Select a current quotation before creating the purchase order. The order copies the selected supplier, quotation reference, and item prices. The custodian records deliveries against the order in **Procurement**. Each delivery posts a stock receipt, and the request is marked received once every ordered item arrives. Linked receipts hold the needed items for the originating request and make any excess available to other departments. Rejecting or cancelling the department request returns its held units to shared stock. Each request records its requester, reviewer, decision notes, completion or cancellation, and linked inventory movements.
- **My Supply Requests** is available in Administration and Faculty for staff accounts linked to an active employee and department. Employees submit warehouse or purchase requests and see their own request history, including review notes, linked requests, order progress, receipts, and release. Department purchases create a linked warehouse release that waits for receipt. For a custom staff account, grant **My Supply Requests** in User Accounts.
- **Items outside inventory** can be requested by name and specifications in **My Supply Requests → Request a purchase**. Procurement shares supplier quotations. The requesting employee confirms a quotation, then approvals go to the employee’s linked HR supervisor as unit head, Accounting, and Procurement in that order. A Procurement Officer can use **Procurement → Purchase Approvals → Override approvals** to approve a request at the Unit Head or Accounting step, with or without an assigned head. The approval history records the officer, the overridden step, and any notes. The purchase order creates the new inventory item and a linked warehouse release. Stock increases as deliveries are recorded.
- **Procurement Officers** can view both queues across departments and approve or release warehouse stock. Use **File for employee** in either queue to select the employee and file on their behalf. Their department is filled automatically, and the request appears in their **My Supply Requests** with the name of the staff member who filed it. They review purchase requests and place orders. Assign **Warehouse Custodian** to staff who maintain stock and record deliveries.

**Warehousing → Warehouse Reports** lists department requests and released item transactions. **Procurement → Procurement Reports** covers purchase requests, quotations, purchase orders, and deliveries. Each report offers filters suited to its data. Print and Excel export include all matching rows using the applied filters. The screen, print view, and workbook show totals for the complete filtered result. Quantities are grouped by unit, and stock movements by movement type. Quotation totals describe quoted offers. Delivery values use the quantity received and the purchase order unit cost. Report access can be assigned in User Accounts. Warehouse reports are scoped to the reader's department unless the reader manages the queue.

Each reports menu has a monthly summary with Month and Year filters. Inventory summarizes asset acquisitions and stock movements. Warehousing uses the request and release dates. Procurement uses the request, quotation, order, and delivery dates. Print and Excel include the selected month and the same quantities and amounts. The summary includes only the underlying reports the reader can access.

The Quarterly Summary in each reports menu defaults to the current calendar quarter. The Year and Quarter filters select Q1 (January–March), Q2 (April–June), Q3 (July–September), or Q4 (October–December). The three month columns and Quarterly Total appear on screen, in print, and in Excel. The report follows the existing source permissions and warehouse department scope.

The Semiannual Summary in each reports menu has Year and Half filters and defaults to the current calendar half. First Half covers January–June and Second Half covers July–December. The six selected months and Half-Year Total appear on screen, in print, and in Excel. The report uses the existing source permissions and warehouse department scope.

The Yearly Summary in each reports menu has a Year filter. Its columns run from January through December and end with Yearly Total. Each row shows one metric and unit, with zero in months that have no activity for that row. Print and Excel use the same columns and yearly totals. The print view uses compact landscape formatting so all month columns and the yearly total fit across the page.

The Custom Date Range Summary filters by inclusive From and To dates and defaults to the current month through today. Month headings include the year, and Range Total covers the exact dates selected. Print and Excel group ranges longer than 12 months into separate tables or worksheets, with the full Range Total in each group.

Run `php artisan db:seed --class=InventoryProcurementSampleSeeder` to add the labeled sample assets, stock receipts and issues, supplier quotations, and an open canvass to a local development database. Run `php artisan db:seed --class=NonCatalogPurchaseSampleSeeder` for five tablet purchase examples from requester confirmation through warehouse release.

## Rules (`PayrollService`, `ContributionService`)
- Who is paid: employees with a contract in force during the period (the latest one starting on or before the period
  end), not separated before it starts.
- **Monthly** rate: half per cut-off, prorated by working days employed in the period (hired / separated mid-period).
  Daily rate = monthly x 12 / 261 (`payroll.working_days_per_year`), 8 hours a day. Deducted at that rate: late and
  undertime minutes, AWOL (from the DTR), and approved leave of an unpaid type (leave without pay) in the period.
- **Daily** rate: days worked (DTR) plus approved paid leave days in the period, less late and undertime minutes.
- **Holiday pay** (added 2026-12-15; user decisions: daily-paid only, every holiday in Edtr > Set Holidays, no
  premium for working one, no on / off switch): a daily-paid employee gets a day's pay (taxable earning "Holiday pay
  (N days)") for each holiday in the period on a day they'd have worked (employed; not a rest day or Non-DTR date)
  that they didn't work (a worked holiday is already in days worked) and that isn't covered by approved paid leave.
  Monthly-paid have holidays in their rate (never deducted); hourly-paid are paid by hours worked. Not part of the
  13th month (basic only) or of contributions. `details.holiday_days` holds the count.
- **Hourly** rate: hours worked (DTR punches).
- **No DTR deductions** (late, undertime, AWOL, leave without pay): per employee (`employees.no_dtr_deductions`, HR >
  Employees, Government IDs and bank: "No DTR deductions (payroll)"; full basic pay every cut-off) or per run (New
  payroll / Recompute toggle "Deduct late, undertime, absences and leave without pay"; the run's subheading says so).
  The DTR figures still show on the line; `details.dtr_deductions_waived` is `employee` or `run`. Daily-paid staff are
  still paid by days worked and hourly-paid by hours worked (no work, no pay); only late / undertime are left out.
  The 13th month follows (basic less a zero absence deduction).
- **Overtime pay** (added 2026-12-15; user decisions: approved entries, not the DTR; one rate; only employees turned
  on): the approved hours in Payroll > Overtime dated in the period x hourly rate (daily rate / hours per day) x the
  overtime rate (Payroll Setup, General, 125%), a taxable earning "Overtime (N h x 125%)". Paid only when the employee
  has overtime pay on (`employees.overtime_pay`, HR > Employees, off by default) and the run pays overtime (New
  payroll / Recompute toggle "Pay overtime", on by default; the run's subheading says when off). Unpaid hours are
  noted on the line (`details.overtime`: hours, rate, unpaid = `employee` / `run`). No rest-day or holiday premiums;
  not part of the 13th month (basic only) or of contributions. The Edtr "Set Without Overtime" list isn't used.
- Gross = basic - absence deduction + earnings (pay items, holiday pay, overtime and one-off adjustments).
- **Government contributions** on the month's pay (monthly rate; daily / hourly: both cut-offs' basic pay), deducted
  on the 2nd cut-off (`payroll.contributions_on` = second; `split` = half on each). None when the month's pay is below
  the lowest SSS bracket (`payroll.contributions_min_compensation`, 4,750), e.g. a part-timer with a few hours:
  - SSS (2025): monthly salary credit rounded to the 500 bracket, 5,000-35,000; EE 5%, ER 10%; EC 10 (MSC below
    15,000) or 30.
  - PhilHealth (2025): 5% of the month's basic, floor 10,000, ceiling 100,000; half EE, half ER.
  - Pag-IBIG: 2% EE (1% at 1,500 or less) and 2% ER of pay up to 10,000 (at most 200 each).
- **PERAA** (Private Education Retirement Annuity Association, www.peraa.org, read 2026-12-14; Employees' Trust plan):
  for members, i.e. employees with a PERAA no. in HR, premiums on the basic monthly salary (the monthly rate; daily /
  hourly: the 1st cut-off's basic pay times two), the whole month's premium deducted on the 1st cut-off (the
  government contributions stay on the 2nd; not subject to the minimum pay). School
  share at least 4% (PERAA's minimum; saving less is refused), employee share optional (0% to start). The employee
  share is taxable unless "deducted before tax" is turned on (the site says nothing on it; only if the school's plan
  qualifies). PERAA loan (MPL) amortization is a Pay Items deduction. The site gives no remittance deadline,
  salary ceiling or eligibility rules: those come from the school's Retirement Plan Resolution.
- **Withholding tax** (TRAIN, 2023 onwards, semi-monthly table): on gross taxable pay less the employee's contributions
  of the cut-off. Non-taxable earnings are left out.
- Net = gross - employee contributions - tax - other deductions. A run with a negative net pay can't be posted.
- Draft runs can be recomputed (after DTR, leave or pay item changes) and adjusted per employee (one-off earnings /
  deductions). **Post** locks the run and posts the books entry dated the pay date: Dr Salaries and Wages (gross),
  Dr SSS / PhilHealth / Pag-IBIG Contributions (ER shares, PERAA school share included); Cr SSS / PhilHealth /
  Pag-IBIG Payable (EE + ER), Cr PERAA Premiums Payable (2120, `peraa_payable`; EE + ER), Cr Withholding Tax Payable, Cr Other Payroll Deductions Payable, Cr Salaries Payable (net). **Reopen** (reason
  required) reverses that entry and makes the run a draft again.
- Rates come from Payroll Setup (`PayrollRateService`): the version of each table in effect on the run's period end
  (`ContributionService::on()`), else `config/payroll.php`. Saving makes a new version from a date (replacing one
  starting that same day), so earlier payroll keeps its rates; a date covered by posted payroll is refused, and so
  is removing a version posted payroll used. General settings (contributions on, minimum pay for contributions,
  working days per year, hours per day, tax-exempt 13th month pay, overtime rate, consultants' 13th month tax) are versioned the same way; a
  setting added later reads its `config/payroll.php` default on older versions.
- **Consultant payroll** (user decision 2026-12-16): employees whose contract in the period has the status
  **Consultant** (HR) are left out of the employees' payroll and paid in a separate regular run per cut-off
  (Payroll Runs > **Consultant payroll**; label ends "consultants"). Pay: half the monthly salary each cut-off
  (daily / hourly rates turned monthly with the General working days and hours), prorated by working days under
  contract; **no DTR deductions** (late, undertime, absences and leave without pay are not deducted; no holiday pay)
  and **no SSS, PhilHealth, Pag-IBIG or PERAA**. Withholding tax uses the same semi-monthly tax table. Their Pay
  Items (allowances, loans; the loan cap applies) and approved overtime (overtime pay on in HR) apply as usual.
  Posting debits **5040 Professional Fees** (`consultant_fees_expense`) instead of salaries. **13th month pay**
  (user decision 2026-12-16): consultants are in the 13th month runs like employees (1/12 of the salary from the
  consultant payroll, projected for cut-offs with no payroll), but with no exemption: a flat
  `consultant_thirteenth_month_tax` (Payroll Setup > General, default 10%) of the whole amount is withheld (when the
  latest contract in the half is a consultant's). Posted with the 13th month run to Employee Benefits. Skip / pay loan / overtime locks look at the
  employee's own run of the cut-off (`PayrollRun::regularFor`). Contribution remittance lists leave consultants out
  (no shares); the tax list includes them.
- **13th month pay** (PD 851; added 2026-12-14; split in two halves 2026-12-15, the school's practice): two runs a
  year, run cut-off = half. **1st half** covers January to May (pay date default May 31); **2nd half** covers June to
  December (default December 24, the legal deadline). Each employee with a contract in the half gets 1/12 of the basic
  salary earned in those months:
  for each cut-off with regular payroll, basic less the absence deduction (late, undertime, AWOL, leave without pay);
  for each cut-off with none (before the system was used, or December's 2nd cut-off not yet run), monthly-paid
  employees are projected at half the monthly rate of the contract then, prorated by working days employed (daily and
  hourly pay can't be projected). Recompute after the remaining payroll; Adjust for corrections (e.g. a past absence).
  No SSS, PhilHealth, Pag-IBIG or PERAA. Tax-exempt up to `thirteenth_month_exempt` a year (90,000, TRAIN; other
  benefits aren't tracked, so lower it or adjust if the employee had some), shared by the halves: the 2nd half gets
  what the 1st half's 13th month pay left; the excess, plus taxable one-off earnings, is taxed
  at the employee's bracket: tax(latest regular cut-off's taxable pay in the half + excess) - tax(that taxable pay). Posting:
  Dr Employee Benefits (5020, `thirteenth_month_expense`) instead of Salaries and Wages; the rest as regular payroll.

## Screens (sidebar group Payroll)
- **Reports** (dropdown, added 2026-12-15): **Payroll Register and Payslips** (pick any run, newest first: print its
  register or payslips; bank file Excel / CSV once posted), **Remittance Reports**, **Pay History**, **Loan Balances**,
  **13th Month Pay** (a year: each employee's basic earned by month from regular payroll, posted and draft cut-offs,
  basic less the absence deduction; 13th month accrued per half = 1/12 of January-May and of June-December; once a
  half's 13th month payroll exists, its 13th month pay with the projected part, and tax and net of both halves; Print and Export to Excel; page payroll.thirteenth_month).
  Page access: payroll.run_reports (granted with the other report pages to payroll officer, accountant, school head).
- **Payroll Runs**: list of runs (filter by type); **New payroll** (month, year, cut-off) computes every employee;
  **13th month pay** (year, pay date) computes the year's 13th month (register shows 1/12 of the basic earned and
  the projected part; payslip shows payroll and projected cut-offs). A run shows the
  register (each employee's basic, deductions, gross, contributions, tax, net; a column with no amount for anyone in
  the run is left out, e.g. SSS / PhilHealth / Pag-IBIG on the 1st cut-off, PERAA on the 2nd; basic, gross and net
  always show; the printed register too; under an employee whose approved overtime was not paid, or whose late, undertime,
  AWOL or leave without pay was not deducted, a note says what and why: the employee's or the run's overtime pay /
  DTR deductions are off) with **Adjust** (one-off items) and
  **Payslip** per employee; **Recompute**, **Post**, **Reopen** (each reloads the page), **Delete** (draft), **Print register**, **Print
  payslips**.
- **Payslip** (layout from the school's sample payslip.pdf, 2026-12-15; `PayslipLayout`): school name, payroll period
  (mm/dd/yyyy - mm/dd/yyyy), NAME: Last, First M. (employee no., as entered); EARNINGS: Basic Pay, then late / undertime /
  absences / leave without pay as negative lines (Late is "Tardiness"), pay items, holiday pay, overtime, GROSS PAY;
  DEDUCTIONS: SSS/EC Premiums, PhilHealth Premiums, HDMF Premiums, PERAA, W/ Tax, other deductions, TOTAL
  DEDUCTIONS, NET PAY. Only items with an amount are listed. A dashed cut line, then a stub (gross, total deductions,
  net, Received by / Date, signature). On paper (letter): two payslips side by side in dashed boxes; **Print all
  payslips** puts 4 a page (two rows) while each payslip of a row has at most `HALF_PAGE_ITEMS` (12) earnings +
  deductions, else that row takes a page (2 a page). One payslip prints at the same size (half the page width). A
  draft says DRAFT after the period.
- **Pay Items**: recurring allowances and deductions per employee.
  - **Loan cap** (user decision 2026-12-16, `LoanCapService`): adding a loan, or raising its amount per cut-off,
    is refused under the amount field when the employee's net pay a month after all deductions, the loan included,
    would be under the Loan cap % (default 30%) of the monthly salary (daily / hourly rates turned monthly with the
    General working days and hours). Net pay before Pay Items deductions: the latest month of regular payroll (drafts
    included) with both cut-offs, net plus its Pay Items deductions (one cut-off only: twice it; no payroll yet: the
    monthly salary). Less a month of every Pay Items deduction not ended (paused ones too; paid loans not) and the
    new loan. The message gives the most per cut-off allowed. Lowering a loan isn't checked.
  - **Loans** (2026-12-15): enter the loan amount and the term in months; the amount per cut-off is filled in (loan /
    deductions in the term, rounded up to the centavo; e.g. 25,000 in 36 months every cut-off = 347.23). Deducted on
    the cut-offs chosen (every / 1st / 2nd) from the start date until paid: each deduction is capped at the balance
    after the other payrolls (drafts included), so the last one is smaller, then the loan stops. The balance shown
    is the loan less posted deductions; status Active / Paused / Paid. Each deduction in `details.deductions` keeps
    its `pay_item_id` and the balance after it.
  - **Skip a cut-off**: choose a cut-off not yet posted; the item is left out of that cut-off only and goes on in the
    next one (a skipped cut-off pushes the end of a loan back). Choosing a skipped cut-off again deducts it there
    again. A draft payroll of that cut-off is computed again for the employee at once.
  - **Pause / Resume**: left out of every payroll generated or recomputed while paused.
  - **Pay loan** (advance or full; user decision 2026-12-15): **outside payroll** (cash / bank: amount or the full
    balance, date paid, OR / reference; lowers the balance at once) or **through payroll** (a cut-off not yet posted:
    an amount, or the full balance, deducted there instead of the usual amount, named "(advance payment)" / "(full
    payment)", even if the loan is paused or skipped then; one per cut-off). Not over the balance. After an advance
    the usual amount per cut-off goes on, so the loan ends sooner. Draft payrolls are computed again for the employee.
    **Cancel a payment**: any outside-payroll payment; a through-payroll one while its cut-off is not posted.
  - The balance (Pay Items, Loan Balances) is the loan less posted deductions and payments outside payroll.
- **Overtime**: approved overtime per employee and date (hours, reason); the employee list marks those with overtime
  pay off. Under the employee field (add and edit), whether the chosen employee is paid overtime; when not, a link
  to the employee's edit page in HR > Employees (Government IDs and bank: Overtime pay (payroll)) for users who may
  edit employees, else "ask HR". Edit / delete until a posted payroll covers the date.
- **Bank file** (on a posted run, added 2026-12-14; user chose a generic layout, no specific bank): Excel (sheet
  "Payroll credits": No., Account no., Employee no., Last / First / Middle name, Amount, no total row; sheet
  "Summary": payroll, credit date = pay date, count, total, and employees not in the file) or CSV (credits only, for
  upload). One credit per employee with a payroll bank account no. (HR > Employees; spaces and dashes removed,
  leading zeros kept as text) and net pay above zero; the others are paid by cash or cheque. Drafts can't be
  exported. Each download is audited (`bank_file_exported`: format, count, total). Needs Payroll Runs access. When
  the school's bank gives its own template, adjust `BankFileExport` (columns) to match.
- **My Payslips** (employee self-service, added 2026-12-14): for any staff member whose login is linked to an employee
  record (HR), their payslips from **posted** payroll (regular and 13th month; drafts never show), newest first,
  filter by year, with this year's gross, contributions, tax and net, and a **Payslip** PDF each. The payslip route
  lets an employee open only their own posted payslip; payroll staff open any.
- **Remittance Reports**: posted payroll of a month for SSS, PhilHealth, Pag-IBIG, PERAA (premium
  remittance list) or withholding tax: each employee's
  ID number, compensation, EE / ER shares and totals; Print (PDF).
- **Pay History** (added 2026-12-15, `PayHistoryService`; user decisions: both views, posted and draft payrolls): the
  breakdown of earnings and deductions in the payrolls of a range of months (by default last month to this month; regular and 13th month, each half counting in
  its last month, May or December), drafts marked. Items are the payslip lines (absences as negative earnings), grouped by name without the
  part in brackets ("Holiday pay (2 days)" is "Holiday pay"), except a loan's advance / full payment, which is its
  own item ("Computer loan (advance payment)"). Loan payments **outside payroll** dated in the range are shown too:
  by employee, a row of their own ("Paid outside payroll, Dec 5, 2026 (ref. OR-9)") with only the payment's column
  filled, not counted in gross, total deductions or net; by item, an "Outside payroll" column.
  **By employee** (all or one): under each employee, each payroll a row with every earning, gross, every deduction,
  total deductions and net as columns, a total per employee and a grand total. **By item**: choose an earning or
  deduction found in the range; each employee a row, each payroll with it a column, totals. Print (PDF, landscape).
  **Export to Excel** (same filters; `PayHistoryExport`): by employee, one row per employee and payroll (employee no.,
  name, payroll, status, each earning, gross, each deduction, total deductions, net); by item, one row per employee
  with each payroll as a column; amounts as numbers, a TOTAL row.
- **Loan Balances** (added 2026-12-15, `LoanReportService`): every loan entered in Pay Items (removed ones too) of
  all personnel or one employee, filtered by status (all / active / paused / paid / removed): loan amount, amount per
  cut-off, cut-offs deducted on, start, paid (posted deductions and payments outside payroll; how many), balance,
  cut-offs left, status, and totals. **Show history** lists under each loan, by date, every posted deduction (cut-off,
  pay date, amount, balance after; advance / full payments through payroll marked), payments outside payroll, payments
  set for cut-offs not yet posted, and the skipped cut-offs with their reason. Print (PDF, landscape).
- **Payroll Setup**: a tab each for SSS (salary credit range and step, EE / ER %, EC; shows the resulting
  contribution table), PhilHealth (rate, floor, ceiling), Pag-IBIG (maximum fund salary, EE / ER %, low-pay rate),
  PERAA (member school on / off, school and employee %, employee share before tax; lists the members),
  Withholding tax (semi-monthly brackets: over, fixed tax, % of excess), General (when contributions are deducted,
  no contributions below a monthly pay, working days a year and hours a day for daily / hourly rates, the yearly
  tax-exempt 13th month pay, the overtime rate) and **Loan cap** (added 2026-12-16; on / off and the minimum net pay
  as % of the monthly salary, default 30%). Each tab lists its versions (current / upcoming, remarks, saved by;
  Remove) and a **Save new rates** form with effective date and remarks. Loan cap versions aren't tied to posted
  payroll (they can be saved or removed for any date).

## Permissions
`payroll.view` (runs, payslips, reports), `payroll.manage` (generate, recompute, adjust, pay items, overtime),
`payroll.post` (post and reopen), `payroll.setup` (change Payroll Setup tables), `payroll.own_payslips` (My Payslips: own posted payslips; every staff
role). Roles: payroll_officer view + manage
+ setup; accountant view + post + setup; school head view. Pages: payroll.runs, payroll.pay_items,
payroll.overtime (payroll officer, accountant, school head), payroll.remittances, payroll.loans, payroll.pay_history (same roles), payroll.setup, payroll.my_payslips (every staff role).

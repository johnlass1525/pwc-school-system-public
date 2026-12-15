# Dashboard and sidebar

Code: `app/Filament/Dashboard.php`, widgets in `app/Filament/Widgets/`, numbers from `app/Services/DashboardService.php`, styles in `resources/views/filament/compact-theme.blade.php` (injected into the panel head; no build step).

## Dashboard
Every widget shows only to users who can open the pages it is about (PageAccess), so a page-only account sees just its part.

| Widget | Shows | Who sees it |
|---|---|---|
| Welcome banner | Date, greeting, school name, current school year and term; quick buttons (Enroll student, New student, Class programs, Encode grades, Sections, Curricula, New employee, Leave, Attendance, User accounts) | Everyone; each button only if the user can open that page / create that record |
| Students & enrollment | Enrolled now (with 7-day sparkline), active students (+ new this month), irregular loads, sections this school year, class schedules this semester, documents issued this month | Users with Enrollments, Students, Sections or Class programs; each card for its own page |
| Enrolled by department | Doughnut: Preschool / Elementary / JHS / SHS / College | Enrollments page |
| Enrollments per month | Bar chart, last 6 or 12 months | Enrollments page |
| Latest enrollments | Last 5 enrollments, click to open | Enrollments page |
| Staff today | Active employees, leave to review, on leave today, late today | Employees, Attendance, or leave approvers |
| Leave waiting for approval | Next 5 pending leave requests | Accounts with leave-approval permission linked to an active HRD Clerk, HRD Administrative Assistant, or HRD Director |

- "Enrolled now" = enrollments with status Enrolled in the current school year: full-year (Nursery–G10) plus the current semester.
- **Current term**: the current school year's semester whose dates include today; else the one open for enrollment; else the one with the most enrollments.

## Sidebar
- The sidebar is 15rem wide with smaller text and tighter spacing. Group and dropdown headings appear in uppercase, with dividers between groups.
- The Administration sidebar lists Dashboard, Admission, Enrollment, Fees & Assessment, Registrar, HR, Edtr, Accounting, Payroll, Asset & Inventory, and System Administration in that order.
- Groups can be folded. **Registrar setup**, **Edtr**, and **System Administration** start folded. Within **System Administration**, **User Management**, **Set Parameters**, and **Override Parameters** expand independently. Within **Edtr**, **Working Hours Management**, **DTR Operations**, **DTR Zoning**, **Overtime Management**, and **Statistics & Reports** expand independently.
- The arrow at the top collapses the sidebar to icons only.

## Sign-in page
- The sign-in screen uses the configured system name, logo, and theme colors. The footer uses the school address (`SCHOOL_ADDRESS`).
- The shared sign-in card has three choices: **Student/Parent**, **Faculty**, and **Administration**. In the **Student/Parent** form, choose **Student** or **Parent or guardian**.
- The sign-in card uses tighter spacing on small screens and keeps form controls at 16px to avoid zooming on focus.
- The panels share their branding, compact sidebar, and top bar through `SchoolPanelProvider`. Each panel registers its own navigation. The Faculty and Administration sign-ins use scoped render hooks for the shared login card, and the Student Portal uses the same card for sign-in and setup.
- The system logo is also the browser tab icon and appears on printed documents such as report cards, transcripts, and certificates.

## School theme (whole system)
- **System Administration → Set Parameters → Set System Color Scheme** sets the display name, logo, primary color, and accent color. The admin panel, staff and student evaluation sign-in pages, attendance kiosk, dashboard charts, and branded printouts use these settings.
- The primary color generates the shades used by navigation, buttons, headlines, and charts. Maroon and gold are the defaults. The browser applies saved branding the next time it loads a page.
- Staff can switch between light and dark mode from the user menu. Printed academic documents use the official institution name from the school configuration.

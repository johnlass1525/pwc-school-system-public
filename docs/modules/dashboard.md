# Dashboard and sidebar

Code: `app/Filament/Dashboard.php`, widgets in `app/Filament/Widgets/`, numbers from `app/Services/DashboardService.php`, styles in `resources/views/filament/compact-theme.blade.php` (injected into the panel head; no build step).

## Dashboard
Every widget shows only to users who can open the pages it is about (PageAccess), so a page-only account sees just its part.

| Widget | Shows | Who sees it |
|---|---|---|
| Welcome banner | Date, greeting, school name, current school year and term; quick buttons (Enroll student, New student, Class programs, Encode grades, Sections, Curricula, New employee, Leave requests, Attendance, User accounts) | Everyone; each button only if the user can open that page / create that record |
| Students & enrollment | Enrolled now (with 7-day sparkline), active students (+ new this month), irregular loads, sections this school year, class schedules this semester, documents issued this month | Users with Enrollments, Students, Sections or Class programs; each card for its own page |
| Enrolled by department | Doughnut: Preschool / Elementary / JHS / SHS / College | Enrollments page |
| Enrollments per month | Bar chart, last 6 or 12 months | Enrollments page |
| Latest enrollments | Last 5 enrollments, click to open | Enrollments page |
| Staff today | Active employees, leave to review, on leave today, late today | Employees, Attendance, or leave approvers |
| Leave waiting for approval | Next 5 pending leave requests | Leave approvers (hr.approve_leave) |

- "Enrolled now" = enrollments with status Enrolled in the current school year: full-year (Nursery–G10) plus the current semester.
- **Current term**: the current school year's semester whose dates include today; else the one open for enrollment; else the one with the most enrollments.

## Sidebar
- Narrower (15rem), smaller text and tighter spacing, group names in small capitals with a divider between groups.
- Groups can be folded; **Registrar setup**, **HR setup** and **Settings** start folded.
- The arrow at the top collapses the sidebar to icons only.

## Sign-in page
- Maroon school theme (colors from the PWC seal) with a gold top edge, the seal (`public/images/school-logo.png`), the school name and "PWC School System"; footer with the school address (`SCHOOL_ADDRESS`).
- Mobile: full-width card, larger tap targets, 16px inputs so phones don't zoom in on focus.
- Files: `resources/views/filament/auth/login-brand.blade.php` and `login-footer.blade.php`, added to the Login page only through scoped render hooks in `AdminPanelProvider`.
- The same logo file is the browser tab icon and appears on printed documents (report cards, TOR, certificates).

## School theme (whole system)
- Colors come from the PWC seal: **maroon** is the main color (buttons, links, active menu item, badges, charts) and **warm gray** (Filament "Stone") for text and surfaces; gold is a small accent. Shades: `app/Support/SchoolTheme.php`.
- **Light mode is the default.** In light mode the sidebar has a light maroon tint with a maroon bar on the active page, the top bar is white, and cards have a light maroon top edge. Users can still switch to dark mode in the user menu (dark mode keeps Filament's dark look with maroon buttons).
- Theme CSS: `resources/views/filament/compact-theme.blade.php`.

# 0022 — Classes: terms, class roles and members (module `Class`)

- **Date:** 2026-10-29
- **Status:** accepted

## Context
The organization needs classes: groups of people who meet on a schedule, with sessions, attendance and what each session covered. The legacy LMS has them in its `School` module (`schl_classrooms`, `schl_classroom_plans`, `schl_weekly_schedules`, `schl_activity_sessions`, …). That design has several weaknesses:
- It is school-only: grade, academic year from Shahrivar to Mordad, school gender and report cards with fixed Persian months.
- Who is in a class is fixed in columns. Students are in `schl_students_classrooms`, `supporter_id` and `supervisor_id` are columns of the class, and teachers are reached only through a class plan. No other role can be added (e.g. a psychologist or an assistant coach).
- Only weekly schedules exist (every week, odd weeks or even weeks).
- Sessions are made only for online (Adobe Connect) schedules, by deleting and rebuilding every future session whenever a schedule is saved.
- There are two session concepts (`schl_sessions` and `schl_activity_sessions`).
- Attendance is a yes/no only.

SaraSystem serves schools, language institutes and companies, so classes must be generic. School-only data goes into a later `School` module. The user asked for the LMS model as inspiration only. LMS data is not migrated: the new module starts empty.

The work is split into steps:
1. Terms, holidays, class roles, classes and members (this ADR).
2. Schedules and the sessions built from them.
3. Attendance.
4. Teaching plans and session content.
5. The user panel.
6. The `School` module.

Later steps get their own ADRs.

## Options considered
- **Who is in a class:** fixed columns or tables per kind of person (LMS) / the system roles (`teacher`, `supporter`, …) / **a separate list of class roles**. With fixed columns, every new kind of person needs a schema change. The system roles are per tenant, not per class: an employee who supervises one class and teaches another can't be expressed. A separate list costs one more screen, but it says exactly what a person is in a class, and its flags drive attendance and content later.
- **Terms:** an academic year built in (LMS) / **a generic term** / none. A school's academic year, an institute's term and a company's training round are all terms. Classes without a term are allowed for one-off trainings.
- **Who defines terms and class roles:** each tenant / **the primary tenant for the whole organization**. This is the same as document and contract types (ADR 0019, ADR 0020): one list for every branch, so reports across branches agree.
- **Holidays:** organization-wide only / per tenant only / **both**. The primary tenant's holidays apply to every tenant (Nowruz). A tenant adds its own (a branch trip).
- **Online classes:** an Adobe Connect integration (LMS) / **only a meeting link for now**. The user chose the link. A provider integration can come later as a driver. *(2026-11-08: platforms and Adobe Connect added, the link became a room, [ADR 0073](0073-online-class-platforms.md).)*
- **Sub-classes:** none / **one level, whose attendees must be attendees of the parent class**. For example, a lab group of a school class.

## Decision
- New module `Modules/Class` (PHP 8 accepts `Class` in a namespace; the class model is `Classroom`, because `Class` is not a valid class name).
- **Tables:**
  - `class_terms` (`Term`) and `class_roles` (`ClassRole`): defined in the primary tenant; read from anywhere with `definedTerms()` / `definedRoles()`. A term that is in use (classes, score periods, academic records) can't be deleted, only deactivated; the delete dialog says so.
  - `class_holidays` (`Holiday`): per tenant, plus the primary tenant's (`Holiday::applyingIn($tenant)`); a single day or a date range.
  - `classrooms` (`Classroom`): per tenant. It has an optional term, a parent class (one level), title and code (unique per tenant), default location, capacity and dates. [ADR 0073](0073-online-class-platforms.md) moved the meeting link to dated online rooms. [ADR 0115](0115-session-delivery-mode.md) moved the delivery mode to schedules and sessions.
  - `class_members` (`ClassMember`): user + class role + `joined_on` / `left_on`. Leaving sets `left_on`; the row stays for the class's history, and a person coming back reuses it.
- **Class role flags:**
  - `is_attendee`: attendance is taken for them, and they count toward the capacity.
  - `session_activities`: what its members do in each kind of session. It replaced `takes_attendance` and `records_content` ([ADR 0235](0235-class-role-session-activities.md)).
  - `allowed_role_ids`: the system roles a member must hold in the class's tenant (empty = any member of the tenant).
- **Rules** are in [ClassMembers](../../Modules/Class/app/Services/ClassMembers.php), not in the form:
  - A member holds a role in the class's tenant, and one the class role allows.
  - No duplicate role for one person in one class.
  - Attendees fit the capacity.
  - A sub-class's attendees are current attendees of its parent.
- **Admin group «کلاس‌ها»:**
  - «کلاس‌ها»: every tenant. Created and edited in a modal from the classes list; the class detail page has no edit button in its header. (Replaced by ADR 0061: no tabs, row actions instead.) The class page started with «اطلاعات»: grouped sections for class details, delivery/dates and notes, with muted labels and emphasized values in responsive fact cards (including module-provided entries). The main tabs use related icons and a clearly colored active state, with scoped light/dark styling and Filament’s narrow-screen overflow handling. It has the tab «اعضا» plus tabs other modules add through `ModelRelationManagers`, so `School` can add its own without Class depending on it.
  - «ترم‌های آموزشی» and «نقش‌های کلاس»: primary tenant only.
  - «تعطیلات»: every tenant. The organization's holidays are listed but can't be edited outside the primary tenant.
- The create and edit dialogs group the term with its dates, keep class details in a responsive grid with more vertical space between rows, and put the optional platform settings under «کلاس آنلاین». Save actions stay visible when the dialog scrolls.
- In dark mode, the sections have rounded corners, a faint white border, and darker translucent header bars with muted 15 px headings. The dialog header and action footer share the same background color.
- Both form sections can be collapsed independently and start expanded. Opening and closing animate in supported browsers when reduced motion is off. The form body scrolls inside the window so the action bar stays at the bottom as the window is resized or switched to full screen.
- The details section groups switches in a shared row below the description, with a single column in narrow dialogs. Optional modules contribute switches through `ClassroomExtensions`.
- The class dialogs are the reference for the [shared admin form and dialog pattern](0218-admin-form-and-dialog-pattern.md).
- The create and edit dialogs reveal editable dates through «بازهٔ اختصاصی کلاس». The edit dialog opens with custom saved dates visible ([ADR 0229](0229-default-class-date-range.md)).
- **Permissions:** managing members needs `Update:Classroom`; there is no separate permission.

## Consequences
- Any organization can name its own people in a class (فراگیر، مدرس، ناظر، پشتیبان، کمک‌مربی…), and their flags decide who takes attendance and who records content in the next steps.
- Class roles hold role ids. A deleted system role leaves a dead id, which is ignored. A class role can't be deleted while someone holds it.
- Learners are users with a role in the tenant. The class doesn't link to the `students` row, so Class doesn't depend on Student. A learner who leaves the tenant (roles removed) stays a class member until `left_on` is set.
- Class subjects (several subjects with different teachers in one class) come with the schedules (step 2), as part of a schedule entry.
- The `School` module will add grade and subjects to classes through hooks (tabs, its own tables); Class stays generic.

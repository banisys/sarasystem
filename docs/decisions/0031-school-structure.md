# 0031 — School module, part A: stages, grades, curricula and academic records

- **Date:** 2026-10-29
- **Status:** accepted

## Context
Classes ([ADR 0022](0022-classes.md)–[ADR 0030](0030-homework-submissions.md)) are generic. A school also needs:
- its grade tree (دوره ← پایه, majors in upper secondary);
- each grade's subjects with coefficients (ضریب);
- which grade a class is;
- each pupil's grade per academic year.

Later it needs scores and report cards (part B, its own ADR).

The legacy LMS `School` module:
- had `schl_years`, a grade tree (`schl_grades`), and subjects per grade **and year** with `score_factor` (`schl_courses`, remade every year);
- had report cards with a fixed list of periods and a hand-typed average;
- had no score book for teachers.

Its other school parts (exam balances, supporter reports to parents, left students, school services, advising times) are left out for now, by the user's choice. LMS data is not migrated.

## Options considered
- **Where:** in Class / Student, or **a `School` module on top of them**. Class and Student stay generic and don't know School. An organization that is not a school doesn't enable it.
- **Academic year:** a new table / **Class's terms** (a school year is a term).
- **Grades:** fixed in code (the Iranian system) / **defined in the head office**:
  - stages, each with its score scale for part B (numeric out of 20, or descriptive);
  - grades in stages; a grade «رشته دارد» for upper secondary;
  - majors.

  The order learners move up in is the stages' order, then the grades'.
- **Curriculum:** per grade and year (LMS) / **per grade (and optionally major)**: subject (Class's subjects), coefficient, weekly hours. It is set once and not copied every year. A row without a major is for every major.
- **A class's grade:** a column in Class / **a School table and a Class hook**. `ClassroomExtensions` (Class) lets modules add form fields (which load and save themselves), page entries, and list columns and filters. In «ایجاد کلاس», the «تابع برنامهٔ درسی رسمی» toggle starts off. Turning it on links the class to the standard curriculum for the selected «پایه» and, for grades with majors, «رشته». The edit form lets staff manage the assignment directly.
- **The pupil's grade per year («پرونده‌ی تحصیلی»):**
  - **Filled in automatically:** an attendee who joins a top-level class with a grade and a term gets that grade, major and class for the term. Changing the class's grade moves its learners' records. The record can also be edited by hand.
  - **Promotion:** a bulk action makes next year's records one grade up, in the same major when the next grade has majors and with no class yet. Learners in the last grade are counted as graduated. Those who already have a record for that year are skipped.

## Decision
- **Module:** `Modules/School`, enabled; it depends on Class and Student.
- **Tables:**
  - primary tenant: `school_stages` (`Stage`: title, scale, order), `school_grades` (`Grade`: stage, title, `has_majors`, order), `school_majors` (`Major`);
  - `school_curricula` (`Curriculum`: grade, major or null, subject, coefficient, weekly hours, order). Grade editors can attach one private PDF book per curriculum entry through the create and edit forms.
  - per tenant: `school_classroom_grades` (`ClassroomGrade`), `school_enrollments` (`Enrollment`: user, term, grade, major, class; one per tenant, user and term).
- **Service** [Enrollments](../../Modules/School/app/Services/Enrollments.php): `setClassroomGrade()`, `memberJoined()` (on `ClassMember::created`), `save()` (one record per term; a major only and always for grades with majors), `promote()`.
- **Admin group «مدرسه»:**
  - «پرونده‌های تحصیلی»: per tenant, with filters by year, grade, major and class, and the bulk action «ارتقا به سال بعد».
  - Primary tenant only: «دوره‌های تحصیلی», «پایه‌ها و برنامه‌ی درسی», «رشته‌ها». The «برنامه‌ی درسی» row action opens the grade's curriculum table, with «ایجاد درس» in the page header for grade editors. The heading opens [page help](0065-page-help.md) with one guide shared across grade records. Grade details are edited from the grade list.
  - Classes get «پایه / رشته» in the form, on the page, and as a list column and filter.
  - The «پرونده‌ی تحصیلی» learner row action opens the learner’s academic records in the current branch ([ADR 0213](0213-learner-row-actions.md)).
- **Iranian reference catalog:** `docker compose exec -u sail laravel.test php artisan module:seed School` loads the 6–3–3 structure and the four upper-secondary academic majors in the primary tenant. It registers Class subjects and links them to each grade or grade-major combination. The seeder adds missing entries and keeps existing edits. Class assignments and student academic records are created through the regular School workflows.
- The [catalog](../../Modules/School/database/seeders/iranian-curriculum.php) uses the [Ministry's primary and lower-secondary curriculum materials](https://www.roshdmag.ir/fa/article/21293/) and the [upper-secondary academic tables and teaching periods](https://www.roshdmag.ir/Roshdmag_content/media/Magazine2/fa/2016/8/1303.pdf#page=28). Weekly hours represent teaching periods and are blank where the allocation was unverified. Curriculum weights use the existing default of 1. Vocational curricula, school-selected electives and alternate religious instruction are outside this catalog.

## Consequences
- Class uses a school's subjects, coefficients and grade scales to calculate academic report cards ([ADR 0171](0171-grading-in-class.md)).
- The calendar's teaching schedule form offers the assigned grade's common subjects and the subjects for the class's major ([ADR 0177](0177-curriculum-subjects-for-teaching-schedules.md)).
- Official teaching plans save a grade and, where applicable, a major assignment and offer subjects from that curriculum ([ADR 0178](0178-official-curriculum-in-teaching-plans.md)).
- Admission (Student programs) doesn't set a grade yet. A pupil's record starts when they join a class with a grade, or is made by hand.
- Grades and majors are not deleted while classes or records use them; stages while they have grades.

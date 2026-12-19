# Glossary

Domain terms used in this project. Include the Persian term when the UI or users use it.

## Domains
| Term | Persian | Meaning |
|---|---|---|
| LMS | سامانه مدیریت یادگیری | Learning Management System: courses, content, exams, learner progress. Also the name of the legacy project at `../LMS`. |
| TMS | سامانه مدیریت آموزش | Training Management System: planning and running training programs, trainers, schedules, enrollments. |
| SIS | سامانه اطلاعات دانش‌آموزی | Student Information System: students, classes, attendance, grades, report cards, parents. |

## Organization & school structure
| Term | Persian | Meaning |
|---|---|---|
| Saraye Danesh | سرای دانش | The school chain that uses the system; "sarayedanesh" is also the name of the original Laravel 6 system. |
| Head office | ستاد | Central office over all schools (roles `main_office_*`). |
| Head-office member | عضو ستاد | A user who holds any role in the primary tenant. They automatically have their head-office permissions in every branch, unless one is taken away there ([ADR 0238](decisions/0238-organization-wide-role-permissions.md)). |
| Tenant | مدرسه / شعبه / واحد | One organizational unit of the installation: a school, a branch or a department ([ADR 0002](decisions/0002-tenancy-model.md)). The UI label is configurable per installation. Head office is a tenant too. Replaces LMS's instance + school. |
| Default role | نقش پیش‌فرض | One of the nine global roles every installation starts with, whatever the organization is (`org_admin`, `tenant_manager`, `education_officer`, `registrar`, `finance_officer`, `instructor`, `learner`, guardian, `staff`). Fixed key, changeable label and permissions; can't be deleted ([ADR 0039](decisions/0039-default-roles.md)). |
| Direct permission | دسترسی مستقیم | A permission granted to one account in a specific branch, in addition to the permissions from its roles ([ADR 0196](decisions/0196-direct-user-permissions.md)). |
| Taken-away permission | دسترسی گرفته‌شده | A role permission denied to one account in one branch, without changing the role ([ADR 0203](decisions/0203-taking-role-permissions-from-an-account.md)). |
| Instance | | (legacy LMS) A site in LMS's multi-site setup. Each school branch is one instance; most data has `instance_id`. Maps to Tenant. |
| School | مدرسه | (legacy LMS) `schl_schools`, tied to an instance. In Madreseyeto a school is simply a Tenant. |
| Academic year | سال تحصیلی | `schl_years`, from about 1 Shahrivar to 31 Mordad. Most operational data is year-scoped. |
| Grade | پایه | Node in the grade tree: stage (دبستان، متوسطه اول، متوسطه دوم) → grade (هفتم…), with a major for upper secondary (تجربی، ریاضی، انسانی). (legacy LMS; school-only, so not built into Madreseyeto's learners: a school offers grades as programs, ADR 0018.) |
| Shared / optional | مشترک | Grades or classes shared across grades/majors; a student can have optional classes besides the main class. |
| Classroom | کلاس | (legacy LMS) A class of students in a school/grade/year (`schl_classrooms`). In Madreseyeto a class is generic; see Classes below. |
| Classroom plan | برنامه کلاس | A course (subject) taught in a classroom by a teacher (+ supporter), possibly shared with other classrooms. |
| Weekly schedule | برنامه هفتگی | Recurring time slots of classroom plans. |
| Activity / activity session | فعالیت / جلسه | Teaching activity and its individual sessions (often online classes via Adobe Connect), with attendance and homework. |
| Supporter | پشتیبان | Staff member who follows up on students for a course/class. |
| Left student | دانش‌آموز انصرافی | A student who left the school mid-year. |
| Advising time | وقت مشاوره | Booked counselling/advising slots. |
| Report card | کارنامه | Term/year result of a student; lesson scores feed it. |
| Exam balance | تراز آزمون | Normalized/weighted exam score per balance type. |
| Practice exam | آزمون تمرینی | A repeatable online exam within its configured window that saves answers without grades and lets learners reveal individual solutions ([ADR 0121](decisions/0121-practice-exams.md)). |

## Finance & admin
| Term | Persian | Meaning |
|---|---|---|
| Main contract | قرارداد اصلی / شهریه | Student tuition contract (no `parent_id`). |
| Supplementary contract | قرارداد تکمیلی | Extra contract attached to a main contract (`parent_id` set). |
| School service | خدمات مدرسه | Items/services sold to students (books, packages), requested via service requests. |
| Leave | مرخصی | Staff leave request, approved through leave groups/operators. |
| National code | کد ملی | 10-digit Iranian national ID with a check digit; a login identifier (`users.national_code`, unique; up to 12 characters so a foreign national's کد اتباع fits). |
| Login identifier | شناسه‌ی ورود | Mobile, national code or email, typed in one field on `/login` (ADR 0004). |
| OTP / login code | کد یکبارمصرف | 6-digit SMS code for logging in without a password. |
| Staff / panel user | کارمند | A user holding, in a tenant, a role with «ورود به پنل مدیریت» on (`grants_admin_panel`, ADR 0237); only staff (and super admins) can enter the admin panel, and only for their tenants. |
| Super admin | مدیر کل سیستم | Holder of the global `super_admin` role (in any tenant): installation-wide, bypasses all permission checks, manages tenants and role definitions. |
| Primary tenant | شعبه‌ی اصلی | The one tenant whose public home page is the site root `/` (ADR 0009); chosen by a super admin. |
| Module | ماژول | One switchable feature of the installation (`Modules/{Name}`: classes, contracts, exams, …). A client may have only some of them; super admins switch them in «ماژول‌ها» ([ADR 0042](decisions/0042-module-manager.md)). A module can `requires` others ([ADR 0041](decisions/0041-independent-modules-per-feature-licensing.md)). |
| Site page | صفحه | A public page of one tenant's site at a path such as `/about-us` (`Site` module, ADR 0010); the page at `/` is the tenant's home page, which every tenant has. Its content will be made of widgets. |
| Widget | ویجت | A building block of a site page's content (HTML, …), placed in order with the page builder (ADR 0011). Not the same as a Filament dashboard widget. |
| Page sidebar | سایدبار | A narrower widget column to the right or left of a site page's main column, switched on or off per page ([ADR 0242](decisions/0242-site-page-sidebars.md)). |
| Call to action | دعوت به اقدام | A page widget: a colored band with a heading and one or two buttons that ask the visitor to act, e.g. register ([ADR 0243](decisions/0243-content-widgets.md)). |
| Site menu | منو | A named tree of links of one tenant's site (to its pages, to any address, or a title over a submenu), made in «وب‌سایت → منوها» and chosen per tenant in the tenants list («منوی سایت»), shown in that tenant's site header (ADR 0012). |
| Page builder | صفحه‌ساز | The admin screen where a site page's widgets are added and ordered (`pages/{id}/builder`, ADR 0011). |
| Impersonation | ورود با حساب کاربر | A super admin temporarily logged in as another user, with a way back to their own account (ADR 0008). |
| Cartable | کارتابل | Workflow inbox. «کارتابل من» lists cases assigned to the user and cases waiting for their overdue follow-up across accessible branches ([ADR 0207](decisions/0207-cartable-across-branches.md)). |
| Workflow | فرایند | An installation-wide approval definition shared by all tenants ([ADR 0036](decisions/0036-tenant-independent-workflow-definitions.md)): ordered steps, each sent to a role or a person in a tenant, with the actions allowed there (ADR 0016). Hiring uses one per job position. |
| Customizable form | تنظیم فرم / فیلدهای فرم | A form each organization sets up for itself (ADR 0017): built-in fields required / optional / not asked («پرسیده نشود»), plus **added fields** («فیلدهای اضافه») of its own; for the whole form and per record (e.g. per job position). |
| Workflow case | پرونده | One record (e.g. a job application) going through a workflow; it has a current step, an assignee and a history. |
| Step deadline | مهلت مرحله | An optional elapsed-time limit from the case's entry into a workflow step. An open step past its deadline triggers cartable follow-up by a designated person or role ([ADR 0205](decisions/0205-workflow-step-deadlines.md)). |
| Claim | برداشتن کار | Taking a case so it leaves the cartable of the step role's other holders; release gives it back. |
| Employee | کارمند | A person employed in a tenant (`employees`): personnel code, employment type, status, dates; created by the last approval of a hiring workflow. Not the same as "staff" (panel access). |
| Entity group | گروه | Group of users used for routing approvals (verifiers) and access. |
| Block | بلوک / ویجت | A configurable widget placed in theme regions (header, sidebar, …) per route and instance. |

## Exams (`Exam` module, [ADR 0013](decisions/0013-exams.md))
| Term | Persian | Meaning |
|---|---|---|
| Question bank | بانک سؤال | A named set of questions of one tenant. A question can be in several banks. Teaching staff can keep personal banks private or share them with authorized colleagues in the same tenant ([ADR 0089](decisions/0089-shared-question-library-and-session-exam-generation.md)). |
| Question category | دستهٔ سؤال | An optional classification for a question. Categories form a tree in each tenant, and filtering by a category also includes its descendants. |
| Question tag | برچسب سؤال | A reusable label from the tenant’s catalog. A question can have several tags alongside its category. [ADR 0082](decisions/0082-question-tags.md). |
| Exam group | گروه آزمون | An optional label from a branch catalog that groups related exams for filtering. [ADR 0104](decisions/0104-exam-groups.md). |
| Choice / written question | چندگزینه‌ای / تشریحی | A choice question has options with exactly one correct and is graded automatically; a written (descriptive) answer is graded by staff. |
| Model answer | پاسخ نمونه | An optional reference solution for staff grading a written question. The attempt keeps the version available when it started. |
| Fill-in-the-blank question | سؤال جای خالی | A question with one short inline answer, graded against a list of accepted answers. |
| Exam section | بخش آزمون | One row of an exam's «سؤال‌ها»: take N active questions from one bank when an attempt starts. |
| Participant | شرکت‌کننده | Who may take an exam: users chosen by name, holders of a chosen role in the exam's tenant, or (for session exams) attendee members on the session date. |
| Session exam | آزمون جلسه | An independent copy of a prepared exam for one class session; its attempts/results are separate from other sessions. The host supplies membership and staff permissions through the optional Exam context contract ([ADR 0079](decisions/0079-exams-in-class-sessions.md)). |
| Attempt | شرکت در آزمون | One sitting of an exam by a user. It keeps a copy of the questions as they were served; its score is set once every answer is graded. |
| Grace time | زمان ارفاق | Minutes after an attempt's deadline during which answers are still accepted (slow connections). After it the attempt closes with its saved answers. |
| Negative marking | نمره‌ی منفی | Every N wrong choice answers cancel one right one (a wrong answer costs 1/N of its question's score). |

## Hiring and admission
| Term | Persian | Meaning |
|---|---|---|
| Job application | درخواست همکاری / متقاضی همکاری | What someone sends through the public «همکاری با ما» form (`JobApplication`, [ADR 0014](decisions/0014-job-applications.md)). Open until it is rejected or the applicant is hired; one open application per national code. LMS called it «پیش ثبت نام کارمند» (employee preregister). |
| Job position | موقعیت شغلی | A job offered in the «همکاری با ما» form (`JobPosition`). In LMS these were the school admin roles. |
| Foreign national code | کد اتباع | 12-digit identifier of a foreign national, used instead of the کد ملی. |
| Learner | فراگیر (دانش‌آموز / دانشجو / هنرآموز / کارآموز) | A person or role put into classes so that education happens: a pupil, a university student, an institute's trainee or an employee in training (`Student` module, `students`, [ADR 0018](decisions/0018-student-preregistration.md)). One row per tenant: learner code, status, dates. Called as the installation says (`LEARNER_LABEL`). |
| Guardian / ward | ولی (والد، سرپرست) / فرزند | A user who is another user's parent or guardian (پدر، مادر، سرپرست قانونی), and the user they look after (`guardianships`, [ADR 0027](decisions/0027-guardians.md)). Linked between users, for every tenant; the guardian gets the guardian role in the ward's tenant and sees the ward's classes read only. |
| Login mobile | موبایل ورود | The mobile on a learner's account: their own, or — for a child without one — a parent's, kept in step with it ([ADR 0028](decisions/0028-guardian-details-and-login-mobile.md)). |
| Program | برنامه‌ی آموزشی (admin list: «فراخوان‌های ثبت‌نام») | What people preregister for, defined by the organization: «پایه هفتم», «کارشناسی کامپیوتر», «زبان انگلیسی - مقدماتی», «دوره‌ی بدو خدمت» (`Program`). Each has an optional admission workflow and its own form setup. Managed centrally, it may be offered in selected tenants or all active tenants ([ADR 0035](decisions/0035-program-tenant-availability.md)). |
| Preregistration | پیش‌ثبت‌نام / متقاضی ثبت‌نام | What someone sends through the public «پیش‌ثبت‌نام» form for a program (`Preregistration`). Open until it is rejected or the applicant is admitted; one open preregistration per national code. |
| Admission | پذیرش | The workflow a preregistration goes through; its last approval creates the user and the learner row in the chosen tenant. |
| Document type | نوع مدرک | A kind of document people have (کارت ملی، شناسنامه، مدرک تحصیلی…), defined once in the head office with file limits, expiry and staff upload/review roles. Which documents are requested is configured separately in each public form, globally and per job position/program ([ADR 0019](decisions/0019-documents.md), [ADR 0034](decisions/0034-document-requests-per-form.md)). |
| Document | مدرک | One person's files of one document type, pending / approved / rejected, maybe with an expiry date. Attached to the applicant record, then to the employee / learner. |
| Document holder | دارنده‌ی مدرک | A kind of person who has documents (employee, learner), described by its module to the core (`DocumentHolder`). |
| Contract type | نوع قرارداد | A kind of contract (قرارداد کارمند تمام‌وقت، قرارداد شهریه…), defined once in the head office: for whom, its text with merge tags, its fields and how it is signed ([ADR 0020](decisions/0020-contracts.md)). |
| Contract | قرارداد | One person's contract of a type: a draft (پیش‌نویس) while being prepared, issued (صادر شده / در انتظار امضا) once its text is fixed and numbered, then signed (امضا شده) or cancelled (لغو شده). In LMS a student's main contract was the tuition contract. |
| Amendment | الحاقیه | A contract added to a signed contract to change some of its terms, made with a contract type marked «الحاقیه است»; numbered after its main contract, e.g. `K-12/1` ([ADR 0021](decisions/0021-contract-amendments-renewals-reminders.md)). Not the same as LMS's supplementary contract (قرارداد تکمیلی), which was a second tuition contract. |
| Renewal | تمدید | A new contract for the period after a signed contract, its terms filled from it; at most one per contract unless cancelled (ADR 0021). |
| Contract party | طرف قرارداد | A kind of person who signs contracts (employee, learner), described by its module to the core (`ContractParty`). |
| Merge tag | برچسب | A placeholder in a contract text, e.g. «نام و نام خانوادگی», replaced by the contract's value when it is issued; blank values print as dots to fill in by hand. |
| Electronic signature | امضای الکترونیکی | Accepting an issued contract in the user panel with an SMS code sent to one's own mobile; time, mobile and IP are kept. Not a certificate-based digital signature. |
| Step extension | تنظیمات اضافه‌ی مرحله | Work a module adds to workflow steps, e.g. documents to upload or check, or contracts to prepare, before the step can be approved (`StepExtension`, ADR 0019, ADR 0020). |

## Self-paced courses ([ADR 0135](decisions/0135-self-paced-courses.md))

| Term | Persian | Meaning |
|---|---|---|
| Course | دورهٔ خودآموز | A branch-owned program of on-demand lessons. Learners enroll and progress independently of scheduled class sessions. |
| Course category | دسته‌بندی دوره | A node in the branch catalog tree, used to classify courses and filter the catalog by branch of the tree. |
| Course section | بخش دوره | An ordered group of lessons within a course. |
| Course lesson | درس دوره | A unit of learning that can mix text, one video, one audio file, up to five attachments and one exam ([ADR 0155](decisions/0155-course-lesson-content-and-exam-code.md)). |
| Course teacher profile | پروفایل مدرس دوره | A branch member’s qualifications, teaching experience and biography in the Course directory. |
| Course enrollment | ثبت‌نام دوره | A branch member’s access to a course’s lessons and progress, with optional access dates and revocation. |

## Classes (`Class` module, [ADR 0022](decisions/0022-classes.md))
| Term | Persian | Meaning |
|---|---|---|
| Class | کلاس | A group of people of one tenant who meet on a schedule: «هفتم الف», «زبان انگلیسی - مقدماتی ۲», «دوره‌ی ایمنی کارگاه» (`Classroom`). Each session has a delivery mode. A class may have a capacity. |
| Online platform / online room | بستر کلاس آنلاین / اتاق کلاس آنلاین | Where an online class meets: a link (Google Meet, Skyroom, …) or a server the system talks to (Adobe Connect, «سرور کلاس آنلاین», `OnlineServer`). Teaching schedules and individual teaching or non-instructional sessions can choose their own class-owned room (`ClassOnlineRoom`). Earlier class-level rooms remain available by date ([ADR 0227](decisions/0227-online-platform-per-schedule-or-session.md)). On Adobe Connect a room can be reused or have one meeting per session ([ADR 0074](decisions/0074-online-room-per-session.md)). |
| Sub-class | زیرکلاس | A class under another class (one level), e.g. a lab group; its attendees come from the parent class. |
| Term | ترم آموزشی | A teaching period defined in the head office. A term can be an academic year, an institute term, or a company training round. |
| Class role | نقش کلاس | What a person is in a class (فراگیر، مدرس، ناظر، پشتیبان…), separate from system roles; it says whether its members are attendees and which session activities they have. |
| Session activity | فعالیت جلسه | Something done in a class's session: attendance, content and homework, grading homework, exams, seating, gallery, reminders, hosting the online room. A class role grants them separately for teaching, non-instructional and exam sessions ([ADR 0235](decisions/0235-class-role-session-activities.md)). |
| Attendee | شرکت‌کننده | A class member whose class role is marked «شرکت‌کننده است»: attendance is taken for them and they fill the capacity. |
| Class member | عضو کلاس | A user in a class with a class role, from a join date to a leave date (`ClassMember`). |
| Holiday | تعطیلی | Days without classes; the head office's are the whole organization's, a tenant's are its own. |
| Subject | درس | What a schedule teaches (ریاضی، Speaking، ایمنی کار), defined in the head office; optional ([ADR 0023](decisions/0023-class-schedules-and-sessions.md)). |
| Schedule | برنامه‌ی کلاس | When a class meets: once, daily, weekly or monthly (Jalali months), every N, between two dates, at a time, optionally with a subject, a teacher and a place (`ClassSchedule`). Replaces LMS's classroom plan + weekly schedule. |
| Session | جلسه | One meeting of a class (`ClassSession`), built from a schedule or added by hand; scheduled, held or cancelled. Replaces LMS's activity session. |
| Delivery mode | روش برگزاری | Whether a session meets in person or online. A teaching schedule supplies the mode to its generated sessions ([ADR 0115](decisions/0115-session-delivery-mode.md)). |
| Shared teaching schedule | برنامهٔ درسی مشترک | One recurring timetable managed together for several classes in a branch. Each class has its own calendar sessions ([ADR 0193](decisions/0193-shared-teaching-schedules.md)). |
| Non-instructional session | جلسه‌ی غیر درسی | A session added by hand to a class calendar without a subject. |
| Shared non-instructional session | جلسهٔ مشترک | A non-instructional session registered in several class calendars in one submission, with a session record for each class ([ADR 0232](decisions/0232-shared-non-instructional-sessions.md)). |
| Exam session | جلسهٔ آزمون | A dated sitting on the class calendar. It can host an online session exam when the Exam module is enabled ([ADR 0084](decisions/0084-class-exam-schedules.md)). |
| Shared exam session | جلسه آزمون مشترک | An exam sitting submitted once for several classes in the same branch. Each class has its own session record ([ADR 0231](decisions/0231-shared-exam-sessions.md)). |
| Exam invigilator | مراقب آزمون | An employee assigned to supervise an exam session. The employee may come from any branch ([ADR 0085](decisions/0085-exam-invigilators.md)). |
| Exam seating plan | چیدمان صندلی‌های آزمون | A saved grid of attendee assignments and empty seats for one exam session ([ADR 0087](decisions/0087-exam-seating.md)). |
| Substitute teacher | مدرس جایگزین | Who teaches one session instead of one of its teachers; the session's other teachers still teach ([ADR 0068](decisions/0068-several-teachers-per-session.md)). |
| Clash | تداخل | Two sessions at overlapping times with the same teacher (in any tenant), the same class or the same place (in the tenant); refused. |
| Attendance | حضور و غیاب | Whether each attendee was at a session: present (حاضر), late (تأخیر, with minutes), absent (غایب) or excused (غیبت موجه) ([ADR 0024](decisions/0024-class-attendance.md)). Taken by any of the session's teachers or substitutes and members whose class role grants it; taking it marks the session held (برگزارشده). An absence is sent once by SMS to the guardians with «پیامک» on ([ADR 0029](decisions/0029-absence-sms.md)). |
| Teaching plan | طرح درس | A course outline: topics in order, each taking some sessions (`TeachingPlan`), defined in the head office; a schedule follows one ([ADR 0025](decisions/0025-teaching-plans-and-session-content.md)). |
| Topic | سرفصل | One item of a teaching plan (`PlanTopic`); finished when a session records it. Unfinished topics are forecast over the coming sessions. |
| Free session | جلسه‌ی آزاد | A session without a class, with hosts (میزبان), guests (مهمان) and participants (شرکت‌کننده) chosen from the branch's users; managed in «مدیریت کاربران → جلسات آزاد» ([ADR 0216](decisions/0216-free-sessions.md)). |
| Session content | مطالب جلسه | What a session covered: topics finished, a summary, homework (تکلیف) with a due date, and materials (files). |
| Session reminder | یادآوری جلسه | A staff note left for a specific upcoming session and shown in its details ([ADR 0119](decisions/0119-session-reminders.md)). |
| Homework hand-in | تحویل تکلیف | A learner's answer and/or files for a session's homework (`HomeworkSubmission`), changeable until graded, marked «با تأخیر» after the due day; the teacher gives a score (out of the homework's «نمره از») and feedback ([ADR 0030](decisions/0030-homework-submissions.md)). |
| Academic calendar | تقویم جلسات | The user-panel calendar of a person's teaching and exam sessions (Jalali month by default, with day and week views) in the classes they are in or teach; teachers take attendance and record content there ([ADR 0026](decisions/0026-my-classes.md)). |

## Step-by-step tutorial (`Tutorial` module, [ADR 0040](decisions/0040-step-by-step-tutorial.md))
| Term | Persian | Meaning |
|---|---|---|
| Scenario | سناریو | A tutorial for one kind of client (language institute, school, company): chapters of missions done in order. |
| Mission | مأموریت / گام | One task of a scenario, with steps, who does it, a link, maybe an account to sign in with, and a check that ticks it. |
| Tutorial run | | A person's way through a scenario: missions done and the rows made. One per person. |
| Tutorial mode | حالت آموزش | While on (session), every row made belongs to the run; «شروع دوباره» deletes them. |
| Sample-data batch | دسته‌ی داده‌ی نمونه | One run of «ساخت داده‌ی نمونه»: a class with everything around it, with a code (`SMP-0001`); «حذف داده‌ها» deletes every row it made ([ADR 0046](decisions/0046-sample-class-data.md)). |

## School (`School` module, [ADR 0031](decisions/0031-school-structure.md))
| Term | Persian | Meaning |
|---|---|---|
| Stage | دوره‌ی تحصیلی | A part of school with its grades and score scale: دبستان، متوسطه اول، متوسطه دوم (`Stage`), defined in the head office. |
| Grade (Madreseyeto) | پایه | A year of school in a stage, e.g. هفتم (`Grade`); grades of upper secondary have majors. The stages' order, then the grades', is the order pupils move up in. |
| Major | رشته | ریاضی و فیزیک، علوم تجربی، ادبیات و علوم انسانی (`Major`), for grades that have majors. |
| Curriculum | برنامه‌ی درسی | A grade's subjects (for every major or one), each with a coefficient (ضریب) and weekly hours (`Curriculum`). |
| Academic record | پرونده‌ی تحصیلی | A pupil's grade, major and main class in an academic year (a term) of a tenant (`Enrollment`); filled in when they join a class with a grade, made for next year by promotion (ارتقا). |
| Score period | دوره‌ی نمره‌دهی | A part of a term that gets scores and a report card, e.g. مهر، نوبت اول (`ScorePeriod`), defined in the head office: covered days, until when teachers enter scores, published or not ([ADR 0171](decisions/0171-grading-in-class.md)). |
| Continuous score | نمرهٔ مستمر | A score for classroom work during a score period, entered beside the final one («نمرهٔ پایانی») when the period takes it. The subject's result is their weighted average ([ADR 0236](decisions/0236-continuous-scores.md)). |
| Score book | ثبت نمرات (user panel), ثبت نمرات کلاس (admin) | Where a subject's teacher in a class enters each learner's score for a period: a number out of 20, or a descriptive level (خیلی خوب، خوب، قابل قبول، نیاز به تلاش بیشتر) in primary school. |
| Report card | کارنامه | (Madreseyeto) A learner's subjects and scores for a period with the weighted average (by coefficient), absences, lateness and homework average, worked out when shown; learners and guardians see it once the period is published, with a PDF. |

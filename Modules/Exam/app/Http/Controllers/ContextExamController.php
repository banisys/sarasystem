<?php

namespace Modules\Exam\Http\Controllers;

use App\Http\Middleware\ResolveCurrentTenant;
use App\Models\Tenant;
use App\UserPanel\UserPanel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Exam\Enums\QuestionType;
use Modules\Exam\Enums\ResultVisibility;
use Modules\Exam\Enums\RetakePolicy;
use Modules\Exam\Models\AttemptAnswer;
use Modules\Exam\Models\Exam;
use Modules\Exam\Models\ExamAttempt;
use Modules\Exam\Models\ExamGroup;
use Modules\Exam\Models\Question;
use Modules\Exam\Models\QuestionBank;
use Modules\Exam\Services\ContextExams;
use Modules\Exam\Services\ExamPaperPreview;
use Modules\Exam\Services\ExamTaking;
use Modules\Exam\Support\ExamContext;
use Modules\Exam\Support\ExamContexts;
use Modules\Exam\Support\QuestionLibrary;
use Modules\Exam\Support\SessionExamSettings;

class ContextExamController extends Controller
{
    public function show(Request $request, string $type, int $context, ExamContexts $contexts, ContextExams $exams, QuestionLibrary $library): Response
    {
        $host = $this->contextForVisit($request, $type, $context, $contexts);
        $query = $exams->query($host);
        if (! $host->canManage) {
            $query->published()->forParticipant($request->user());
        }

        $records = $query->withCount('attempts')->latest('id')->get();
        $groups = $host->canManage
            ? ExamGroup::query()->where('tenant_id', $host->tenantId)->orderBy('title')->get(['id', 'title'])->keyBy('id')
            : collect();
        $results = $host->canManage
            ? ExamAttempt::query()->whereIn('exam_id', $exams->query($host)->where('is_practice', false)->select('id'))
                ->with(['user', 'exam'])->latest('id')->paginate(25)->through(fn (ExamAttempt $attempt): array => [
                    'id' => $attempt->id,
                    'name' => $attempt->user->name,
                    'exam' => $attempt->exam->title,
                    'status' => $attempt->status->getLabel(),
                    'score' => $attempt->score,
                    'total_score' => $attempt->exam->total_score,
                    'url' => route('exams.context.review', [$type, $context, $attempt]),
                ])
            : null;

        return Inertia::render('Exam::Context', [
            'context' => ['type' => $type, 'id' => $context, 'title' => $host->title, 'back_url' => $host->backUrl, 'can_manage' => $host->canManage,
                'paper_url' => $host->paperUrl(), 'host_label' => $host->hostLabel, 'uses_host_window' => $host->startsAt !== null || $host->endsAt !== null,
                'can_create' => $host->canManage && $host->allowsDirectCreation && (! $host->isFormalSession() || $records->isEmpty())],
            'settings_form' => $host->canManage ? [
                'formal_session' => $host->isFormalSession(),
                'defaults' => SessionExamSettings::DEFAULTS,
                'labels' => SessionExamSettings::labels(),
                'exam_groups' => $groups->values(),
                'retake_policies' => collect(RetakePolicy::cases())->mapWithKeys(fn (RetakePolicy $policy): array => [$policy->value => $policy->getLabel()]),
                'result_visibility' => collect(ResultVisibility::cases())->mapWithKeys(fn (ResultVisibility $visibility): array => [$visibility->value => $visibility->getLabel()]),
            ] : null,
            'banks' => $host->canManage ? $library->banks($request->user())
                ->withCount(['questions' => fn (Builder $query) => $query->active()
                    ->where(fn (Builder $visible) => $library->visibleTo($visible, $request->user()))])
                ->orderBy('title')->get()->map(fn (QuestionBank $bank): array => [
                    'id' => $bank->id, 'title' => $bank->title, 'question_count' => $bank->questions_count,
                    'is_mine' => $bank->owner_id === $request->user()->id,
                ]) : [],
            'exams' => $records->map(fn (Exam $exam): array => [
                'id' => $exam->id, 'title' => $exam->title, 'is_published' => $exam->is_published,
                'is_practice' => $exam->is_practice,
                'user_panel_locked' => $host->canManage && $exam->user_panel_locked,
                'starts_at' => $exam->starts_at?->toIso8601String(), 'ends_at' => $exam->participationEndsAt()?->toIso8601String(),
                'allow_late_start' => $exam->allow_late_start,
                'attempts_count' => $host->canManage ? $exam->attempts_count : null,
                'exam_group' => $groups->get($exam->exam_group_id),
                'group_url' => $exams->mayManageSettings($host, $exam, $request->user())
                    ? route('exams.context.group.update', [$type, $context, $exam])
                    : null,
                'settings' => $exam->attempts_count === 0 && $exams->mayManageSettings($host, $exam, $request->user())
                    ? array_intersect_key($exam->attributesToArray(), SessionExamSettings::DEFAULTS)
                    : null,
                'preview_url' => $host->canManage && $exam->question_snapshot !== null
                    ? route('exams.context.preview', [$type, $context, $exam])
                    : null,
                'delete_url' => $exam->attempts_count === 0 && $exams->canDelete($host, $exam, $request->user())
                    ? route('exams.context.destroy', [$type, $context, $exam])
                    : null,
                'take_url' => $host->canParticipate && $exam->is_published ? route('exams.show', $exam) : null,
            ]),
            'results' => $results,
        ]);
    }

    public function paper(Request $request, string $type, int $context, ExamContexts $contexts, ExamPaperPreview $preview): JsonResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        abort_unless($host->isFormalSession(), 404);

        $exam = $preview->sessionExam($host->type, $host->id);
        $data = $exam === null
            ? ['paper' => ['error' => 'برای این جلسه هنوز آزمونی تعریف نشده است.'], 'notice' => null]
            : $preview->savedPreview($exam, $host->classTitle, $host->startsAt);

        return response()->json([
            'html' => $data['paper']['error'] === null ? view('exam::filament.exam-paper', ['paper' => $data['paper']])->render() : null,
            'notice' => $data['notice'],
            'error' => $data['paper']['error'],
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, string $type, int $context, ExamContexts $contexts, ContextExams $exams, QuestionLibrary $library): RedirectResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        abort_unless($host->allowsDirectCreation, 403);

        $formal = $host->isFormalSession();
        $data = $request->validate(SessionExamSettings::rules(practice: ! $formal && $request->boolean('is_practice'), formal: $formal) + [
            'is_practice' => [Rule::excludeIf($formal), 'sometimes', 'boolean'],
            'exam_group_id' => $this->examGroupRules($host),
            'banks' => ['required', 'array', 'list', 'max:10'],
            'banks.*' => ['required', 'array:bank_id,question_count,question_ids'],
            'banks.*.bank_id' => ['required', 'integer', 'distinct'],
            'banks.*.question_count' => ['required', 'integer', 'between:1,50'],
            'banks.*.question_ids' => ['sometimes', 'required', 'array', 'list', 'max:50'],
            'banks.*.question_ids.*' => ['required', 'integer', 'distinct'],
        ], attributes: SessionExamSettings::labels() + [
            'banks' => 'بانک‌های سؤال', 'banks.*.bank_id' => 'بانک سؤال',
            'banks.*.question_count' => 'تعداد سؤال', 'banks.*.question_ids' => 'سؤال‌های انتخاب‌شده',
            'banks.*.question_ids.*' => 'سؤال انتخاب‌شده',
        ]);
        $exams->generate($host, $data, $request->user(), $library);

        return to_route('exams.context', [$type, $context])->with('status', "پیش‌نویس آزمون {$host->hostLabel} ساخته شد.");
    }

    public function updateSettings(Request $request, string $type, int $context, Exam $exam, ExamContexts $contexts, ContextExams $exams): RedirectResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        $exam = $exams->query($host)->findOrFail($exam->id);
        abort_unless($exams->mayManageSettings($host, $exam, $request->user()), 403);
        $settings = $request->validate(SessionExamSettings::rules(practice: $exam->is_practice, formal: $host->isFormalSession()), attributes: SessionExamSettings::labels());
        $exams->updateSettings($host, $exam->id, $request->user(), $settings);

        return to_route('exams.context', [$type, $context])->with('status', 'تنظیمات آزمون ذخیره شد.');
    }

    public function updateGroup(Request $request, string $type, int $context, Exam $exam, ExamContexts $contexts, ContextExams $exams): RedirectResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        $exam = $exams->query($host)->findOrFail($exam->id);
        abort_unless($exams->mayManageSettings($host, $exam, $request->user()), 403);
        $data = $request->validate([
            'exam_group_id' => ['present', ...$this->examGroupRules($host)],
        ], attributes: SessionExamSettings::labels());
        $exams->updateGroup($host, $exam->id, $request->user(), $data['exam_group_id']);

        return to_route('exams.context', [$type, $context])->with('status', 'گروه آزمون ذخیره شد.');
    }

    public function bankQuestions(Request $request, string $type, int $context, int $bank, ExamContexts $contexts, QuestionLibrary $library): JsonResponse
    {
        $this->context($request, $type, $context, $contexts, manage: true);
        $actor = $request->user();
        $record = $library->banks($actor)->findOrFail($bank);
        $questions = $library->availableQuestions($record, $actor)->orderBy('exam_questions.id')
            ->get(['exam_questions.id', 'body', 'type', 'score'])
            ->map(fn (Question $question): array => [
                'id' => $question->id, 'body' => $question->body,
                'type' => $question->type->getLabel(), 'score' => $question->score,
            ]);

        return response()->json(['questions' => $questions], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function publish(Request $request, string $type, int $context, Exam $exam, ExamContexts $contexts, ContextExams $exams): RedirectResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        abort_unless($exams->query($host)->whereKey($exam->id)->exists(), 404);
        $data = $request->validate(['is_published' => ['required', 'boolean']]);
        $exams->updatePublication($host, $exam->id, $data['is_published']);

        return to_route('exams.context', [$type, $context])->with('status', 'وضعیت انتشار آزمون تغییر کرد.');
    }

    public function preview(Request $request, string $type, int $context, Exam $exam, ExamContexts $contexts, ContextExams $exams): JsonResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        $exam = $exams->query($host)->whereNotNull('question_snapshot')->withCount('attempts')->findOrFail($exam->id);

        return response()->json([
            'questions' => collect($exam->question_snapshot)->map(fn (array $question, int $index): array => [
                'index' => $index, 'body' => $question['body'], 'score' => $exam->is_practice ? null : $question['score'],
                'type' => QuestionType::from($question['type'])->getLabel(),
                'options' => array_column($question['options'] ?? [], 'text'),
            ]),
            'revision' => $exams->questionRevision($exam),
            'total_score' => $exam->is_practice ? null : $exam->total_score,
            'can_reorder' => $exams->canEditDraft($exam, $request->user()),
            'shuffled' => $exam->shuffle_questions,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function reorder(Request $request, string $type, int $context, Exam $exam, ExamContexts $contexts, ContextExams $exams): JsonResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        $data = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'order' => ['required', 'array', 'list', 'max:500'],
            'order.*' => ['required', 'integer', 'min:0', 'distinct'],
            'scores' => ['sometimes', 'required', 'array', 'list', 'max:500'],
            'scores.*' => ['required', 'numeric', 'decimal:0,2', 'between:0.25,1000'],
            'fix_order' => ['sometimes', 'required', 'boolean'],
        ], attributes: ['revision' => 'نسخهٔ پیش‌نمایش', 'order' => 'ترتیب سؤال‌ها', 'order.*' => 'جایگاه سؤال', 'scores.*' => 'بارم سؤال']);
        $updated = $exams->updateQuestions($host, $exam->id, $request->user(), $data['order'], $data['revision'], $data['scores'] ?? null, (bool) ($data['fix_order'] ?? true));

        return response()->json($updated + ['message' => 'تغییرات سؤال‌ها ذخیره شد.']);
    }

    public function destroy(Request $request, string $type, int $context, Exam $exam, ExamContexts $contexts, ContextExams $exams): RedirectResponse
    {
        $host = $this->context($request, $type, $context, $contexts);
        $exams->delete($host, $exam->id, $request->user());

        return to_route('exams.context', [$type, $context])->with('status', 'آزمون از این جلسه حذف شد.');
    }

    public function review(Request $request, string $type, int $context, ExamAttempt $attempt, ExamContexts $contexts, ContextExams $exams, ExamTaking $taking): Response
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        $this->ensureAttempt($host, $attempt, $exams);
        if ($attempt->isInProgress() && $attempt->isOverdue()) {
            $taking->finish($attempt, timedOut: true);
        }

        return Inertia::render('Exam::Review', [
            'title' => $attempt->exam->title,
            'name' => $attempt->user->name,
            'status' => $attempt->status->getLabel(),
            'can_grade' => ! $attempt->isInProgress(),
            'back_url' => $contexts->url($type, $context).'?tab=results',
            'save_url' => route('exams.context.grade', [$type, $context, $attempt]),
            'answers' => $attempt->answers()->get()->map(fn (AttemptAnswer $answer): array => [
                'id' => $answer->id, 'body' => $answer->question_body,
                'answer' => $answer->isChoice() ? $answer->optionText($answer->selected_option) : $answer->text_answer,
                'correct' => $answer->correctAnswerText(),
                'requires_manual_grading' => $answer->requiresManualGrading(), 'max_score' => $answer->max_score, 'score' => $answer->score,
            ]),
        ]);
    }

    public function grade(Request $request, string $type, int $context, ExamAttempt $attempt, ExamContexts $contexts, ContextExams $exams): RedirectResponse
    {
        $host = $this->context($request, $type, $context, $contexts, manage: true);
        $this->ensureAttempt($host, $attempt, $exams);
        $data = $request->validate(['scores' => ['required', 'array'], 'scores.*' => ['nullable', 'numeric', 'min:0']]);

        DB::transaction(function () use ($attempt, $data, $request): void {
            $locked = ExamAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($locked->isInProgress()) {
                throw ValidationException::withMessages(['scores' => 'آزمون هنوز تمام نشده است.']);
            }
            $answers = $locked->answers()->get()->keyBy('id');
            foreach ($data['scores'] as $id => $score) {
                $answer = $answers->get($id);
                if ($answer === null || ! $answer->requiresManualGrading() || ($score !== null && $score > $answer->max_score)) {
                    throw ValidationException::withMessages(['scores' => 'فقط نمرهٔ پاسخ تشریحی همین آزمون، تا سقف نمرهٔ سؤال، قابل ثبت است.']);
                }
                $score = $score === null ? null : (float) $score;
                if ($answer->score !== $score) {
                    $answer->update(['score' => $score, 'graded_by' => $score === null ? null : $request->user()->id, 'graded_at' => $score === null ? null : now()]);
                }
            }
            $locked->recalculate();
        });

        return to_route('exams.context', ['type' => $type, 'context' => $context, 'tab' => 'results'])
            ->with('status', 'نمره‌ها ثبت شد.');
    }

    private function contextForVisit(Request $request, string $type, int $id, ExamContexts $contexts): ExamContext
    {
        $actor = $request->user();

        if (Tenant::checkCurrent() && ($context = $contexts->resolve($type, $id, $actor)) !== null) {
            return $context;
        }

        abort_if($request->route()->originalParameter(UserPanel::BRANCH_PARAMETER) !== null
            || in_array($type, $contexts->sharedTypes(), true), 404);

        $tenant = $contexts->tenantForVisit($type, $id, $actor);
        abort_if($tenant === null || $tenant->isCurrent(), 404);

        $request->attributes->set(ResolveCurrentTenant::PANEL_BRANCH, $tenant);
        $context = $tenant->execute(fn (): ?ExamContext => $contexts->resolve(
            $type, $id, (clone $actor)->unsetRelation('roles')->unsetRelation('permissions'),
        ));
        abort_if($context === null, 404);

        $tenant->makeCurrent();
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $request->session()->put(ResolveCurrentTenant::SESSION_KEY, $tenant->getKey());

        return $context;
    }

    private function context(Request $request, string $type, int $id, ExamContexts $contexts, bool $manage = false): ExamContext
    {
        $context = $contexts->resolve($type, $id, $request->user());
        abort_if($context === null, 404);
        abort_if($manage && ! $context->canManage, 403);

        return $context;
    }

    private function examGroupRules(ExamContext $context): array
    {
        return ['bail', 'nullable', 'integer', Rule::exists(ExamGroup::class, 'id')->where('tenant_id', $context->tenantId)];
    }

    private function ensureAttempt(ExamContext $context, ExamAttempt $attempt, ContextExams $exams): void
    {
        abort_unless($exams->query($context)->where('is_practice', false)->whereKey($attempt->exam_id)->exists(), 404);
    }
}

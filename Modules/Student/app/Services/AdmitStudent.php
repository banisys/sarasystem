<?php

namespace Modules\Student\Services;

use App\Documents\ApplicantDocuments;
use App\Events\ApplicantAccepted;
use App\Guardians\GuardianException;
use App\Guardians\Guardians;
use App\Models\Tenant;
use App\Models\User;
use App\Workflow\WorkflowActionDenied;
use Modules\Student\Enums\PreregistrationStatus;
use Modules\Student\Exceptions\StudentRegistrationException;
use Modules\Student\Models\Preregistration;
use Modules\Student\Models\Student;

/**
 * The last step of admission (ADR 0018): the applicant becomes a user (or
 * an existing user with the same national code is reused), gets roles in
 * the chosen tenant and a learner row there, the parents given in the form
 * become guardians (ADR 0028), and the preregistration is closed as
 * admitted. Runs inside the workflow engine's
 * transaction.
 */
class AdmitStudent
{
    public function __construct(private RegisterStudent $registration) {}

    /**
     * @param  array{tenant_id: int|string, role_ids?: list<int|string>, student_code?: string|null, enrolled_at: string}  $data
     */
    public function admit(Preregistration $preregistration, User $actor, array $data): Student
    {
        $tenant = Tenant::query()->active()->find($data['tenant_id'])
            ?? throw new WorkflowActionDenied(config('madreseyeto.tenant_label').' انتخاب‌شده فعال نیست.');

        if ($preregistration->program !== null && ! $preregistration->program->availableTenants()->whereKey($tenant->getKey())->exists()) {
            throw new WorkflowActionDenied('این برنامه در '.config('madreseyeto.tenant_label').' انتخاب‌شده ارائه نمی‌شود.');
        }

        try {
            $student = $this->registration->register($actor, $tenant, [
                'name' => $preregistration->fullName(),
                'national_code' => $preregistration->national_code,
                'mobile' => $preregistration->loginMobile(),
                'email' => $preregistration->email,
                'mobile_verified_at' => $preregistration->created_at ?? now(),
            ], [
                'preregistration_id' => $preregistration->getKey(),
                'student_code' => $data['student_code'] ?? null,
                'enrolled_at' => $data['enrolled_at'],
                'role_ids' => $data['role_ids'] ?? [],
            ]);
        } catch (StudentRegistrationException $exception) {
            throw new WorkflowActionDenied($exception->getMessage(), previous: $exception);
        }

        return $tenant->execute(function () use ($tenant, $preregistration, $student, $actor): Student {
            $preregistration->update(['status' => PreregistrationStatus::Admitted]);

            // The parents given in the form become the learner's guardians (ADR 0028).
            $this->linkParents($preregistration, $student->user, $tenant, $actor);

            // The applicant's documents stay with the learner (ADR 0019).
            app(ApplicantDocuments::class)->accepted($preregistration, $student);

            ApplicantAccepted::dispatch($preregistration, $student, $actor);

            return $student;
        });
    }

    /**
     * The parents become guardians of the learner and get the guardian role
     * in the tenant. A new learner who signs in with a parent's mobile
     * follows it; an existing learner keeps their own mobile unless it is
     * that parent's.
     *
     * @throws WorkflowActionDenied
     */
    private function linkParents(Preregistration $preregistration, User $learner, Tenant $tenant, User $actor): void
    {
        $parents = $preregistration->parents();

        if ($parents !== [] && $learner->roleIdsIn($tenant) === []) {
            throw new WorkflowActionDenied('برای ثبت والدین، '.config('madreseyeto.learner_label').' باید در '.$tenant->name.' نقشی داشته باشد.');
        }

        $guardians = app(Guardians::class);

        foreach ($parents as $parent) {
            try {
                $guardian = $guardians->findOrCreateGuardian($parent);
                $guardians->link(
                    $learner,
                    $guardian,
                    $parent['relationship'],
                    true,
                    $tenant,
                    $actor,
                    // A new learner's account follows the parent's mobile on record.
                    $parent['provides_login_mobile'] && ($learner->wasRecentlyCreated || $learner->mobile === $guardian->mobile),
                );
            } catch (GuardianException $exception) {
                throw new WorkflowActionDenied($exception->getMessage());
            }
        }
    }
}

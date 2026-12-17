<?php

namespace Modules\Class\Services;

use App\Authorization\DefaultRoles;
use App\Models\Role;
use App\Models\Tenant;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Models\ClassRole;

/**
 * The class roles an installation starts with (ADR 0039): learner, teacher,
 * supervisor and supporter, made in the primary tenant with the default
 * system roles. Made only while there is no class role at all, so the
 * organization's own changes stay.
 */
class DefaultClassRoles
{
    public function install(): void
    {
        $primary = Tenant::primary();

        if ($primary === null || ClassRole::withoutTenantScope()->exists()) {
            return;
        }

        $roleId = fn (string $name): array => Role::query()->whereNull('tenant_id')->where('name', $name)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        // tenant_id set here: seeders run without model events (BelongsToTenant).
        $roles = [
            ['title' => config('madreseyeto.learner_label'), 'is_attendee' => true, 'allowed_role_ids' => $roleId(DefaultRoles::LEARNER)],
            ['title' => 'مدرس', 'allowed_role_ids' => $roleId(DefaultRoles::INSTRUCTOR)],
            ['title' => 'ناظر', 'allowed_role_ids' => []],
            ['title' => 'پشتیبان', 'allowed_role_ids' => []],
        ];

        foreach ($roles as $index => $attributes) {
            ClassRole::withoutTenantScope()->create([
                ...$attributes,
                'session_activities' => SessionActivity::defaults($attributes['is_attendee'] ?? false),
                'tenant_id' => $primary->getKey(),
                'sort' => $index + 1,
            ]);
        }
    }
}

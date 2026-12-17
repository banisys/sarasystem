<?php

namespace Modules\Class\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Class\Database\Factories\ClassRoleFactory;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Enums\SessionKind;

/**
 * What a person is in a class, e.g. «فراگیر», «مدرس», «ناظر» or «پشتیبان»
 * (ADR 0022). Separate from the system roles: an employee may supervise one
 * class and teach another. Defined once, in the primary tenant. It says
 * whether its members are attendees (attendance is taken for them and they
 * count toward the capacity) and what they may do in each kind of session
 * (ADR 0235). It may be limited to holders of some system roles.
 *
 * @property list<int> $allowed_role_ids
 * @property array<string, list<string>> $session_activities session kind => activities
 */
#[Fillable(['tenant_id', 'title', 'is_attendee', 'session_activities', 'allowed_role_ids', 'sort'])]
class ClassRole extends Model
{
    /** @use HasFactory<ClassRoleFactory> */
    use BelongsToTenant, HasFactory;

    protected static function newFactory(): ClassRoleFactory
    {
        return ClassRoleFactory::new();
    }

    /**
     * Roles of the primary tenant, from anywhere.
     *
     * @return Builder<ClassRole>
     */
    public static function definedRoles(): Builder
    {
        return static::withoutTenantScope()->where('tenant_id', Tenant::primary()?->getKey())->orderBy('sort')->orderBy('id');
    }

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        return static::definedRoles()->pluck('title', 'id')->all();
    }

    /**
     * Roles that grant the activity in sessions of the kind (any kind when null).
     *
     * @param  Builder<ClassRole>  $query
     */
    public function scopeGranting(Builder $query, SessionActivity $activity, ?SessionKind $kind = null): void
    {
        $query->where(function (Builder $query) use ($activity, $kind): void {
            foreach ($kind === null ? SessionKind::ofClasses() : [$kind] as $case) {
                $query->orWhereJsonContains("session_activities->{$case->value}", $activity->value);
            }
        });
    }

    /**
     * Whether its members do the activity in sessions of the kind (any kind when null).
     */
    public function grants(SessionActivity $activity, ?SessionKind $kind = null): bool
    {
        $activities = $kind === null ? array_merge(...array_values($this->session_activities)) : ($this->session_activities[$kind->value] ?? []);

        return in_array($activity->value, $activities, true);
    }

    /**
     * What it grants in sessions of the kind, in a few words.
     *
     * @return list<string>
     */
    public function activitySummary(SessionKind $kind): array
    {
        $available = array_filter(SessionActivity::grantable($kind, $this->is_attendee), fn (SessionActivity $activity): bool => $activity->isAvailable());
        $labels = fn (bool $granted): array => array_values(array_map(
            fn (SessionActivity $activity): string => $activity->getLabel(),
            array_filter($available, fn (SessionActivity $activity): bool => $this->grants($activity, $kind) === $granted),
        ));
        [$granted, $missing] = [$labels(true), $labels(false)];

        return match (true) {
            $this->is_attendee, $granted === [], count($missing) > 2 => $granted,
            $missing === [] => ['همهٔ فعالیت‌ها'],
            default => ['همه به‌جز '.implode('، ', $missing)],
        };
    }

    /**
     * Whether the user may hold this role in a class of the tenant.
     */
    public function allows(User $user, Tenant $tenant): bool
    {
        $roleIds = $user->roleIdsIn($tenant);

        return $roleIds !== [] && ($this->allowed_role_ids === [] || array_intersect($roleIds, $this->allowed_role_ids) !== []);
    }

    /**
     * Users who may hold this role in a class of the tenant.
     *
     * @return Builder<User>
     */
    public function eligibleUsers(Tenant $tenant): Builder
    {
        $query = User::query()->inTenant($tenant);

        if ($this->allowed_role_ids !== []) {
            $query->whereExists(fn ($roles) => $roles
                ->selectRaw('1')
                ->from(config('permission.table_names.model_has_roles'))
                ->whereColumn(config('permission.column_names.model_morph_key'), 'users.id')
                ->where('model_type', (new User)->getMorphClass())
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('role_id', $this->allowed_role_ids));
        }

        return $query;
    }

    /**
     * Members of every tenant hold it.
     *
     * @return HasMany<ClassMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(ClassMember::class)->withoutGlobalScope(TenantScope::class);
    }

    protected function casts(): array
    {
        return [
            'is_attendee' => 'boolean',
            'session_activities' => 'array',
            'allowed_role_ids' => 'array',
        ];
    }
}

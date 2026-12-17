<?php

namespace Modules\Class\Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Models\ClassRole;

/**
 * @extends Factory<ClassRole>
 */
class ClassRoleFactory extends Factory
{
    protected $model = ClassRole::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'title' => 'نقش '.fake()->unique()->numberBetween(1, 9999),
            'is_attendee' => false,
            'session_activities' => fn (array $attributes): array => SessionActivity::defaults($attributes['is_attendee']),
            'allowed_role_ids' => [],
        ];
    }

    public function attendee(): static
    {
        return $this->state(['title' => 'فراگیر', 'is_attendee' => true]);
    }

    /**
     * Grants exactly these, in every kind of session that has them.
     */
    public function granting(SessionActivity ...$activities): static
    {
        return $this->state(fn (array $attributes): array => ['session_activities' => SessionActivity::normalize(
            array_fill_keys(array_column(SessionKind::ofClasses(), 'value'), array_column($activities, 'value')),
            $attributes['is_attendee'],
        )]);
    }

    public function teacher(): static
    {
        return $this->state(['title' => 'مدرس']);
    }
}

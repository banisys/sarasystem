<?php

namespace Modules\Class\Filament\Forms\Components;

use Closure;
use Filament\Forms\Components\Field;
use Modules\Class\Enums\SessionActivity;
use Modules\Class\Enums\SessionKind;

/**
 * What a class role does in each kind of session, activities in rows and
 * kinds in columns (ADR 0235). Its state is session kind => activities.
 */
class SessionActivityMatrix extends Field
{
    protected string $view = 'class::filament.session-activity-matrix';

    protected bool|Closure $isForAttendees = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default(fn (): array => SessionActivity::defaults($this->isForAttendees()))
            ->afterStateHydrated(fn (self $component, ?array $state) => $component->state(SessionActivity::normalize($state ?? [], $component->isForAttendees())))
            ->dehydrateStateUsing(fn (?array $state): array => SessionActivity::normalize($state ?? [], $this->isForAttendees()));
    }

    public function forAttendees(bool|Closure $condition = true): static
    {
        $this->isForAttendees = $condition;

        return $this;
    }

    public function isForAttendees(): bool
    {
        return (bool) $this->evaluate($this->isForAttendees);
    }

    /**
     * @return array<string, string> kind => label
     */
    public function getKinds(): array
    {
        return array_column(array_map(
            fn (SessionKind $kind): array => ['value' => $kind->value, 'label' => $kind->classLabel()],
            SessionKind::ofClasses(),
        ), 'label', 'value');
    }

    /**
     * The activities the role can be given, each with the kinds that have it.
     * Those of a module that is off are left out; what was stored for them stays.
     *
     * @return list<array{value: string, label: string, description: string, kinds: list<string>}>
     */
    public function getActivities(): array
    {
        $rows = [];
        foreach (SessionActivity::cases() as $activity) {
            $kinds = array_filter(SessionKind::ofClasses(), fn (SessionKind $kind): bool => in_array($activity, SessionActivity::grantable($kind, $this->isForAttendees()), true));

            if ($kinds !== [] && $activity->isAvailable()) {
                $rows[] = [
                    'value' => $activity->value,
                    'label' => $activity->getLabel(),
                    'description' => $activity->getDescription(),
                    'kinds' => array_values(array_column($kinds, 'value')),
                ];
            }
        }

        return $rows;
    }
}

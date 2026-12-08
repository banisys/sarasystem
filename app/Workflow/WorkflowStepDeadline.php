<?php

namespace App\Workflow;

final readonly class WorkflowStepDeadline
{
    public const array UNITS = [1 => 'دقیقه', 60 => 'ساعت', 1440 => 'روز'];

    public const int MAX_DURATION = 10000;

    private function __construct(
        public int $duration,
        public int $unit,
        public AssigneeType $recipientType,
        public int $recipientId,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): ?self
    {
        if (! ($data['enabled'] ?? false)) {
            return null;
        }

        $duration = (int) ($data['duration'] ?? 0);
        $unit = (int) ($data['unit'] ?? 0);
        $type = AssigneeType::tryFrom($data['recipient_type'] ?? '');
        $recipientId = (int) ($data[$type === AssigneeType::Role ? 'role_id' : 'user_id'] ?? 0);

        if ($duration < 1 || $duration > self::MAX_DURATION || ! isset(self::UNITS[$unit]) || $type === null || $recipientId < 1) {
            return null;
        }

        return new self($duration, $unit, $type, $recipientId);
    }

    public function minutes(): int
    {
        return $this->duration * $this->unit;
    }

    /** @return array{enabled: true, duration: int, unit: int, recipient_type: string, role_id: int|null, user_id: int|null} */
    public function toArray(): array
    {
        return [
            'enabled' => true,
            'duration' => $this->duration,
            'unit' => $this->unit,
            'recipient_type' => $this->recipientType->value,
            'role_id' => $this->recipientType === AssigneeType::Role ? $this->recipientId : null,
            'user_id' => $this->recipientType === AssigneeType::User ? $this->recipientId : null,
        ];
    }
}

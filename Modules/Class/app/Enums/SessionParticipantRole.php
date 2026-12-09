<?php

namespace Modules\Class\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What someone is in a free session (ADR 0216). Hosts run it and take its
 * attendance; guests and participants are on its attendance list.
 */
enum SessionParticipantRole: string implements HasLabel
{
    case Host = 'host';

    case Guest = 'guest';

    case Participant = 'participant';

    public function getLabel(): string
    {
        return match ($this) {
            self::Host => 'میزبان',
            self::Guest => 'مهمان',
            self::Participant => 'شرکت‌کننده',
        };
    }

    public function attends(): bool
    {
        return $this !== self::Host;
    }
}

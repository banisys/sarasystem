<?php

namespace Modules\Class\Models;

use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Enums\SessionKind;

/**
 * A session without a class (ADR 0216), managed in «مدیریت کاربران →
 * جلسات آزاد» under its own permissions. The same row as a ClassSession, so
 * «تقویم جلسات» shows it and its attendance and gallery work as usual.
 */
class FreeSession extends ClassSession
{
    protected $table = 'class_sessions';

    protected static function booted(): void
    {
        static::addGlobalScope('free', fn (Builder $query) => $query->where('class_sessions.kind', SessionKind::Free));
        static::creating(function (self $session): void {
            $session->kind = SessionKind::Free;
        });
    }

    /**
     * Media and other polymorphic rows stay with ClassSession.
     */
    public function getMorphClass(): string
    {
        return (new ClassSession)->getMorphClass();
    }
}

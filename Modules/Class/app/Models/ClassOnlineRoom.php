<?php

namespace Modules\Class\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Class\Enums\OnlinePlatform;

/**
 * A class's online room, assigned to sessions or used as a dated legacy fallback.
 * Integrated platforms create the room or per-session meeting on first entry.
 */
#[Fillable(['tenant_id', 'classroom_id', 'platform', 'server_id', 'per_session', 'is_timeline', 'starts_on', 'meeting_url', 'external_id', 'url_path', 'created_by_id'])]
class ClassOnlineRoom extends Model
{
    use BelongsToTenant;

    /**
     * @return BelongsTo<Classroom, $this>
     */
    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    /**
     * @return BelongsTo<OnlineServer, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(OnlineServer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * «link» or «server:3», the value of the scheduling form's choice.
     */
    public function choice(): string
    {
        return $this->platform === OnlinePlatform::Link ? OnlinePlatform::Link->value : 'server:'.$this->server_id;
    }

    /**
     * «Adobe Connect — سرور اول» or «لینک».
     */
    public function platformName(): string
    {
        return $this->server?->displayName() ?? $this->platform->getLabel();
    }

    /**
     * «یک اتاق برای هر جلسه» after the platform's name, when so.
     */
    public function description(): string
    {
        return $this->platformName().($this->per_session ? ' (یک اتاق برای هر جلسه)' : '');
    }

    /**
     * Something to enter: a link with an address, or a platform's room.
     */
    public function isUsable(): bool
    {
        return $this->platform === OnlinePlatform::Link ? filled($this->meeting_url) : $this->server_id !== null;
    }

    protected function casts(): array
    {
        return [
            'platform' => OnlinePlatform::class,
            'per_session' => 'boolean',
            'is_timeline' => 'boolean',
            'starts_on' => 'date',
        ];
    }
}

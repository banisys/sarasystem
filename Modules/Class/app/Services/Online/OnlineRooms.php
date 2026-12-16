<?php

namespace Modules\Class\Services\Online;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Class\Enums\OnlinePlatform;
use Modules\Class\Models\ClassOnlineRoom;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ClassSession;
use Modules\Class\Models\OnlineServer;
use Modules\Class\Services\ClassException;
use Modules\Class\Services\SessionCalendar;

/**
 * Rooms selected while scheduling, with the dated class timeline as a fallback.
 */
class OnlineRooms
{
    /**
     * The scheduling choices: «لینک» and each active server
     * («server:3»), plus the assigned server even if inactive.
     *
     * @return array<string, string>
     */
    public static function choices(?string $current = null): array
    {
        $servers = OnlineServer::query()->active()->orderBy('title')->get();

        if ($current !== null && str_starts_with($current, 'server:') && ! $servers->contains('id', (int) substr($current, 7))) {
            $servers->push(...OnlineServer::query()->whereKey((int) substr($current, 7))->get());
        }

        return [OnlinePlatform::Link->value => 'لینک (Google Meet، Skyroom یا هر نشانی دیگر)']
            + $servers->mapWithKeys(fn (OnlineServer $server): array => ['server:'.$server->getKey() => $server->displayName().($server->is_active ? '' : ' (غیرفعال)')])->all();
    }

    /**
     * The room in effect on the day: the last one that started by then.
     */
    public function on(Classroom $classroom, CarbonInterface $day): ?ClassOnlineRoom
    {
        return self::pick($classroom->onlineRoomTimeline, $day);
    }

    public function forSession(ClassSession $session): ?ClassOnlineRoom
    {
        if (! $session->deliveryMode()->meetsOnline() || $session->classroom === null) {
            return null;
        }

        $room = $session->online_room_id === null
            ? $this->on($session->classroom, $session->starts_at)
            : $session->onlineRoom;

        if ($room?->classroom_id !== $session->classroom_id || $room?->tenant_id !== $session->tenant_id) {
            return null;
        }

        return $room?->isUsable() ? $room : null;
    }

    /**
     * Use the same class-owned room for identical settings. A different
     * configuration must keep the original room available for older sessions.
     *
     * @param  array<string, mixed>  $data
     */
    public function assign(Classroom $classroom, array $data, ?ClassOnlineRoom $current = null): ?int
    {
        $choice = $data['online_choice'] ?? null;
        if (blank($choice)) {
            return null;
        }

        [$platform, $server] = $this->parse($choice);
        if ($server !== null && ! $server->is_active && $server->getKey() !== $current?->server_id) {
            throw new ClassException('سرور کلاس آنلاین غیرفعال است.');
        }

        $meetingUrl = $platform === OnlinePlatform::Link ? trim((string) ($data['meeting_url'] ?? '')) : null;
        if ($platform === OnlinePlatform::Link && Validator::make(
            ['url' => $meetingUrl], ['url' => ['required', 'url:http,https', 'max:500']],
        )->fails()) {
            throw new ClassException('لینک ورود به کلاس باید یک نشانی معتبر HTTP یا HTTPS باشد.');
        }

        $perSession = $platform->offersRoomPerSession() && ($data['online_rooms_per'] ?? null) === 'session';

        // The schedule planner and manual session writes hold this lock in their transaction.
        $classroom->newQuery()->whereKey($classroom->getKey())->lockForUpdate()->firstOrFail();

        return $classroom->onlineRooms()->firstOrCreate([
            'tenant_id' => $classroom->tenant_id,
            'is_timeline' => false,
            'platform' => $platform,
            'server_id' => $server?->getKey(),
            'per_session' => $perSession,
            'meeting_url' => $meetingUrl,
        ], ['created_by_id' => auth()->id()])->getKey();
    }

    /**
     * Meet at the choice, «link» with its address or «server:{id}», from
     * the day on. Rooms planned after that day are dropped. If the room in
     * effect that day has the same choice, only its link changes. Otherwise,
     * with no session before the day the class simply has the new room from
     * the beginning; with some, it gets a room from that day.
     *
     * Without a day: the room in
     * effect today keeps its place and only its link changes; a different
     * choice starts today.
     *
     * A new room on a platform that offers it may be made per session
     * (ADR 0074); a room kept as it is keeps its way.
     *
     * @throws ClassException
     */
    public function change(Classroom $classroom, string $choice, ?string $meetingUrl, ?CarbonInterface $from = null, ?User $actor = null, bool $perSession = false): void
    {
        [$platform, $server] = $this->parse($choice);
        $keepsPlan = $from === null;
        $from = CarbonImmutable::parse($from ?? today())->startOfDay();
        $meetingUrl = $platform === OnlinePlatform::Link ? (filled($meetingUrl) ? trim($meetingUrl) : null) : null;
        $perSession = $perSession && $platform->offersRoomPerSession();

        DB::transaction(function () use ($classroom, $choice, $platform, $server, $from, $keepsPlan, $meetingUrl, $actor, $perSession): void {
            if (! $keepsPlan) {
                $classroom->onlineRoomTimeline()->whereDate('starts_on', '>', $from)->delete();
            }

            $rooms = $classroom->onlineRoomTimeline()->lockForUpdate()->get();
            $effective = self::pick($rooms, $from) ?? $rooms->sortBy(fn (ClassOnlineRoom $room) => $room->starts_on?->timestamp ?? 0)->last();
            $attributes = ['platform' => $platform, 'server_id' => $server?->getKey(), 'per_session' => $perSession, 'meeting_url' => $meetingUrl, 'created_by_id' => $actor?->getKey()];

            if ($effective !== null && $effective->choice() === $choice) {
                if ($platform === OnlinePlatform::Link && $effective->meeting_url !== $meetingUrl) {
                    $effective->update(['meeting_url' => $meetingUrl]);
                }

                return;
            }

            if ($rooms->isEmpty() || ! $classroom->sessions()->where('starts_at', '<', $from)->exists()) {
                $classroom->onlineRoomTimeline()->delete();
                $classroom->onlineRoomTimeline()->create([...$attributes, 'starts_on' => null]);
            } else {
                $classroom->onlineRoomTimeline()->whereDate('starts_on', '>=', $from)->delete();
                $classroom->onlineRoomTimeline()->create([...$attributes, 'starts_on' => $from]);
            }

            $classroom->unsetRelation('onlineRoomTimeline');
        });
    }

    /**
     * «از ابتدا: Adobe Connect — سرور اول», «از ۱۴۰۵/۰۸/۱۷: لینک https://…».
     *
     * @return list<string>
     */
    public function history(Classroom $classroom): array
    {
        return $classroom->onlineRoomTimeline()->with('server')->get()
            ->sortBy(fn (ClassOnlineRoom $room) => $room->starts_on?->timestamp ?? 0)
            ->map(fn (ClassOnlineRoom $room): string => ($room->starts_on ? 'از '.SessionCalendar::jalali($room->starts_on->toImmutable(), 'Y/m/d') : 'از ابتدا')
                .': '.$room->description()
                .($room->platform === OnlinePlatform::Link ? ' '.($room->meeting_url ?? '(بدون نشانی)') : ''))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, ClassOnlineRoom>  $rooms
     */
    private static function pick(Collection $rooms, CarbonInterface $day): ?ClassOnlineRoom
    {
        return $rooms
            ->filter(fn (ClassOnlineRoom $room): bool => $room->starts_on === null || $room->starts_on->lessThanOrEqualTo($day))
            ->sortBy(fn (ClassOnlineRoom $room) => $room->starts_on?->timestamp ?? 0)
            ->last();
    }

    /**
     * @return array{0: OnlinePlatform, 1: ?OnlineServer}
     *
     * @throws ClassException
     */
    private function parse(string $choice): array
    {
        if ($choice === OnlinePlatform::Link->value) {
            return [OnlinePlatform::Link, null];
        }

        $server = str_starts_with($choice, 'server:') ? OnlineServer::query()->find((int) substr($choice, 7)) : null;

        if ($server === null) {
            throw new ClassException('سرور کلاس آنلاین پیدا نشد.');
        }

        return [$server->platform, $server];
    }
}

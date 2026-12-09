<?php

namespace Modules\Class\Services;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Models\FreeSession;

/**
 * Saving free sessions (ADR 0216): a title, a time, how it is held and its
 * hosts, guests and participants, each a user of the session's branch.
 */
class FreeSessions
{
    /**
     * A person in more than one list keeps the first role: host, guest, participant.
     *
     * @param  array<string, mixed>  $data  title, date, start_time, end_time, mode, location, meeting_url, note, host_ids, guest_ids, participant_ids
     *
     * @throws ClassException
     */
    public function save(?FreeSession $session, Tenant $tenant, array $data): FreeSession
    {
        $day = CarbonImmutable::parse($data['date'])->startOfDay();
        $start = $day->setTimeFromTimeString(CarbonImmutable::parse((string) $data['start_time'])->format('H:i:s'));
        $end = $day->setTimeFromTimeString(CarbonImmutable::parse((string) $data['end_time'])->format('H:i:s'));
        if ($end->lessThanOrEqualTo($start)) {
            throw new ClassException('ساعت پایان باید بعد از ساعت شروع باشد.');
        }

        $mode = $data['mode'] instanceof ClassMode ? $data['mode'] : (ClassMode::tryFrom((string) ($data['mode'] ?? '')) ?? throw new ClassException('روش برگزاری معتبر نیست.'));
        $people = $this->people($tenant, $data);

        return DB::transaction(function () use ($session, $tenant, $data, $start, $end, $mode, $people): FreeSession {
            $session ??= new FreeSession(['tenant_id' => $tenant->getKey(), 'status' => SessionStatus::Scheduled]);
            $moved = $session->exists && ! $session->starts_at->equalTo($start);
            $session->fill([
                'title' => trim((string) $data['title']),
                'starts_at' => $start,
                'ends_at' => $end,
                'original_starts_at' => $moved ? ($session->original_starts_at ?? $session->starts_at) : $session->original_starts_at,
                'mode' => $mode,
                'location' => $mode->meetsInPerson() && filled($data['location'] ?? null) ? trim($data['location']) : null,
                'meeting_url' => $mode->meetsOnline() && filled($data['meeting_url'] ?? null) ? trim($data['meeting_url']) : null,
                'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
                'changed_by_id' => auth()->id(),
                'changed_at' => now(),
            ])->save();
            $session->participants()->sync($people);

            return $session;
        });
    }

    /**
     * Who may be added: users with a role in the branch.
     *
     * @param  list<int|string>|null  $selected
     * @return array<int, string>
     */
    public function userOptions(Tenant $tenant, string $search = '', ?array $selected = null): array
    {
        $query = User::query()->inTenant($tenant);

        if ($selected !== null) {
            $query->whereKey($selected);
        } else {
            $search = trim($search);
            $query->where(fn ($query) => $query->whereLike('name', "%{$search}%")
                ->orWhereLike('national_code', "%{$search}%")
                ->orWhereLike('mobile', "%{$search}%"))
                ->orderBy('name')->limit(50);
        }

        return $query->get(['id', 'name', 'national_code'])->mapWithKeys(fn (User $user): array => [
            $user->getKey() => $user->name.(filled($user->national_code) ? ' ('.$user->national_code.')' : ''),
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{role: string}> user id => pivot
     *
     * @throws ClassException
     */
    private function people(Tenant $tenant, array $data): array
    {
        $people = [];
        foreach (SessionParticipantRole::cases() as $role) {
            foreach ($data[$role->value.'_ids'] ?? [] as $id) {
                if (filled($id) && ! isset($people[(int) $id])) {
                    $people[(int) $id] = ['role' => $role->value];
                }
            }
        }

        if (! collect($people)->contains('role', SessionParticipantRole::Host->value)) {
            throw new ClassException('دست‌کم یک میزبان انتخاب کنید.');
        }

        if (User::query()->inTenant($tenant)->whereKey(array_keys($people))->count() !== count($people)) {
            throw new ClassException('افراد جلسه باید از کاربران همین '.config('sarasystem.tenant_label').' باشند.');
        }

        return $people;
    }
}

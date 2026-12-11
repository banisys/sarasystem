<?php

namespace Modules\Class\Services;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Class\Enums\ClassMode;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Models\FreeSession;

/**
 * Saving free sessions (ADR 0216): a title, a time, how it is held and its
 * hosts and participants from its branch, and guests from other branches.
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
        $people = $this->people($tenant, $data, $session);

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
     * @param  list<int|string>|null  $selected
     * @return array<int, string>
     */
    public function userOptions(Tenant $tenant, SessionParticipantRole $role, string $search = '', ?array $selected = null, ?FreeSession $session = null): array
    {
        $query = $this->eligibleUsers($tenant, $role, $selected === null ? null : $session);

        if ($selected !== null) {
            $query->whereKey($selected);
        } else {
            $search = trim($search);
            $query->where(fn ($query) => $query->whereLike('name', "%{$search}%")
                ->orWhereLike('national_code', "%{$search}%")
                ->orWhereLike('mobile', "%{$search}%"))
                ->orderBy('name')->limit(50);
        }

        $showBranches = $role === SessionParticipantRole::Guest;
        if ($showBranches) {
            $query->with('tenants:id,name');
        }

        return $query->get(['id', 'name', 'national_code'])->mapWithKeys(function (User $user) use ($showBranches): array {
            $label = $user->name.(filled($user->national_code) ? ' ('.$user->national_code.')' : '');

            return [$user->getKey() => $showBranches ? $this->guestLabel($user, $label) : $label];
        })->all();
    }

    public function guestLabel(User $user, ?string $label = null): string
    {
        $label ??= $user->name;
        $branches = $user->tenants->sortBy('name')->pluck('name')->join('، ');

        return $branches === '' ? $label : $label.' — '.$branches;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{role: string}> user id => pivot
     *
     * @throws ClassException
     */
    private function people(Tenant $tenant, array $data, ?FreeSession $session): array
    {
        $people = [];
        foreach (SessionParticipantRole::cases() as $role) {
            $ids = collect($data[$role->value.'_ids'] ?? [])->filter(fn ($id): bool => filled($id))->map(fn ($id): int => (int) $id)->unique();
            if ($ids->isNotEmpty() && $this->eligibleUsers($tenant, $role, $session)->whereKey($ids->all())->count() !== $ids->count()) {
                throw new ClassException($role === SessionParticipantRole::Guest
                    ? 'مهمان‌ها را فقط از میان کاربران سایر '.config('madreseyeto.tenant_plural_label').' انتخاب کنید.'
                    : 'افراد جلسه باید از کاربران همین '.config('madreseyeto.tenant_label').' باشند.');
            }

            foreach ($ids as $id) {
                $people[$id] ??= ['role' => $role->value];
            }
        }

        if (! collect($people)->contains('role', SessionParticipantRole::Host->value)) {
            throw new ClassException('دست‌کم یک میزبان انتخاب کنید.');
        }

        return $people;
    }

    /** @return Builder<User> */
    private function eligibleUsers(Tenant $tenant, SessionParticipantRole $role, ?FreeSession $session): Builder
    {
        if ($role !== SessionParticipantRole::Guest) {
            return User::query()->inTenant($tenant);
        }

        return User::query()->where(function (Builder $users) use ($tenant, $session): void {
            $users->where(fn (Builder $users) => $users
                ->whereHas('tenants', fn (Builder $branches) => $branches->whereKeyNot($tenant->getKey()))
                ->whereDoesntHave('tenants', fn (Builder $branches) => $branches->whereKey($tenant->getKey())));

            if ($session !== null) {
                $users->orWhereIn('users.id', $session->participants()->wherePivot('role', SessionParticipantRole::Guest->value)->reorder()->select('users.id'));
            }
        });
    }
}

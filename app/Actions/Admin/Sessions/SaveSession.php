<?php

declare(strict_types=1);

namespace App\Actions\Admin\Sessions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\SessionMode;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a class session; times are stored in UTC.
 */
final class SaveSession
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, Cohort $cohort, array $data, ?ClassSession $session = null): ClassSession
    {
        return DB::transaction(function () use ($actor, $cohort, $data, $session): ClassSession {
            $session ??= new ClassSession(['cohort_id' => $cohort->getKey()]);
            $creating = ! $session->exists;

            foreach (['starts_at', 'ends_at'] as $field) {
                if (isset($data[$field])) {
                    $data[$field] = CarbonImmutable::parse((string) $data[$field], 'UTC')->utc();
                }
            }

            $session->fill($data);

            if (! $creating && ! $session->isDirty()) {
                return $session;
            }

            $errors = [];

            if ($session->ends_at->lte($session->starts_at)) {
                $errors['ends_at'] = ['The session must end after it starts.'];
            }

            if ($session->mode === SessionMode::InPerson && ($session->location === null || $session->location === '')) {
                $errors['location'] = ['An in-person session needs a location.'];
            }

            if ($session->mode === SessionMode::Online && ($session->link === null || $session->link === '')) {
                $errors['link'] = ['An online session needs a meeting link.'];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $session->save();

            $this->audit->record(
                actor: $actor,
                action: $creating ? 'session.created' : 'session.updated',
                target: $session,
                metadata: ['cohort_id' => $cohort->getKey()],
                text: ($creating ? 'Scheduled' : 'Updated')." session {$session->title} for {$cohort->name}",
            );

            return $session;
        });
    }
}

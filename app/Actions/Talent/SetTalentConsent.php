<?php

declare(strict_types=1);

namespace App\Actions\Talent;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\TalentProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The single writer of `talent_profiles.consent_given_at`. Withdrawal unpublishes at once; giving consent again
 * never republishes.
 */
final class SetTalentConsent
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  bool  $byStaff  staff may only record written consent for a profile with no linked student
     */
    public function handle(User $actor, TalentProfile $profile, bool $consent, bool $byStaff, ?string $note = null): TalentProfile
    {
        return DB::transaction(function () use ($actor, $profile, $consent, $byStaff, $note): TalentProfile {
            $profile = TalentProfile::query()->lockForUpdate()->findOrFail($profile->id);

            if ($byStaff && $profile->user_id !== null) {
                throw new ConflictHttpException('Only the linked student can change consent for this profile.');
            }

            if (($profile->consent_given_at !== null) === $consent) {
                return $profile;
            }

            $profile->setAttribute('consent_given_at', $consent ? CarbonImmutable::now('UTC') : null);

            if (! $consent) {
                $profile->is_published = false;
            }

            $profile->save();

            $this->audit->record(
                actor: $actor,
                action: $consent ? 'talent.consent_given' : 'talent.consent_withdrawn',
                target: $profile,
                metadata: array_filter(['recorded_by_staff' => $byStaff, 'note' => $note]),
                text: ($consent ? 'Recorded consent' : 'Withdrew consent')." for talent profile \"{$profile->name}\"",
                kind: AuditKind::Cms,
            );

            return $profile;
        });
    }
}

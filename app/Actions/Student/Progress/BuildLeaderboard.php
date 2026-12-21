<?php

declare(strict_types=1);

namespace App\Actions\Student\Progress;

use App\Actions\Student\Shared\ShortName;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A cohort's leaderboard: the top N learners by points, plus the caller's own rank wherever it falls.
 *
 * Who is ranked: learners with an active or completed enrolment in the cohort, an active account, and at least 1 point.
 * Order (the tie-break rule): more points first; on equal points, whoever reached that total EARLIER (earlier latest
 * award) first; if still equal, the enrolment id, so the order is stable. Ranks are therefore unique (no shared ranks).
 *
 * Privacy: a learner who opted out of the leaderboard appears at their position as "Anonymous learner" with no points and
 * no reference. Everyone else appears as first name and last initial, with an opaque `ref` (an HMAC of the enrolment id),
 * never an id or email. The caller always sees their own real row.
 */
final class BuildLeaderboard
{
    public const ANONYMOUS = 'Anonymous learner';

    public const DEFAULT_TOP = 10;

    public const MAX_TOP = 50;

    /**
     * @return array{cohort_id: string, top: int, entries: list<array<string, mixed>>, me: array<string, mixed>}
     */
    public function handle(Enrolment $mine, int $top = self::DEFAULT_TOP): array
    {
        $top = max(1, min(self::MAX_TOP, $top));
        $cohortId = (string) $mine->cohort_id;

        $rows = $this->totals($cohortId)
            ->orderByDesc('total')
            ->orderBy('last_at')
            ->orderBy('e.id')
            ->limit($top)
            ->get();

        $entries = [];

        foreach ($rows as $index => $row) {
            $entries[] = $this->entry($row, $index + 1, (string) $row->enrolment_id === $mine->id);
        }

        return ['cohort_id' => $cohortId, 'top' => $top, 'entries' => $entries, 'me' => $this->me($mine)];
    }

    /**
     * Grouped points per ranked learner of the cohort.
     */
    private function totals(string $cohortId): Builder
    {
        return DB::table('point_awards as pa')
            ->join('enrolments as e', 'e.id', '=', 'pa.enrolment_id')
            ->join('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('student_profiles as sp', 'sp.user_id', '=', 'u.id')
            ->where('e.cohort_id', $cohortId)
            ->whereIn('e.status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->where('u.is_active', true)
            ->whereNull('u.deleted_at')
            ->groupBy('e.id', 'u.name', 'sp.leaderboard_visible')
            ->havingRaw('sum(pa.points) > 0')
            ->selectRaw('e.id as enrolment_id, u.name as name, coalesce(sp.leaderboard_visible, 1) as visible, sum(pa.points) as total, max(pa.awarded_at) as last_at');
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(object $row, int $rank, bool $isMe): array
    {
        $shown = $isMe || (bool) $row->visible;

        return [
            'rank' => $rank,
            'ref' => $shown ? self::ref((string) $row->enrolment_id) : null,
            'name' => $shown ? ShortName::of((string) $row->name) : self::ANONYMOUS,
            'points' => $shown ? (int) $row->total : null,
            'is_me' => $isMe,
        ];
    }

    /**
     * The caller's own standing, even outside the top N or when they have opted out. Rank is null with no points yet.
     *
     * @return array<string, mixed>
     */
    private function me(Enrolment $mine): array
    {
        $row = $this->totals((string) $mine->cohort_id)->where('e.id', $mine->id)->first();
        $visible = (bool) (DB::table('student_profiles')->where('user_id', $mine->user_id)->value('leaderboard_visible') ?? true);

        if ($row === null) {
            return ['rank' => null, 'ref' => self::ref($mine->id), 'points' => 0, 'visible' => $visible];
        }

        $ahead = DB::query()
            ->fromSub($this->totals((string) $mine->cohort_id), 'g')
            ->where(static function ($q) use ($row, $mine): void {
                $q->where('g.total', '>', $row->total)
                    ->orWhere(static fn ($tie) => $tie->where('g.total', $row->total)->where('g.last_at', '<', $row->last_at))
                    ->orWhere(static fn ($tie) => $tie->where('g.total', $row->total)->where('g.last_at', $row->last_at)->where('g.enrolment_id', '<', $mine->id));
            })
            ->count();

        return ['rank' => $ahead + 1, 'ref' => self::ref($mine->id), 'points' => (int) $row->total, 'visible' => $visible];
    }

    public static function ref(string $enrolmentId): string
    {
        return substr(hash_hmac('sha256', $enrolmentId, (string) config('app.key')), 0, 16);
    }
}

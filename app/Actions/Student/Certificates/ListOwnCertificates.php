<?php

declare(strict_types=1);

namespace App\Actions\Student\Certificates;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\User;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

/**
 * The learner's own certificates: found through their enrolments (never by the name printed on the certificate), issued
 * ones only. A revoked certificate is never listed, downloadable or counted. Older certificates that were never tied to
 * an enrolment cannot be matched to a learner and are not listed.
 */
final class ListOwnCertificates
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * @return Builder<Certificate>
     */
    public function query(User $student): Builder
    {
        return Certificate::query()
            ->whereIn('enrolment_id', $this->own->enrolments($student)->select('id'))
            ->where('status', CertificateStatus::Valid->value)
            ->with('programme:id,name');
    }

    /**
     * One certificate of the learner's, or null (someone else's, revoked, deleted and missing look the same).
     */
    public function find(User $student, string $id): ?Certificate
    {
        return $this->query($student)->whereKey($id)->first();
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['number'],
            filters: [],
            sorts: ['issued_at' => 'issued_at'],
            defaultSort: '-issued_at',
        );
    }
}

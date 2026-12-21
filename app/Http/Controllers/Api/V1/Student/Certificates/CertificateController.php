<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Certificates;

use App\Actions\Student\Certificates\CertificatePresenter;
use App\Actions\Student\Certificates\ListOwnCertificates;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Student\Progress\ProgressResource;
use App\Models\Certificate;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * My certificates: issued ones only, found through my own enrolments. Revoked certificates do not exist for the student.
 */
class CertificateController extends ApiController
{
    public function __construct(
        private readonly ListOwnCertificates $own,
        private readonly CertificatePresenter $presenter,
    ) {}

    /**
     * My issued certificates, newest first. `q` (number), `sort=issued_at|-issued_at`, `page`, `per_page` (default 15,
     * max 100); anything else is 422. Each has `pdf_ready` and, once the file exists, a signed `download_url` (valid
     * about 10 minutes; ask again for a fresh one). Requires permission: student-certificates.view.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $student = $this->student($request);
        $page = ListQuery::paginate($this->own->query($student), $request, $this->own->definition());

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (Certificate $certificate): array => $this->presenter->handle($certificate, $student));

        return ProgressResource::collection($rows);
    }

    /**
     * One of my certificates (someone else's, a revoked one or an unknown id is 404). Requires permission:
     * student-certificates.view.
     */
    public function show(string $certificate, Request $request): ProgressResource
    {
        $student = $this->student($request);
        $found = $this->own->find($student, $certificate) ?? abort(404);

        return new ProgressResource($this->presenter->handle($found, $student));
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }
}

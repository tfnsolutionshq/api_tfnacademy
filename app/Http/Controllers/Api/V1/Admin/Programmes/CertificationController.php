<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Programmes;

use App\Actions\Admin\Programmes\DeleteCertification;
use App\Actions\Admin\Programmes\SaveCertification;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Models\Certification;
use App\Models\Programme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The certification catalogue programmes prepare learners for. Listing lives on ProgrammeController.
 */
class CertificationController extends AdminController
{
    /**
     * Requires permission: programmes.view.
     */
    public function show(Certification $certification): JsonResponse
    {
        return $this->ok($this->present($certification));
    }

    /**
     * Requires permission: programmes.create.
     */
    public function store(Request $request, SaveCertification $save): JsonResponse
    {
        return $this->created($this->present($save->handle($this->actor($request), null, $this->name($request))));
    }

    /**
     * Requires permission: programmes.update.
     */
    public function update(Request $request, Certification $certification, SaveCertification $save): JsonResponse
    {
        return $this->ok($this->present($save->handle($this->actor($request), $certification, $this->name($request))));
    }

    /**
     * Requires permission: programmes.delete.
     */
    public function destroy(Request $request, Certification $certification, DeleteCertification $delete): JsonResponse
    {
        $delete->handle($this->actor($request), $certification);

        return $this->noContent();
    }

    private function name(Request $request): string
    {
        return (string) $request->validate(['name' => ['required', 'string', 'max:191']])['name'];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Certification $certification): array
    {
        $programmes = $certification->programmes()->orderBy('name')->get();

        return [
            'id' => $certification->id,
            'name' => $certification->name,
            'programmes_count' => $programmes->count(),
            'programmes' => $programmes->map(static fn (Programme $p): array => ['id' => $p->id, 'name' => $p->name])->all(),
        ];
    }
}

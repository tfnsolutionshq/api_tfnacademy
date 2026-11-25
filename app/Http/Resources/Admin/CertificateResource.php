<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Certificate;
use App\Support\CertificateVerifyUrl;
use Illuminate\Http\Request;

/**
 * @mixin Certificate
 */
class CertificateResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'holder_name' => $this->holder_name,
            'programme' => ['id' => $this->programme_id, 'name' => $this->programme?->name],
            'level' => $this->level,
            'status' => $this->status->value,
            'issued_at' => $this->iso($this->issued_at),
            'revoked_at' => $this->iso($this->revoked_at),
            'revoke_reason' => $this->revoke_reason,
            'enrolment_id' => $this->enrolment_id,
            'issued_by' => $this->issued_by,
            'reissued_from_id' => $this->reissued_from_id,
            'pdf_ready' => $this->pdf_path !== null,
            'verify_url' => CertificateVerifyUrl::for($this->number),
        ];
    }
}

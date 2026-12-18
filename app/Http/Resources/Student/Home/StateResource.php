<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Home;

use App\Enums\StudentHomeState;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{state: StudentHomeState, enrolments: list<array<string, mixed>>, waiting: array<string, mixed>|null} $resource
 */
class StateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'state' => $this->resource['state']->value,
            'must_change_password' => $this->resource['state'] === StudentHomeState::PasswordChangeRequired,
            'enrolments' => $this->resource['enrolments'],
            'waiting' => $this->resource['waiting'],
        ];
    }
}

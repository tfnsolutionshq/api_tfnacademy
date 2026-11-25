<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateStaff
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array{name?: string, email?: string, phone?: string|null}  $data
     */
    public function handle(User $actor, User $staff, array $data): User
    {
        return DB::transaction(function () use ($actor, $staff, $data): User {
            $staff = User::query()->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();

            $changes = [];

            foreach (['name', 'email', 'phone'] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $value = $data[$field];
                $value = is_string($value) ? trim($value) : $value;

                if ($field === 'email' && is_string($value)) {
                    $value = strtolower($value);
                }

                if ($value === '') {
                    $value = null;
                }

                if ($staff->{$field} !== $value) {
                    $changes[$field] = ['from' => $staff->{$field}, 'to' => $value];
                    $staff->{$field} = $value;
                }
            }

            if ($changes !== []) {
                $staff->save();

                $this->audit->record(
                    actor: $actor,
                    action: 'staff.updated',
                    target: $staff,
                    metadata: ['changes' => $changes],
                    text: "Updated staff account for {$staff->name}",
                );
            }

            return $staff->load('roles');
        });
    }
}

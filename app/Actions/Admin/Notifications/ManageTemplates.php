<?php

declare(strict_types=1);

namespace App\Actions\Admin\Notifications;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\NotificationTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Staff edits to message wording and channel choice. Each change is audited.
 */
final class ManageTemplates
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  subject, body, automatic_enabled
     */
    public function update(User $actor, NotificationTemplate $template, array $data): NotificationTemplate
    {
        return DB::transaction(function () use ($actor, $template, $data): NotificationTemplate {
            $template->fill($data);
            $changed = array_keys($template->getDirty());

            if ($changed !== []) {
                $template->save();

                $this->audit->record(
                    actor: $actor,
                    action: 'settings.template_updated',
                    target: $template,
                    metadata: ['key' => $template->key->value, 'changed' => $changed],
                    text: "Updated the \"{$template->key->label()}\" message template",
                    kind: AuditKind::System,
                );
            }

            return $template->refresh();
        });
    }

    /**
     * @param  array<string, array<string, bool>>  $choices  template key => channel => on
     */
    public function channels(User $actor, array $choices): void
    {
        DB::transaction(function () use ($actor, $choices): void {
            $changes = [];

            foreach (NotificationTemplate::query()->whereIn('key', array_keys($choices))->lockForUpdate()->get() as $template) {
                $before = $template->channels;
                $after = [...$before, ...array_map('boolval', $choices[$template->key->value])];

                if ($after != $before) {
                    $template->update(['channels' => $after]);
                    $changes[$template->key->value] = ['from' => $before, 'to' => $after];
                }
            }

            if ($changes !== []) {
                $this->audit->record(
                    actor: $actor,
                    action: 'settings.channels_updated',
                    metadata: ['changes' => $changes],
                    text: 'Updated notification channels: '.implode(', ', array_keys($changes)),
                    kind: AuditKind::System,
                );
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Admin\Notifications;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\NotificationTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Staff edits to message wording and channel choice. Each change is audited.
 */
final class ManageTemplates
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * A staff-created template, sent by hand.
     *
     * @param  array<string, mixed>  $data  key, name, description, subject, body, automatic_enabled
     */
    public function create(User $actor, array $data): NotificationTemplate
    {
        return DB::transaction(function () use ($actor, $data): NotificationTemplate {
            $template = NotificationTemplate::query()->create([
                ...$data,
                'channels' => ['email' => true, 'whatsapp' => false, 'in_app' => false],
            ]);

            $this->audit->record(
                actor: $actor,
                action: 'settings.template_created',
                target: $template,
                metadata: ['key' => $template->key],
                text: "Created the \"{$template->label()}\" message template",
                kind: AuditKind::System,
            );

            return $template->refresh();
        });
    }

    public function delete(User $actor, NotificationTemplate $template): void
    {
        if ($template->system() !== null) {
            throw new ConflictHttpException('Built-in messages cannot be deleted.');
        }

        DB::transaction(function () use ($actor, $template): void {
            $template->delete();

            $this->audit->record(
                actor: $actor,
                action: 'settings.template_deleted',
                target: $template,
                metadata: ['key' => $template->key],
                text: "Deleted the \"{$template->label()}\" message template",
                kind: AuditKind::System,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data  name, description, subject, body, automatic_enabled
     */
    public function update(User $actor, NotificationTemplate $template, array $data): NotificationTemplate
    {
        return DB::transaction(function () use ($actor, $template, $data): NotificationTemplate {
            unset($data['key']);
            $template->fill($data);
            $changed = array_keys($template->getDirty());

            if ($changed !== []) {
                $template->save();

                $this->audit->record(
                    actor: $actor,
                    action: 'settings.template_updated',
                    target: $template,
                    metadata: ['key' => $template->key, 'changed' => $changed],
                    text: "Updated the \"{$template->label()}\" message template",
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
                $after = [...$before, ...array_map('boolval', $choices[$template->key])];

                if ($after != $before) {
                    $template->update(['channels' => $after]);
                    $changes[$template->key] = ['from' => $before, 'to' => $after];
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

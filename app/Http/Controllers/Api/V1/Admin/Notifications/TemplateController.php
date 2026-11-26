<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Notifications;

use App\Actions\Admin\Notifications\ManageTemplates;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Notifications\UpdateChannelsRequest;
use App\Http\Requests\Admin\Notifications\UpdateTemplateRequest;
use App\Http\Resources\Admin\Notifications\DeliveryResource;
use App\Http\Resources\Admin\Notifications\TemplateResource;
use App\Models\NotificationDelivery;
use App\Models\NotificationTemplate;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use App\Support\Templates\TemplateRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TemplateController extends AdminController
{
    /**
     * Message templates. Requires permission: settings.view.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $definition = new ListDefinition(
            search: ['key', 'subject', 'body'],
            filters: ['key' => Filter::in('key')],
            sorts: ['key' => 'key', 'updated_at' => 'updated_at'],
            defaultSort: 'key',
        );

        return $this->paginated(NotificationTemplate::query(), $request, $definition, TemplateResource::class);
    }

    /**
     * Requires permission: settings.view.
     */
    public function show(NotificationTemplate $notificationTemplate): TemplateResource
    {
        return new TemplateResource($notificationTemplate);
    }

    /**
     * Edit wording, or switch a scheduled reminder on. Requires permission: settings.update.
     */
    public function update(UpdateTemplateRequest $request, NotificationTemplate $notificationTemplate, ManageTemplates $action): TemplateResource
    {
        return new TemplateResource($action->update($this->actor($request), $notificationTemplate, $request->validated()));
    }

    /**
     * Render the saved or submitted wording with sample values. Writes nothing. Requires permission: settings.view.
     */
    public function preview(UpdateTemplateRequest $request, NotificationTemplate $notificationTemplate): JsonResponse
    {
        $values = [
            'first_name' => 'Ada', 'programme' => 'Frontend Development', 'amount' => '₦150,000.00',
            'cohort_name' => 'Cohort 3', 'start_date' => '12 January 2027', 'time' => '10:00',
            'assignment_name' => 'Landing page', 'days_left' => '2', 'cert_link' => 'https://example.com/verify',
            'minutes_left' => '10', 'login_link' => 'https://example.com/set-password',
        ];

        return $this->ok([
            'subject' => TemplateRenderer::subject((string) ($request->validated('subject') ?? $notificationTemplate->subject), $values),
            'lines' => TemplateRenderer::body((string) ($request->validated('body') ?? $notificationTemplate->body), $values, markdown: false),
        ]);
    }

    /**
     * The channel matrix. Requires permission: settings.view.
     */
    public function channels(): AnonymousResourceCollection
    {
        return TemplateResource::collection(NotificationTemplate::query()->orderBy('key')->get());
    }

    /**
     * Requires permission: settings.update.
     */
    public function updateChannels(UpdateChannelsRequest $request, ManageTemplates $action): AnonymousResourceCollection
    {
        $action->channels($this->actor($request), $request->choices());

        return $this->channels();
    }

    /**
     * What was sent, failed or skipped. Requires permission: settings.view.
     */
    public function deliveries(Request $request): AnonymousResourceCollection
    {
        $definition = new ListDefinition(
            search: ['recipient', 'error', 'template_key'],
            filters: [
                'template' => Filter::in('template_key'),
                'channel' => Filter::in('channel'),
                'status' => Filter::in('status'),
                'from' => Filter::from('created_at'),
                'to' => Filter::to('created_at'),
            ],
            sorts: ['created_at' => 'created_at', 'status' => 'status'],
            defaultSort: '-created_at',
        );

        return $this->paginated(NotificationDelivery::query(), $request, $definition, DeliveryResource::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Notifications;

use App\Enums\NotificationChannel;
use App\Models\NotificationTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Payload: `{"templates": {"welcome": {"whatsapp": true}}}`. Channels left out are unchanged.
 */
class UpdateChannelsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'templates' => ['required', 'array', 'min:1'],
            'templates.*' => ['required', 'array', 'min:1'],
            'templates.*.*' => ['required', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('templates', []) as $name => $channels) {
                    $template = NotificationTemplate::query()->where('key', (string) $name)->first();

                    if ($template === null) {
                        $validator->errors()->add("templates.{$name}", 'Unknown message.');

                        continue;
                    }

                    foreach ((array) $channels as $channelName => $on) {
                        $channel = NotificationChannel::tryFrom((string) $channelName);
                        $field = "templates.{$name}.{$channelName}";

                        if ($channel === null || ! in_array($channel, $template->allowedChannels(), true)) {
                            $validator->errors()->add($field, 'This channel is not available for this message.');
                        } elseif ($channel === NotificationChannel::Email && $template->emailIsLocked() && ! filter_var($on, FILTER_VALIDATE_BOOLEAN)) {
                            $validator->errors()->add($field, 'This email cannot be switched off: new students need it to sign in.');
                        }
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public function choices(): array
    {
        $choices = [];

        foreach ((array) $this->validated('templates') as $key => $channels) {
            foreach ((array) $channels as $channel => $on) {
                $choices[(string) $key][(string) $channel] = filter_var($on, FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $choices;
    }
}

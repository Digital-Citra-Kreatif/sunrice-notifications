<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Store
{
    public function __construct(private Registry $registry, private Context $context) {}

    public function table(string $name): Builder
    {
        return DB::table($name)->where('scope', $this->context->scope());
    }

    public function rules(): array
    {
        $rules = [];
        foreach ($this->registry->all() as $e) {
            if ($e->system) {
                $rules['system:'.$e->key] = $e->defaults();
            }
        }
        foreach ($this->table('sn_rules')->get() as $row) {
            $rule = decrypt($row->settings);
            $event = $this->registry->all()[$rule['event']] ?? null;
            if (! $event || $event->locked) {
                continue;
            }
            if (str_starts_with($row->key, 'system:') && (! isset($rules[$row->key]) || $row->key !== 'system:'.$event->key)) {
                continue;
            }
            $rules[$row->key] = $rule;
        }

        return $rules;
    }

    public function save(?string $key, array $settings): string
    {
        $event = $this->registry->get($settings['event']);
        abort_if($event->locked, 403);
        if ($key !== null) {
            $old = $this->rules()[$key] ?? abort(404);
            abort_if($old['event'] !== $event->key, 422);
        }
        Rules::check($event, $settings);
        foreach ($settings['messages'] as &$message) {
            $message['body'] = RichText::clean($message['body']);
        }
        $key ??= (string) Str::uuid();
        DB::table('sn_rules')->upsert([['scope' => $this->context->scope(), 'key' => $key, 'settings' => encrypt($settings)]], ['scope', 'key'], ['settings']);

        return $key;
    }

    public function delete(string $key): void
    {
        abort_unless(Str::isUuid($key), 403);
        $this->table('sn_rules')->where('key', $key)->delete();
    }
}

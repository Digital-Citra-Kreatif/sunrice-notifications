<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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

    /**
     * Tells one state of a rule from another. A built-in one that nobody changed has the same version in every
     * language, though its name differs.
     */
    public function version(array $rule): string
    {
        return $rule === $this->registry->get($rule['event'])->defaults() ? 'default' : hash('xxh128', serialize($rule));
    }

    /** A rule as it is stored. */
    public static function clean(array $settings): array
    {
        foreach ($settings['messages'] as &$message) {
            $message['body'] = RichText::clean($message['body']);
        }

        return $settings;
    }

    /** With the version that was seen, it's refused when somebody has changed the rule since. */
    public function save(?string $key, array $settings, ?string $version = null): string
    {
        $event = $this->registry->get($settings['event']);
        abort_if($event->locked, 403);
        if ($key !== null) {
            $old = $this->rules()[$key] ?? abort(404);
            abort_if($old['event'] !== $event->key, 422);
        }
        Rules::check($event, $settings);
        $settings = self::clean($settings);
        $row = ['scope' => $this->context->scope(), 'key' => $key ?? (string) Str::uuid(), 'settings' => encrypt($settings)];
        if ($key === null || $version === null) {
            DB::table('sn_rules')->upsert([$row], ['scope', 'key'], ['settings']);

            return $row['key'];
        }
        $rule = fn () => $this->table('sn_rules')->where('key', $key);
        $seen = $rule()->value('settings');
        $current = $seen === null ? $this->rules()[$key] ?? abort(404) : decrypt($seen);
        // Only what was just read is replaced: a save in between leaves nothing to update, or a row in the way of the new one.
        $saved = $this->version($current) === $version && ($seen === null
            ? DB::table('sn_rules')->insertOrIgnore($row)
            : $rule()->where('settings', $seen)->update(['settings' => $row['settings']]));
        if (! $saved) {
            $now = $rule()->value('settings');
            // The same save sent twice changes nothing.
            if ($now === null || decrypt($now) !== $settings) {
                throw ValidationException::withMessages(['version' => __('A colleague saved this while you were working on it. What you typed is still here, and not saved.')]);
            }
        }

        return $key;
    }

    public function delete(string $key, ?string $version = null): void
    {
        abort_unless(Str::isUuid($key), 403);
        $rule = fn () => $this->table('sn_rules')->where('key', $key);
        $seen = $version === null ? null : $rule()->value('settings');
        if ($seen === null) {
            $rule()->delete();
        } elseif ($this->version(decrypt($seen)) !== $version || ! $rule()->where('settings', $seen)->delete()) {
            throw ValidationException::withMessages(['version' => __('A colleague changed this notification after you opened it, so it isn’t deleted.')]);
        }
    }
}

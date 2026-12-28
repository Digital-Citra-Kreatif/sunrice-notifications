<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use InvalidArgumentException;

final class AdminController
{
    public function __construct(private Registry $registry, private Store $store) {}

    public function index()
    {
        Gate::authorize('notifications.manage');
        $can = [];
        foreach (['route', 'test', 'history', 'retry'] as $ability) {
            $can[$ability] = Gate::allows('notifications.'.$ability);
        }
        $rules = $this->store->rules();
        if (! $can['route']) {
            $rules = array_filter($rules, fn ($r) => ! $r['addresses'] && ! $r['roles']);
        }

        return Inertia::render('Notifications/Builder', [
            'events' => array_map(fn ($e) => $e->editor(), $this->registry->all()),
            'rules' => $rules, 'operators' => Rules::OPS, 'can' => $can,
            'language' => app()->getLocale(), 'roles' => $can['route'] ? app(Context::class)->roles() : [],
            'history' => $can['history'] ? $this->store->table('sn_deliveries')->latest()->limit(100)->get(['id', 'event', 'status', 'created_at']) : [],
        ]);
    }

    public function action(Request $request)
    {
        Gate::authorize('notifications.manage');
        $data = $request->validate(['action' => 'required|in:save,preview,test,delete,retry', 'key' => 'nullable|string|max:130', 'rule' => 'nullable|array', 'locale' => 'nullable|string|max:16']);
        $action = $data['action'];
        $key = $data['key'] ?? null;
        if ($action === 'retry') {
            Gate::authorize('notifications.history');
            Gate::authorize('notifications.retry');
            app(Engine::class)->retry($key ?? abort(422));

            return response()->noContent();
        }
        if ($key !== null) {
            $old = $this->store->rules()[$key] ?? abort(404);
            if ($old['roles'] || $old['addresses']) {
                Gate::authorize('notifications.route');
            }
        }
        if ($action === 'delete') {
            $this->store->delete($key ?? abort(422));

            return response()->noContent();
        }
        $rule = $data['rule'] ?? abort(422);
        if (is_array($rule['messages'] ?? null)) {
            foreach ($rule['messages'] as &$message) {
                if (is_array($message) && array_key_exists('preheader', $message) && $message['preheader'] === null) {
                    $message['preheader'] = '';
                }
            }
            unset($message);
        }
        if (! empty($rule['addresses']) || ! empty($rule['roles'])) {
            Gate::authorize('notifications.route');
        }
        abort_unless(is_string($rule['event'] ?? null), 422);
        try {
            $event = $this->registry->get($rule['event']);
            abort_if($event->locked && ($action !== 'preview' || $rule != $event->defaults()), 403);
            Rules::check($event, $rule);
            if ($action === 'save') {
                return response()->json(['key' => $this->store->save($key, $rule)]);
            }
            [$title, $body] = app(Renderer::class)->render($rule, $event->sample, $data['locale'] ?? 'en');
            if ($action === 'test') {
                Gate::authorize('notifications.test');
                $address = Rules::address($request->user()->email);
                try {
                    Mail::to($address)->send(new Letter('[Test] '.$title, $body));
                } catch (\Throwable) {
                    abort(502);
                }

                return response()->noContent();
            }

            return response()->json(compact('title', 'body'));
        } catch (InvalidArgumentException) {
            abort(422);
        }
    }
}

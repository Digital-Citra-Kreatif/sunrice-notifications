<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Sunrice\Admin\Panel;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** The pages, and one POST for every change. The editor posts through Inertia, everything else gets JSON. */
final class AdminController
{
    public function __construct(private Registry $registry, private Store $store) {}

    /** The list, or with ?view=history what was sent. */
    public function index(Request $request)
    {
        $can = $this->can();
        // Who may only see the history gets it at the address in the menu.
        $history = $can['history'] && ($request->query('view') === 'history' || ! $can['manage']);
        if (! $history) {
            Gate::authorize('notifications.manage');
        }
        $rules = $can['manage'] ? $this->store->rules() : [];
        if (! $can['route']) {
            $rules = array_filter($rules, fn ($r) => ! $r['addresses'] && ! $r['roles']);
        }

        return $this->page('Index', $request, [
            'events' => $can['manage'] ? array_map(fn ($e) => $e->editor(), $this->registry->all()) : [],
            'rules' => $rules,
            'versions' => array_map($this->store->version(...), $rules),
            'can' => $can,
            'view' => $history ? 'history' : 'rules',
            'history' => $can['history'] ? $this->store->table('sn_deliveries')->latest()->limit(100)->get(['id', 'event', 'status', 'created_at'])
                ->each(function ($row) {
                    $row->label = isset($this->registry->all()[$row->event]) ? $this->registry->get($row->event)->title() : Definition::readable($row->event);
                    $row->created_at = Carbon::parse($row->created_at)->toIso8601String();
                }) : [],
        ]);
    }

    /** A new notification: for ?event=…, or a copy of ?copy=…. */
    public function create(Request $request)
    {
        Gate::authorize('notifications.manage');
        $events = array_filter($this->registry->all(), fn ($e) => ! $e->locked);
        abort_unless((bool) $events, 404);
        $copy = $request->query('copy');
        $event = $request->query('event');
        $rule = is_string($copy) ? $this->rule($copy) : ($events[is_string($event) ? $event : ''] ?? reset($events))->defaults();
        if (is_string($copy)) {
            // Within the length a name may have.
            $rule['name'] = mb_strcut($rule['name'], 0, 140).' '.__('(copy)');
        }

        return $this->editor($request, null, [...$rule, 'enabled' => false], $events);
    }

    public function edit(Request $request, string $key)
    {
        Gate::authorize('notifications.manage');
        $rule = $this->rule($key);

        // Just after a save it's the version of that save: a colleague's of a moment later is one they haven't seen.
        $version = session('notification_saved')[$key] ?? $this->store->version($rule);

        return $this->editor($request, $key, $rule, [$rule['event'] => $this->registry->get($rule['event'])], $version);
    }

    public function action(Request $request)
    {
        Gate::authorize($request->input('action') === 'retry' ? 'notifications.history' : 'notifications.manage');
        $data = $request->validate(['action' => 'required|in:save,switch,preview,test,delete,retry', 'key' => 'nullable|string|max:130', 'rule' => 'nullable|array', 'enabled' => 'required_if:action,switch|boolean', 'locale' => 'nullable|string|max:16', 'version' => 'nullable|string|max:40']);
        $action = $data['action'];
        $key = $data['key'] ?? null;
        // The screens always say which version they show. Other callers may leave it out, and then the last save wins.
        $version = $data['version'] ?? ($request->header('X-Inertia') ? '' : null);
        if ($action === 'retry') {
            Gate::authorize('notifications.retry');
            try {
                app(Engine::class)->retry($key ?? abort(422));
            } catch (HttpException $e) {
                if (! $request->header('X-Inertia')) {
                    throw $e;
                }

                return back()->with('error', __('This email can’t be sent again. It may already be on its way.'));
            }

            return $this->done($request, null, __('The email is in the queue again.'));
        }
        if ($key !== null) {
            $old = $this->store->rules()[$key] ?? abort(404);
            if ($old['roles'] || $old['addresses']) {
                Gate::authorize('notifications.route');
            }
        }
        if ($action === 'delete') {
            $this->store->delete($key ?? abort(422), $version);
            // From the list back to the list as it was, with its search and filters. From the editor to all of it.
            $from = url()->previous();

            return $this->done($request, strtok($from, '?') === $request->url() ? $from : $request->url(), __('Notification deleted.'));
        }
        if ($action === 'switch') {
            // Only this, so the rest is as the store has it.
            $data['rule'] = [...$old ?? abort(422), 'enabled' => (bool) $data['enabled']];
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
        } catch (InvalidArgumentException) {
            abort(422);
        }
        abort_if($event->locked && ($action !== 'preview' || $rule != $event->defaults()), 403);
        if ($errors = Rules::errors($event, $rule)) {
            throw ValidationException::withMessages($errors);
        }
        if ($action === 'save' || $action === 'switch') {
            try {
                $saved = $this->store->save($key, $rule, $version);
            } catch (ValidationException $e) {
                throw $action === 'save' ? $e : ValidationException::withMessages(['version' => __('This notification was changed or deleted in the meantime, so nothing was saved. The list is up to date now.')]);
            }
            $request->hasSession() && $request->session()->flash('notification_saved', [$saved => $this->store->version(Store::clean($rule))]);
            if (! $request->header('X-Inertia')) {
                return response()->json(['key' => $saved]);
            }

            return $key !== null ? $this->done($request, null, __('Notification saved.'))
                : $this->done($request, $request->url().'/'.rawurlencode($saved).'/edit', $rule['enabled'] ? __('Notification created.') : __('Notification created. It stays off until you turn it on.'));
        }
        $locale = $data['locale'] ?? 'en';
        try {
            [$title, $body] = app(Renderer::class)->render($rule, $event->sample, $locale);
        } catch (InvalidArgumentException) {
            $shown = isset($rule['messages'][$locale]) ? $locale : array_key_first($rule['messages']);
            throw ValidationException::withMessages(["messages.$shown.subject" => __('With its data filled in, this subject is empty or too long.')]);
        }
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
    }

    /** After a change: to a page (or back) with a toast in the panel, else an empty answer. */
    private function done(Request $request, ?string $to, string $message)
    {
        return $request->header('X-Inertia')
            ? ($to === null ? back() : redirect($to))->with('success', $message)
            : response()->noContent();
    }

    /** What this person may do beyond opening the editor. */
    private function can(): array
    {
        $can = [];
        foreach (['manage', 'route', 'test', 'history', 'retry'] as $ability) {
            $can[$ability] = Gate::allows('notifications.'.$ability);
        }

        return $can;
    }

    /** A saved rule this person may open. */
    private function rule(string $key): array
    {
        $rule = $this->store->rules()[$key] ?? abort(404);
        abort_if($this->registry->get($rule['event'])->locked, 403);
        if ($rule['roles'] || $rule['addresses']) {
            Gate::authorize('notifications.route');
        }

        return $rule;
    }

    /** @param  array<string, Definition>  $events  those to choose from */
    private function editor(Request $request, ?string $key, array $rule, array $events, ?string $version = null)
    {
        if ($this->registry->get($rule['event'])->providersOnly) {
            $rule = [...$rule, 'roles' => [], 'addresses' => []];
        }
        $others = array_count_values(array_column(array_filter($this->store->rules(), fn ($r, $id) => $r['enabled'] && $id !== $key, ARRAY_FILTER_USE_BOTH), 'event'));
        $can = $this->can();

        return $this->page('Edit', $request, [
            'id' => $key,
            'rule' => $rule,
            'version' => $version,
            'events' => array_map(fn ($e) => [...$e->editor(), 'others' => $others[$e->key] ?? 0], $events),
            'operators' => Rules::OPS,
            'roles' => $can['route'] ? app(Context::class)->roles() : [],
            'can' => $can,
        ]);
    }

    private function page(string $name, Request $request, array $props)
    {
        return Inertia::render('Notifications/'.$name, [...$props, 'settingsNav' => app(Panel::class)->settingsNavigation($request->user())]);
    }
}

import React, {
  Choose,
  Field,
  FieldError,
  Head,
  Icon,
  ReadOnlyNote,
  Required,
  adminUrl,
  copyUrl,
  home,
  operatorLabel,
  roleLabel,
  router,
  t,
  ui,
  useForm,
  useReadOnly,
  valueLabel,
} from "./panel.jsx";

const {
  Badge,
  Button,
  Checkbox,
  CollapsibleCard,
  CollapsibleCardGroup,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
  Input,
  Label,
  LanguageTabs,
  PageHeader,
  RichTextEditor,
  SettingsLayout,
  Switch,
  toast,
  useBreadcrumbs,
  useConfirm,
  useUnsavedChanges,
} = ui;

/** What the message editor can make and saving takes out again (RichText::clean()). */
const DROPPED = /<(a|hr|table|mark|sub|sup|h[1456])\b/;

function languageName(code) {
  try {
    const names = new Intl.DisplayNames(
      [document.documentElement.lang || "en"],
      {
        type: "language",
      },
    );
    return names.of(code.replace("_", "-"));
  } catch {
    return code;
  }
}

export default function Edit(props) {
  return (
    <SettingsLayout items={props.settingsNav} current="email-notifications">
      {/* A fresh form per notification: creating one opens its own page. */}
      <Editor key={props.id ?? "new"} {...props} />
    </SettingsLayout>
  );
}

function Editor({
  id,
  rule: saved,
  version,
  events,
  operators,
  roles,
  can,
}) {
  const form = useForm(saved);
  // The version this form was filled in from. A refused save brings the colleague's, and never puts it in place of what is typed.
  const [seen, setSeen] = React.useState(version);
  const [refused, setRefused] = React.useState(null);
  const own = refused === "gone" ? null : id;
  const rule = form.data;
  const event = events[rule.event];
  const errors = form.errors;
  const languages = Object.keys(rule.messages);
  const firstLanguage = (messages) => {
    const panelLanguage = document.documentElement.lang;
    return messages[panelLanguage] ? panelLanguage : Object.keys(messages)[0];
  };
  const [lang, setLang] = React.useState(() => firstLanguage(rule.messages));
  const [typed, setTyped] = React.useState("");
  const [preview, setPreview] = React.useState(null);
  const [busy, setBusy] = React.useState(false);
  // The message editor reads its text once: a new number shows it a new one.
  const [round, setRound] = React.useState(0);
  const [confirm, dialog] = useConfirm();
  const readOnly = useReadOnly();
  const title = id ? saved.name : t("New notification");
  useBreadcrumbs([
    { label: t("Settings"), href: adminUrl("settings") },
    { label: t("Email notifications"), href: home() },
    { label: title },
  ]);

  /** Changes part of the rule; errors at or under `at` are answered by it. */
  const change = (patch, ...at) => {
    form.setData((data) => ({ ...data, ...patch }));
    const answered = Object.keys(errors).filter((key) =>
      at.some((a) => key === a || key.startsWith(a + ".")),
    );
    if (answered.length) form.clearErrors(...answered);
  };
  const restart = (data) => {
    form.setDefaults(data);
    form.setData(data);
    form.clearErrors();
    setTyped("");
    if (!data.messages[lang]) setLang(firstLanguage(data.messages));
    setRound((r) => r + 1);
  };

  /** Shows the first problem, also when it's in the other language. */
  const reveal = (found) => {
    const [, wrong] = Object.keys(found)
      .map((key) => key.split("."))
      .filter(([part]) => part === "messages")
      .sort((a, b) => (b[1] === lang) - (a[1] === lang))[0] ?? [null, lang];
    setLang(wrong);
    setTimeout(() =>
      document.querySelector('.sn-form [aria-invalid="true"]')?.focus(),
    );
  };
  /** An address still being typed would be lost without a word. */
  const unfinished = () => {
    if (!typed.trim()) return false;
    form.setError("addresses", t("Add this address first, or clear it."));
    document.getElementById("sn-addresses")?.focus();
    return true;
  };

  /** A change to a notification that may be a colleague's by now, or gone. */
  const visit = (action) => ({
    preserveScroll: true,
    onError: (found) => (found.version ? setRefused(action) : reveal(found)),
    // The panel's page for these would take the place of what is typed.
    onHttpException: ({ status }) => {
      if (!id || (status !== 403 && status !== 404)) return;
      setRefused(status === 404 ? "gone" : "denied");
      // Saved as a new one and refused: its errors went to the page that is gone, so ask for them here.
      if (own === null) run("preview");
      return false;
    },
  });
  const save = (over = {}) => {
    if (form.processing || readOnly || unfinished()) return;
    const as = { key: id, version: seen, ...over };
    setSeen(as.version);
    setRefused(null);
    form.transform((data) => ({ action: "save", ...as, rule: data }));
    form.post(home(), {
      ...visit("save"),
      onSuccess: (page) => {
        setSeen(page.props.version);
        const cleaned = Object.values(rule.messages).some((m) =>
          DROPPED.test(m.body),
        );
        if (id && cleaned) restart(page.props.rule);
        else form.setDefaults();
      },
    });
  };
  useUnsavedChanges(form.isDirty, () => save());

  /**
   * Preview and test work with what's on screen, saved or not. The button isn't disabled meanwhile:
   * it would lose the focus the dialog gives back.
   */
  const run = async (action) => {
    if (busy || unfinished()) return;
    setBusy(true);
    form.clearErrors();
    try {
      const token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1];
      const response = await fetch(home(), {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": decodeURIComponent(token ?? ""),
        },
        body: JSON.stringify({ action, key: own, rule, locale: lang }),
      });
      if (response.status === 422) {
        const found = Object.entries((await response.json()).errors ?? {});
        const first = Object.fromEntries(found.map(([k, [m]]) => [k, m]));
        form.setError(first);
        reveal(first);
        toast.error(Object.values(first)[0] ?? t("Something went wrong."));
      } else if (!response.ok) {
        toast.error(
          response.status === 502
            ? t("The test email couldn’t be sent. Check the mail settings.")
            : t("That didn’t work. Reload the page and try again."),
        );
      } else if (action === "preview") {
        setPreview(await response.json());
      } else {
        toast.success(t("Test sent. Check your inbox."));
      }
    } catch {
      toast.error(t("No connection. Try again in a moment."));
    }
    setBusy(false);
  };

  const chooseEvent = (key) => {
    const next = () => restart({ ...events[key].defaults, enabled: false });
    if (form.isDirty || typed.trim())
      confirm(
        t("Change the event? What you’ve filled in is replaced."),
        next,
        { label: t("Change event") },
      );
    else next();
  };
  const remove = () =>
    confirm(
      t("Delete “:name”? This can’t be undone.", { name: saved.name }),
      () => {
        setRefused(null);
        router.post(
          home(),
          // After a refusal the question names what the colleague made of it.
          {
            action: "delete",
            key: id,
            version: refused === "delete" ? version : seen,
          },
          visit("delete"),
        );
      },
      { label: t("Delete"), destructive: true },
    );

  // Then a role or an address will do as well.
  const routed = can.route && !event.providersOnly;
  const under = (...parts) =>
    Object.keys(errors).some((key) => parts.includes(key.split(".")[0]));
  const checks = (field, name, choices, labels, required) => (
    <div
      role="group"
      aria-labelledby={`sn-${field}-label`}
      aria-describedby={errors[field] ? `sn-${field}-error` : undefined}
      className="sn-field"
    >
      <span id={`sn-${field}-label`} className="sn-strong">
        {name}
        {required && <Required />}
      </span>
      {/* One that's no longer offered stays, so it can be unticked. */}
      {[...new Set([...choices, ...rule[field]])].map((c) => (
        <div key={c} className="sn-check">
          <Checkbox
            id={`sn-${field}-${c}`}
            checked={rule[field].includes(c)}
            aria-invalid={errors[field] ? true : undefined}
            onCheckedChange={(on) =>
              change(
                {
                  [field]: on
                    ? [...rule[field], c]
                    : rule[field].filter((x) => x !== c),
                },
                field,
                ...(field === "roles" ? ["to"] : []),
              )
            }
          />
          <Label htmlFor={`sn-${field}-${c}`} className="sn-plain">
            {labels?.[c] ?? c}
          </Label>
        </div>
      ))}
      <FieldError id={`sn-${field}-error`} message={errors[field]} />
    </div>
  );

  return (
    <form
      className="sn-form"
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        save();
      }}
    >
      <Head title={title} />
      {dialog}
      <PageHeader
        title={title}
        back={{ href: home(), label: t("Back to email notifications") }}
        menu={
          readOnly
            ? []
            : [
                ...(can.test
                  ? [
                      {
                        label: t("Send me a test"),
                        icon: <Icon name="send" />,
                        onSelect: () => run("test"),
                      },
                    ]
                  : []),
                ...(id
                  ? [
                      {
                        label: t("Duplicate"),
                        icon: <Icon name="copy" />,
                        href: copyUrl(id),
                      },
                    ]
                  : []),
                ...(id && !id.startsWith("system:")
                  ? [
                      {
                        label: t("Delete"),
                        icon: <Icon name="trash" />,
                        destructive: true,
                        onSelect: remove,
                      },
                    ]
                  : []),
              ]
        }
        actions={
          !readOnly && (
            <Button
              type="button"
              variant="outline"
              aria-busy={busy}
              onClick={() => run("preview")}
            >
              {t("Preview")}
            </Button>
          )
        }
        primary={
          !readOnly && (
            <Button type="submit" disabled={form.processing}>
              {id ? t("Save") : t("Create notification")}
            </Button>
          )
        }
      >
        {/* Its space is kept, so the header doesn't move at the first change. */}
        <span
          className="sn-hint sn-unsaved"
          aria-hidden={!form.isDirty}
          data-on={form.isDirty}
        >
          {t("Unsaved changes")}
        </span>
      </PageHeader>
      {readOnly && <ReadOnlyNote />}
      {refused && (
        <Refused
          why={refused}
          onTheirs={() => {
            setSeen(version);
            setRefused(null);
            restart(saved);
          }}
          onMine={() =>
            confirm(
              t("Save your version over theirs? Their changes are replaced."),
              () => save({ version }),
              { label: t("Save mine anyway"), destructive: true },
            )
          }
          onNew={() => save({ key: null })}
          onDelete={remove}
        />
      )}
      <FieldError message={errors.rule} />

      <CollapsibleCardGroup className="sn-cards">
        <CollapsibleCard
          title={t("When it’s sent")}
          titleClassName="text-base"
          hasErrors={under("name", "match", "conditions")}
          contentClassName="sn-stack"
        >
          <div className="sn-check">
            <Switch
              id="sn-enabled"
              checked={rule.enabled}
              onCheckedChange={(enabled) => change({ enabled })}
            />
            <Label htmlFor="sn-enabled">{t("Active")}</Label>
          </div>
          <div className="sn-two">
            <Field
              id="sn-event"
              label={t("Event")}
              required={!id}
              hint={
                rule.enabled && event.others > 0
                  ? event.overlap
                  : id && t("To use another event, create a new notification.")
              }
            >
              {(aria) => (
                <Choose
                  {...aria}
                  disabled={Boolean(id)}
                  value={rule.event}
                  onChange={chooseEvent}
                  options={Object.entries(events).map(([value, e]) => ({
                    value,
                    label: e.label,
                  }))}
                />
              )}
            </Field>
            <Field
              id="sn-name"
              label={t("Name")}
              required
              hint={t("Only shown here, not in the email.")}
              error={errors.name}
            >
              {(aria) => (
                <Input
                  {...aria}
                  value={rule.name}
                  onChange={(e) => change({ name: e.target.value }, "name")}
                />
              )}
            </Field>
          </div>
          {Object.keys(event.types).length > 0 && (
            <Conditions
              event={event}
              rule={rule}
              operators={operators}
              errors={errors}
              onChange={(patch) => change(patch, "conditions")}
            />
          )}
        </CollapsibleCard>

        <CollapsibleCard
          title={t("Recipients")}
          titleClassName="text-base"
          hasErrors={under("to", "roles", "addresses")}
          contentClassName="sn-stack"
        >
          {routed && (
            <p className="sn-hint">
              {t("Choose or fill in at least one of these.")}
            </p>
          )}
          {checks(
            "to",
            t("Send to"),
            event.recipients,
            event.labels.recipients,
            !routed,
          )}
          {routed && (
            <>
              {(roles.length > 0 || rule.roles.length > 0) &&
                checks(
                  "roles",
                  t("Everyone with this role"),
                  roles,
                  Object.fromEntries(
                    [...roles, ...rule.roles].map((r) => [r, roleLabel(r)]),
                  ),
                )}
              <Addresses
                value={rule.addresses}
                errors={errors}
                typed={typed}
                onType={(text) => {
                  setTyped(text);
                  if (errors.addresses) form.clearErrors("addresses");
                }}
                onError={(message) => form.setError("addresses", message)}
                onChange={(addresses) =>
                  change({ addresses }, "addresses", "to")
                }
              />
            </>
          )}
        </CollapsibleCard>

        <CollapsibleCard
          title={t("Email content")}
          titleClassName="text-base"
          hasErrors={under("messages", "files")}
          contentClassName="sn-stack"
        >
          <LanguageTabs
            value={lang}
            onValueChange={setLang}
            languages={languages.map((code, i) => ({
              code,
              name: languageName(code),
              main: i === 0,
              status: Object.keys(errors).some((key) =>
                key.startsWith(`messages.${code}.`),
              )
                ? { tone: "warning", label: t("Needs attention") }
                : null,
            }))}
          >
            {(code) => (
              <Message
                key={`${rule.event}-${round}`}
                code={code}
                event={event}
                message={rule.messages[code]}
                errors={errors}
                onChange={(part, text) =>
                  form.setData((data) => ({
                    ...data,
                    messages: {
                      ...data.messages,
                      [code]: { ...data.messages[code], [part]: text },
                    },
                  }))
                }
                onAnswer={(part) =>
                  errors[`messages.${code}.${part}`] &&
                  form.clearErrors(`messages.${code}.${part}`)
                }
              />
            )}
          </LanguageTabs>
          {(event.attachments.length > 0 || rule.files.length > 0) &&
            checks(
              "files",
              t("Attachments"),
              event.attachments,
              event.labels.attachments,
            )}
        </CollapsibleCard>
      </CollapsibleCardGroup>

      <Dialog
        open={preview !== null}
        onOpenChange={(open) => !open && setPreview(null)}
      >
        <DialogContent className="sn-preview">
          <DialogHeader>
            <DialogTitle>{t("Preview")}</DialogTitle>
            <DialogDescription>
              {t("With example data, in :language.", {
                language: languageName(lang),
              })}
            </DialogDescription>
          </DialogHeader>
          <p className="sn-strong">
            <span className="sn-hint">{t("Subject")}:</span> {preview?.title}
          </p>
          <iframe
            sandbox=""
            title={t("Email preview")}
            srcDoc={preview?.body}
          />
        </DialogContent>
      </Dialog>
    </form>
  );
}

/** In sight, also for who saved with the keyboard from the end of the form. */
const inSight = (box) => box?.scrollIntoView({ block: "center" });

/** Under the title: a colleague was first. What is typed stays until somebody chooses. */
function Refused({ why, onTheirs, onMine, onNew, onDelete }) {
  const message = {
    save: t(
      "A colleague saved this while you were working on it. What you typed is still here, and not saved.",
    ),
    delete: t(
      "A colleague changed this notification after you opened it, so it isn’t deleted.",
    ),
    gone: t(
      "A colleague deleted this notification. What you typed is still here, and not saved.",
    ),
    denied: t(
      "You can no longer change this notification. What you typed is still here, and not saved.",
    ),
  }[why];
  const [label, onClick] = {
    save: [t("Save mine anyway"), onMine],
    delete: [t("Delete anyway"), onDelete],
    gone: [t("Save as a new notification"), onNew],
  }[why] ?? [null];
  return (
    <div ref={inSight} role="alert" className="sn-refused">
      <span>{message}</span>
      <span className="sn-row">
        {["save", "delete"].includes(why) && (
          <Button type="button" variant="outline" size="sm" onClick={onTheirs}>
            {t("Load theirs")}
          </Button>
        )}
        {label && (
          <Button
            type="button"
            variant={why === "gone" ? "outline" : "destructive"}
            size="sm"
            onClick={onClick}
          >
            {label}
          </Button>
        )}
      </span>
    </div>
  );
}

function Conditions({ event, rule, operators, errors, onChange }) {
  const fields = Object.keys(event.types);
  const start = (field) => ({
    field,
    op: "=",
    value: event.types[field] === "boolean" ? true : "",
  });
  const set = (i, patch) =>
    onChange({
      conditions: rule.conditions.map((c, at) =>
        at === i ? { ...c, ...patch } : c,
      ),
    });
  return (
    <div className="sn-field" role="group" aria-labelledby="sn-conditions">
      <span id="sn-conditions" className="sn-strong">
        {t("Conditions")}
      </span>
      {rule.conditions.length === 0 && (
        <p className="sn-hint">
          {t("None: it’s sent every time the event happens.")}
        </p>
      )}
      {rule.conditions.length > 1 && (
        <Choose
          className="sn-match"
          aria-label={t("Which conditions must be met")}
          value={rule.match}
          onChange={(match) => onChange({ match })}
          options={[
            { value: "all", label: t("All conditions are met") },
            { value: "any", label: t("At least one condition is met") },
          ]}
        />
      )}
      {rule.conditions.map((condition, i) => {
        const { field, op, value } = condition;
        const type = event.types[field];
        const number = { number: i + 1 };
        const known = event.choices[field] ?? [];
        const picks = known.length > 0 && ["=", "!="].includes(op);
        const message = ["field", "op", "value"]
          .map((part) => errors[`conditions.${i}.${part}`])
          .find(Boolean);
        const aria = {
          "aria-label": t("Condition :number: value", number),
          "aria-invalid": message ? true : undefined,
          "aria-describedby": message ? `sn-condition-${i}` : undefined,
        };
        // Comparisons a list has no use for only stay where they were saved.
        const ops = (operators[type] ?? []).filter(
          (o) => !known.length || ["=", "!=", op].includes(o),
        );
        return (
          <div key={i}>
            <div className="sn-condition">
              <div>
                <Choose
                  aria-label={t("Condition :number: what to check", number)}
                  value={field}
                  onChange={(next) => set(i, start(next))}
                  options={[...new Set([...fields, field])].map((f) => ({
                    value: f,
                    label: event.labels.fields[f] ?? f,
                  }))}
                />
              </div>
              <div>
                <Choose
                  aria-label={t("Condition :number: comparison", number)}
                  value={op}
                  onChange={(next) => set(i, { op: next })}
                  options={ops.map((o) => ({
                    value: o,
                    label: operatorLabel(o),
                  }))}
                />
              </div>
              <div>
                {type === "boolean" ? (
                  <Choose
                    {...aria}
                    value={String(value)}
                    onChange={(v) => set(i, { value: v === "true" })}
                    options={[
                      { value: "true", label: t("Yes") },
                      { value: "false", label: t("No") },
                    ]}
                  />
                ) : picks ? (
                  <Choose
                    {...aria}
                    placeholder={t("Choose…")}
                    value={value === "" ? "" : String(value)}
                    onChange={(v) =>
                      set(i, { value: type === "number" ? Number(v) : v })
                    }
                    options={[
                      ...known.map((c) => ({
                        value: String(c.value),
                        label: c.label,
                      })),
                      // Saved before it left the list.
                      ...(value === "" || known.some((c) => c.value === value)
                        ? []
                        : [
                            {
                              value: String(value),
                              label: t(":value (no longer available)", {
                                value: valueLabel(event, condition),
                              }),
                            },
                          ]),
                    ]}
                  />
                ) : (
                  <Input
                    {...aria}
                    type={type === "number" ? "number" : "text"}
                    step="any"
                    value={value ?? ""}
                    onChange={(e) =>
                      set(i, {
                        value:
                          type === "number" && e.target.value !== ""
                            ? Number(e.target.value)
                            : e.target.value,
                      })
                    }
                  />
                )}
              </div>
              <Button
                type="button"
                variant="ghost"
                size="icon"
                aria-label={t("Remove condition :number", number)}
                onClick={() =>
                  onChange({
                    conditions: rule.conditions.filter((_, at) => at !== i),
                  })
                }
              >
                <Icon name="x" />
              </Button>
            </div>
            <FieldError id={`sn-condition-${i}`} message={message} />
          </div>
        );
      })}
      <FieldError message={errors.conditions} />
      <div>
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() =>
            onChange({ conditions: [...rule.conditions, start(fields[0])] })
          }
        >
          <Icon name="plus" /> {t("Add condition")}
        </Button>
      </div>
    </div>
  );
}

function Addresses({ value, errors, typed, onType, onChange, onError }) {
  const input = React.useRef(null);
  /** Enter, a comma, a paste of several and leaving the field all add; what isn't an address stays to correct. */
  const add = (text) => {
    const parts = text.split(/[\s,;]+/).filter(Boolean);
    const check = document.createElement("input");
    check.type = "email";
    const good = (part) => {
      check.value = part;
      return check.checkValidity() && /\.[^.@]+$/.test(part);
    };
    const wrong = parts.filter((part) => !good(part));
    const next = [...new Set([...value, ...parts.filter(good)])];
    if (next.length !== value.length) onChange(next);
    onType(wrong.join(", "));
    if (wrong.length)
      onError(
        t("“:address” isn’t a valid email address.", { address: wrong[0] }),
      );
  };
  const message =
    errors.addresses ??
    Object.entries(errors).find(([key]) => key.startsWith("addresses."))?.[1];
  return (
    <Field
      id="sn-addresses"
      label={t("Other email addresses")}
      hint={t("Press Enter after each address.")}
      error={message}
    >
      {(aria) => (
        <>
          {value.length > 0 && (
            <ul className="sn-row">
              {value.map((address, i) => (
                <li key={address}>
                  <Badge
                    variant={
                      errors[`addresses.${i}`] ? "destructive" : "secondary"
                    }
                    className="sn-chip"
                  >
                    <span>{address}</span>
                    <button
                      type="button"
                      aria-label={t("Remove :name", { name: address })}
                      onClick={() => {
                        onChange(value.filter((x) => x !== address));
                        input.current.focus();
                      }}
                    >
                      <Icon name="x" />
                    </button>
                  </Badge>
                </li>
              ))}
            </ul>
          )}
          <Input
            {...aria}
            ref={input}
            type="text"
            inputMode="email"
            autoComplete="off"
            placeholder="team@example.org"
            value={typed}
            onChange={(e) =>
              /[\s,;]/.test(e.target.value.trimStart())
                ? add(e.target.value)
                : onType(e.target.value)
            }
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                e.preventDefault();
                add(typed);
              }
            }}
            onBlur={() => typed.trim() && add(typed)}
          />
        </>
      )}
    </Field>
  );
}

/** One language's texts. Data goes in where the cursor is, and is stored as {tag}. */
function Message({ code, event, message, errors, onChange, onAnswer }) {
  const id = (part) => `sn-${code}-${part}`;
  const error = (part) => errors[`messages.${code}.${part}`];
  const set = (part, text) => {
    onChange(part, text);
    onAnswer(part);
  };
  const insert = (part, tag) => {
    const field = document.getElementById(id(part));
    if (part === "body") {
      // TipTap keeps its editor on the element: the cursor stays where it was.
      field?.editor
        ?.chain()
        .focus()
        .insertContent({ type: "text", text: tag })
        .run();
      return;
    }
    const [from, to] = [field.selectionStart, field.selectionEnd];
    set(part, message[part].slice(0, from) + tag + message[part].slice(to));
    requestAnimationFrame(() => {
      field.focus();
      field.setSelectionRange(from + tag.length, from + tag.length);
    });
  };
  const line = (part, label, hint) => (
    <Field
      id={id(part)}
      label={label}
      required={part !== "preheader"}
      hint={hint}
      error={error(part)}
      action={
        <InsertData
          event={event}
          field={label}
          onInsert={(tag) => insert(part, tag)}
        />
      }
    >
      {(aria) => (
        <Input
          {...aria}
          lang={code}
          value={message[part]}
          onChange={(e) => set(part, e.target.value)}
        />
      )}
    </Field>
  );
  return (
    <div className="sn-stack">
      {line("subject", t("Subject"))}
      {line(
        "preheader",
        t("Preview text"),
        t("Inboxes show it after the subject."),
      )}
      {line("heading", t("Email heading"))}
      <Field
        id={id("body")}
        label={t("Email message")}
        required
        hint={t("Text only: links and images are left out of these emails.")}
        error={error("body")}
        action={
          <InsertData
            event={event}
            field={t("Email message")}
            onInsert={(tag) => insert("body", tag)}
          />
        }
      >
        {() => (
          <div className="sn-message">
            <RichTextEditor
              id={id("body")}
              labelledBy={`${id("body")}-label`}
              images={false}
              invalid={Boolean(error("body"))}
              value={message.body}
              onChange={(html) => set("body", html ?? "")}
            />
          </div>
        )}
      </Field>
    </div>
  );
}

function InsertData({ event, field, onInsert }) {
  const picked = React.useRef(null);
  const fields = Object.keys(event.types);
  if (!fields.length) return null;
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          type="button"
          variant="ghost"
          size="sm"
          aria-label={t("Insert data: :field", { field })}
        >
          <Icon name="plus" /> {t("Insert data")}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent
        align="end"
        className="sn-data"
        // Once the menu is gone, the focus goes to the text instead of back to the button.
        onCloseAutoFocus={(e) => {
          if (!picked.current) return;
          e.preventDefault();
          onInsert(picked.current);
          picked.current = null;
        }}
      >
        {fields.map((f) => (
          <DropdownMenuItem
            key={f}
            onSelect={() => (picked.current = `{${f}}`)}
          >
            <span>{event.labels.fields[f]}</span>
            <code>{`{${f}}`}</code>
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

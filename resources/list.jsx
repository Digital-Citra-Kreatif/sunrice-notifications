import React, {
  FEW,
  Filter,
  Head,
  Icon,
  Link,
  List,
  ReadOnlyNote,
  copyUrl,
  editUrl,
  home,
  adminUrl,
  operatorLabel,
  roleLabel,
  router,
  t,
  ui,
  useFilters,
  useFresh,
  useReadOnly,
  valueLabel,
} from "./panel.jsx";
import History from "./history.jsx";

const {
  Badge,
  Button,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
  PageHeader,
  Popover,
  PopoverContent,
  PopoverTrigger,
  SearchInput,
  SettingsLayout,
  Switch,
  toast,
  useBreadcrumbs,
  useConfirm,
} = ui;

const conditions = (event, rule) =>
  rule.conditions
    .map((c) =>
      [
        event.labels.fields[c.field] ?? c.field,
        operatorLabel(c.op),
        valueLabel(event, c),
      ].join(" "),
    )
    .join(rule.match === "any" ? ` ${t("or")} ` : ` ${t("and")} `);

export default function Index(props) {
  return (
    <SettingsLayout items={props.settingsNav} current="email-notifications">
      {props.view === "history" ? <History {...props} /> : <Rules {...props} />}
    </SettingsLayout>
  );
}

function Rules({ events, rules, versions, can }) {
  useBreadcrumbs([
    { label: t("Settings"), href: adminUrl("settings") },
    { label: t("Email notifications") },
  ]);
  useFresh();
  const [[search, only], keep, clear] = useFilters("search", "event");
  const [confirm, dialog] = useConfirm();
  const readOnly = useReadOnly();
  const canCreate =
    !readOnly && Object.values(events).some((event) => !event.locked);

  const active = {};
  Object.values(rules).forEach((r) => {
    if (r.enabled) active[r.event] = (active[r.event] ?? 0) + 1;
  });
  // By event, and within one in the engine's own order: where only one of several is sent, the list shows which comes first.
  const order = Object.keys(events);
  const all = Object.entries(rules)
    .map(([id, rule]) => {
      const event = events[rule.event];
      return {
        id,
        rule,
        event,
        system: id.startsWith("system:"),
        when: conditions(event, rule),
        to: [
          ...rule.to.map((key) => event.labels.recipients[key] ?? key),
          ...rule.roles.map(roleLabel),
          ...rule.addresses,
        ].join(", "),
      };
    })
    .sort((a, b) => order.indexOf(a.rule.event) - order.indexOf(b.rule.event));
  // Said once per event, at its first active notification.
  const several = new Set(
    order
      .filter((key) => active[key] > 1)
      .map((key) => all.find((r) => r.rule.event === key && r.rule.enabled).id),
  );
  const words = search.toLocaleLowerCase();
  const rows = all.filter(
    (row) =>
      (!only || row.rule.event === only) &&
      [row.rule.name, row.event.label, row.to, row.when].some((text) =>
        text.toLocaleLowerCase().includes(words),
      ),
  );
  const used = order.filter((key) => all.some((row) => row.rule.event === key));

  /** What a colleague changed meanwhile stays as it is: the panel says why, the list shows it, and whoever still wants to asks again. */
  const post = (action, id, data) =>
    router.post(
      home(),
      { action, key: id, version: versions[id], ...data },
      {
        preserveScroll: true,
        // Deleted, or no longer for this person: no page of its own for that.
        onHttpException: ({ status }) => {
          if (status !== 403 && status !== 404) return;
          router.reload();
          toast.error(
            t(
              "This notification was changed or deleted in the meantime, so nothing was saved. The list is up to date now.",
            ),
          );
          return false;
        },
      },
    );
  const remove = (row) =>
    confirm(
      t("Delete “:name”? This can’t be undone.", { name: row.rule.name }),
      () => post("delete", row.id),
      { label: t("Delete"), destructive: true },
    );

  return (
    <>
      <Head title={t("Email notifications")} />
      {dialog}
      <PageHeader
        title={t("Email notifications")}
        description={t(
          "Choose which emails are sent automatically, and who gets them.",
        )}
        menu={
          can.history
            ? [
                {
                  label: t("Delivery history"),
                  icon: <Icon name="history" />,
                  href: `${home()}?view=history`,
                },
              ]
            : []
        }
        primary={
          canCreate && (
            <Button asChild>
              <Link href={`${home()}/create`}>
                <Icon name="plus" /> {t("New notification")}
              </Link>
            </Button>
          )
        }
      />
      {readOnly && <ReadOnlyNote />}
      {(all.length > FEW || search || only) && (
        <div className="sn-row">
          <SearchInput
            value={search}
            onSearch={(search) => keep({ search })}
            aria-label={t("Search")}
            placeholder={t("Search…")}
          />
          {used.length > 1 && (
            <Filter
              label={t("Event")}
              value={only}
              onChange={(event) => keep({ event })}
              options={used.map((key) => ({
                value: key,
                label: events[key].label,
              }))}
            />
          )}
        </div>
      )}
      <List
        rows={rows}
        onClear={search || only ? clear : undefined}
        empty={
          <>
            <span>{t("No email notifications yet.")}</span>
            <span>
              {canCreate
                ? t(
                    "Create one, and it’s sent by itself when its event happens.",
                  )
                : t("There is no event that can send one yet.")}
            </span>
          </>
        }
        columns={[
          {
            key: "name",
            label: t("Name"),
            cell: ({ id, rule, event, system }) => (
              <div className="sn-row">
                {event.locked ? (
                  <span className="sn-strong">{rule.name}</span>
                ) : (
                  <Link href={editUrl(id)} className="sn-strong sn-link">
                    {rule.name}
                  </Link>
                )}
                {system && <Badge variant="secondary">{t("Built-in")}</Badge>}
              </div>
            ),
          },
          {
            key: "event",
            label: t("Event"),
            cell: ({ id, rule, event, when }) => (
              <>
                {event.label}
                {when && (
                  <p className="sn-hint">
                    {t("Only if :conditions", { conditions: when })}
                  </p>
                )}
                {several.has(id) && (
                  <p className="sn-hint">
                    <Popover>
                      <PopoverTrigger className="sn-more">
                        {t(":count active for this event", {
                          count: active[rule.event],
                        })}
                      </PopoverTrigger>
                      <PopoverContent align="start" className="sn-overlap">
                        {event.overlap}
                      </PopoverContent>
                    </Popover>
                  </p>
                )}
              </>
            ),
          },
          { key: "to", label: t("Recipients"), cell: (row) => row.to },
          {
            key: "active",
            label: t("Active"),
            cell: ({ id, rule, event }) =>
              event.locked ? (
                <Badge variant="secondary">{t("Always on")}</Badge>
              ) : (
                <Switch
                  aria-label={t("Send “:name”", { name: rule.name })}
                  checked={rule.enabled}
                  disabled={readOnly}
                  onCheckedChange={(enabled) =>
                    post("switch", id, { enabled })
                  }
                />
              ),
          },
          {
            key: "actions",
            label: t("Actions"),
            actions: true,
            cell: (row) =>
              !row.event.locked && (
                <DropdownMenu>
                  <DropdownMenuTrigger asChild>
                    <Button
                      variant="ghost"
                      size="icon"
                      className="sn-dots"
                      aria-label={t("Actions for :title", {
                        title: row.rule.name,
                      })}
                    >
                      <Icon name="dots" />
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    <DropdownMenuItem asChild>
                      <Link href={editUrl(row.id)}>{t("Edit")}</Link>
                    </DropdownMenuItem>
                    {!readOnly && (
                      <DropdownMenuItem asChild>
                        <Link href={copyUrl(row.id)}>{t("Duplicate")}</Link>
                      </DropdownMenuItem>
                    )}
                    {!row.system && !readOnly && (
                      <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                          variant="destructive"
                          onSelect={() => remove(row)}
                        >
                          {t("Delete")}
                        </DropdownMenuItem>
                      </>
                    )}
                  </DropdownMenuContent>
                </DropdownMenu>
              ),
          },
        ]}
      />
    </>
  );
}

import React, {
  FEW,
  Filter,
  Head,
  List,
  adminUrl,
  home,
  router,
  t,
  ui,
  useReadOnly,
} from "./panel.jsx";

const { Badge, Button, PageHeader, useBreadcrumbs } = ui;

/** Each status: its badge, and what it means where that isn't plain. Never the mailer's own error. */
const STATUSES = {
  pending: ["Waiting", "secondary", "In the queue, about to be sent."],
  sending: ["Sending", "secondary"],
  sent: ["Email sent", "success"],
  skipped: [
    "Not sent",
    "secondary",
    "No longer needed when it was due, for example because the notification was turned off.",
  ],
  failed: [
    "Failed",
    "destructive",
    "The email couldn’t be prepared, so nothing was sent. Try again, or ask your developer if it keeps failing.",
  ],
  uncertain: [
    "Not confirmed",
    "warning",
    "The mail server didn’t confirm it. It may have arrived, so it isn’t sent again automatically.",
  ],
};

const time = (iso) =>
  new Date(iso).toLocaleString(document.documentElement.lang || undefined, {
    dateStyle: "medium",
    timeStyle: "short",
  });

export default function History({ history, can }) {
  useBreadcrumbs([
    { label: t("Settings"), href: adminUrl("settings") },
    {
      label: t("Email notifications"),
      href: can.manage ? home() : undefined,
    },
    { label: t("Delivery history") },
  ]);
  const [only, setOnly] = React.useState("");
  const [status, setStatus] = React.useState("");
  const [busy, setBusy] = React.useState(false);
  const readOnly = useReadOnly();
  const names = Object.fromEntries(history.map((h) => [h.event, h.label]));
  const has = new Set(history.map((h) => h.status));
  const rows = history.filter(
    (h) => (!only || h.event === only) && (!status || h.status === status),
  );
  const retry = (id) =>
    router.post(
      home(),
      { action: "retry", key: id },
      {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
      },
    );
  const columns = [
    {
      key: "event",
      label: t("Email"),
      cell: (h) => <span className="sn-strong">{h.label}</span>,
    },
    {
      key: "time",
      label: t("Time"),
      cell: (h) => (
        <time className="sn-nowrap" dateTime={h.created_at}>
          {time(h.created_at)}
        </time>
      ),
    },
    {
      key: "status",
      label: t("Status"),
      cell: (h) => {
        const [label, variant, about] = STATUSES[h.status] ?? [
          h.status,
          "secondary",
        ];
        return (
          <>
            <Badge variant={variant}>{t(label)}</Badge>
            {about && <p className="sn-hint">{t(about)}</p>}
          </>
        );
      },
    },
  ];
  if (can.retry && !readOnly && (has.has("failed") || has.has("pending")))
    columns.push({
      key: "actions",
      label: t("Actions"),
      actions: true,
      cell: (h) =>
        ["pending", "failed"].includes(h.status) && (
          <Button
            variant="outline"
            size="sm"
            disabled={busy}
            aria-label={t("Send “:name” again", { name: h.label })}
            onClick={() => retry(h.id)}
          >
            {t("Try again")}
          </Button>
        ),
    });

  return (
    <>
      <Head title={t("Delivery history")} />
      <PageHeader
        title={t("Delivery history")}
        description={t("The latest 100 emails, newest first.")}
        back={
          can.manage
            ? { href: home(), label: t("Back to email notifications") }
            : undefined
        }
      />
      {history.length > FEW && (
        <div className="sn-row">
          <Filter
            label={t("Event")}
            value={only}
            onChange={setOnly}
            options={Object.entries(names).map(([value, label]) => ({
              value,
              label,
            }))}
          />
          <Filter
            label={t("Status")}
            value={status}
            onChange={setStatus}
            options={Object.keys(STATUSES)
              .filter((value) => has.has(value))
              .map((value) => ({ value, label: t(STATUSES[value][0]) }))}
          />
        </div>
      )}
      <List
        columns={columns}
        rows={rows}
        total={history.length}
        empty={
          history.length
            ? t("Nothing matches.")
            : t(
                "Nothing sent yet. Emails show up here once an event sends one.",
              )
        }
      />
    </>
  );
}

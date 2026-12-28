const { modules, registerPage } = window.Sunrice;
const React = modules.react;
const { useState, useRef } = React;
const { Button, Input, Switch, PageHeader, RichTextEditor, Badge, toast } =
  modules["@imajiner/admin-sdk/ui"];
const { Head } = modules["@inertiajs/react"];
const Outline = (props) => <Button variant="outline" size="sm" {...props} />;
const Box = ({ title, children }) => (
  <section className="sn-box">
    {title && <h2>{title}</h2>}
    {children}
  </section>
);
const pairs = Object.entries;
const pick = (values, fn) =>
  values.map((v) => (
    <option key={v} value={v}>
      {fn ? fn(v) : v}
    </option>
  ));

function Builder({ events, rules, operators, can, language, roles, history }) {
  const t = (en, id) => (language === "id" ? id : en);
  const title = t("Email notifications", "Notifikasi email");
  const [rule, set] = useState(null),
    [key, select] = useState(null),
    [lang, locale] = useState("en"),
    [preview, show] = useState(null),
    [busy, wait] = useState(false),
    [log, historyMode] = useState(false);
  const target = useRef("body");
  const available = Object.keys(events).filter((k) => !events[k].locked);
  const event = events[rule?.event],
    msg = rule?.messages[lang];
  const update = (patch) => {
    set({ ...rule, ...patch });
    show(null);
  };
  const edit = (id, r) => {
    select(id);
    set(events[r.event].providersOnly ? { ...r, roles: [], addresses: [] } : r);
    locale(r.messages[language] ? language : Object.keys(r.messages)[0]);
    target.current = "body";
    show(null);
  };
  const start = (k) => edit(null, { ...events[k].defaults, enabled: false });
  const change = (field, value) =>
    update({
      messages: { ...rule.messages, [lang]: { ...msg, [field]: value } },
    });
  const insert = (tag) => {
    const field = target.current;
    if (field === "body") {
      const area = document.getElementById("sn-body");
      area?.focus();
      if (area) document.execCommand("insertText", false, tag);
    } else {
      const input = document.getElementById("sn-" + field);
      const i = input.selectionStart;
      change(
        field,
        msg[field].slice(0, i) + tag + msg[field].slice(input.selectionEnd),
      );
      requestAnimationFrame(() => {
        input.focus();
        input.setSelectionRange(i + tag.length, i + tag.length);
      });
    }
  };
  async function send(action, id = key, r = rule) {
    if (busy) return;
    wait(true);
    try {
      const token = decodeURIComponent(
        document.cookie
          .split("; ")
          .find((c) => c.startsWith("XSRF-TOKEN="))
          ?.slice(11) ?? "",
      );
      const response = await fetch(location.pathname, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": token,
        },
        body: JSON.stringify({ action, key: id, rule: r, locale: lang }),
      });
      if (!response.ok) throw new Error();
      if (action === "preview") show(await response.json());
      else if (action === "test")
        toast.success(
          t(
            "Test sent to your email address.",
            "Email uji coba sudah dikirim ke alamat Anda.",
          ),
        );
      else {
        location.reload();
        return;
      }
    } catch {
      toast.error(
        t(
          "Couldn’t complete that action. Check the recipients, fields and tags.",
          "Tindakan belum berhasil. Periksa penerima, isian, dan tag.",
        ),
      );
    }
    wait(false);
  }
  const check = (field, choices) =>
    choices.map((c) => (
      <label key={c} className="sn-check">
        <input
          type="checkbox"
          checked={rule[field].includes(c)}
          onChange={(e) =>
            update({
              [field]: e.target.checked
                ? [...rule[field], c]
                : rule[field].filter((x) => x !== c),
            })
          }
        />
        {c}
      </label>
    ));
  const cancel = t("Cancel", "Batal"),
    active = t("Active", "Aktif"),
    locked = t("Locked", "Terkunci");
  const wrap = (content) => (
    <div className="sn">
      <Head title={title} />
      {content}
    </div>
  );
  if (!rule)
    return wrap(
      <>
        <PageHeader
          title={title}
          description={t(
            "Choose when to send an email and who should receive it.",
            "Tentukan kapan email dikirim dan siapa penerimanya.",
          )}
          actions={
            can.history && (
              <Outline onClick={() => historyMode(!log)}>
                {log ? title : t("Delivery history", "Riwayat pengiriman")}
              </Outline>
            )
          }
          primary={
            available.length > 0 && (
              <Button onClick={() => start(available[0])}>
                {t("New notification", "Buat notifikasi")}
              </Button>
            )
          }
        />
        {log ? (
          <Box title={t("Recent deliveries", "Pengiriman terbaru")}>
            {history.map((h) => (
              <div className="sn-list" key={h.id}>
                <div>
                  {h.event}
                  <small> · {h.created_at}</small>
                </div>
                <Badge>
                  {
                    {
                      skipped: t("Skipped", "Dilewati"),
                      sent: t("Sent", "Terkirim"),
                      pending: t("Pending", "Menunggu"),
                      failed: t("Failed", "Gagal"),
                      sending: t("Sending", "Mengirim"),
                      uncertain: t("Unconfirmed", "Belum terkonfirmasi"),
                    }[h.status]
                  }
                </Badge>
                {can.retry && ["pending", "failed"].includes(h.status) && (
                  <Outline disabled={busy} onClick={() => send("retry", h.id)}>
                    {t("Retry", "Coba lagi")}
                  </Outline>
                )}
              </div>
            ))}
          </Box>
        ) : (
          <Box>
            {!pairs(rules).length &&
              t("No notifications yet.", "Belum ada notifikasi.")}
            {pairs(rules).map(([id, r]) => {
              const frozen = events[r.event].locked,
                system = id.startsWith("system:");
              return (
                <div key={id} className="sn-list">
                  <div className="sn-title">
                    <strong>{r.name}</strong>
                    <small>
                      {events[r.event].label} ·{" "}
                      {system ? t("System", "Sistem") : t("Custom", "Kustom")}
                    </small>
                  </div>
                  {frozen ? (
                    <Badge>{locked}</Badge>
                  ) : (
                    <>
                      <Switch
                        aria-label={active}
                        checked={r.enabled}
                        disabled={busy}
                        onCheckedChange={(enabled) =>
                          send("save", id, { ...r, enabled })
                        }
                      />
                      <Outline onClick={() => edit(id, r)}>
                        {t("Edit", "Edit")}
                      </Outline>
                      <Outline
                        onClick={() =>
                          edit(null, {
                            ...r,
                            name: r.name + t(" (copy)", " (salinan)"),
                            enabled: false,
                          })
                        }
                      >
                        {t("Duplicate", "Duplikat")}
                      </Outline>
                      {!system && (
                        <Outline
                          disabled={busy}
                          onClick={() =>
                            confirm(
                              t(
                                "Delete this notification?",
                                "Hapus notifikasi ini?",
                              ),
                            ) && send("delete", id)
                          }
                        >
                          {t("Delete", "Hapus")}
                        </Outline>
                      )}
                    </>
                  )}
                </div>
              );
            })}
          </Box>
        )}
      </>,
    );
  const fields = Object.keys(event.types);
  const clause = (field) => ({
    field,
    op: "=",
    value: { boolean: true, number: 0, text: "" }[event.types[field]],
  });
  const changeRule = (i, patch) =>
    update({
      conditions: rule.conditions.map((v, j) =>
        i === j ? { ...v, ...patch } : v,
      ),
    });
  return wrap(
    <>
      <PageHeader
        title={
          key
            ? t("Edit notification", "Edit notifikasi")
            : t("New notification", "Buat notifikasi")
        }
        actions={
          <>
            <Outline onClick={() => set(null)}>{cancel}</Outline>
            <Outline disabled={busy} onClick={() => send("preview")}>
              {t("Preview", "Pratinjau")}
            </Outline>
            {can.test && (
              <Outline disabled={busy} onClick={() => send("test")}>
                {t("Send me a test", "Kirim uji coba")}
              </Outline>
            )}
          </>
        }
        primary={
          <Button disabled={busy} onClick={() => send("save")}>
            {t("Save notification", "Simpan notifikasi")}
          </Button>
        }
      />
      {preview && (
        <Box>
          <div className="sn-row">
            <strong className="sn-title">{preview.title}</strong>
            <Outline onClick={() => show(null)}>{t("Close", "Tutup")}</Outline>
          </div>
          <iframe sandbox="" title="Preview" srcDoc={preview.body} />
        </Box>
      )}
      <div className="sn-grid">
        <div className="sn-stack">
          <Box>
            <div className="sn-row">
              <h2 className="sn-title">{t("Email content", "Isi email")}</h2>
              {Object.keys(rule.messages).map((l) => (
                <Button
                  size="sm"
                  key={l}
                  variant={lang === l ? "secondary" : "ghost"}
                  onClick={() => {
                    locale(l);
                    show(null);
                  }}
                >
                  {{ en: "English", id: "Bahasa Indonesia" }[l] ?? l}
                </Button>
              ))}
            </div>
            {pairs({
              subject: t("Subject", "Subjek"),
              preheader: t(
                "Inbox preview text",
                "Teks pratinjau di kotak masuk",
              ),
              heading: t("Heading", "Judul"),
            }).map(([field, label]) => (
              <label key={field}>
                {label}
                <Input
                  id={"sn-" + field}
                  value={msg[field]}
                  onFocus={() => (target.current = field)}
                  onChange={(e) => change(field, e.target.value)}
                />
              </label>
            ))}
            <div className="sn-stack">
              <div>
                <label id="sn-label">{t("Message", "Pesan")}</label>
                <small>
                  {t(
                    "Place the cursor in a field, then choose a tag.",
                    "Letakkan kursor di kolom yang diinginkan, lalu pilih tag.",
                  )}
                </small>
              </div>
              <div className="sn-row sn-tags">
                {fields.map((f) => (
                  <Outline
                    key={f}
                    title={String(event.sample[f])}
                    onMouseDown={(e) => e.preventDefault()}
                    onClick={() => insert("{" + f + "}")}
                  >
                    {"{" + f + "}"}
                  </Outline>
                ))}
              </div>
              <div onFocusCapture={() => (target.current = "body")}>
                <RichTextEditor
                  id="sn-body"
                  labelledBy="sn-label"
                  images={false}
                  key={lang + rule.event}
                  value={msg.body}
                  onChange={(v) => change("body", v ?? "")}
                />
              </div>
              <small>
                {t(
                  "Links and images are removed for safety.",
                  "Demi keamanan, tautan dan gambar akan dihapus.",
                )}
              </small>
            </div>
          </Box>
        </div>
        <div className="sn-stack">
          <Box>
            <div className="sn-row">
              <h2 className="sn-title">{t("Delivery", "Pengiriman")}</h2>
              {active}
              <Switch
                aria-label={active}
                checked={rule.enabled}
                onCheckedChange={(enabled) => update({ enabled })}
              />
            </div>
            <label>
              {t("Event", "Pemicu")}
              <select
                disabled={!!key}
                value={rule.event}
                onChange={(e) => start(e.target.value)}
              >
                {pick(available, (k) => events[k].label)}
              </select>
            </label>
            <label>
              {t("Internal name", "Nama internal")}
              <Input
                value={rule.name}
                onChange={(e) => update({ name: e.target.value })}
              />
            </label>
            <label>{t("Recipients", "Penerima")}</label>
            {check("to", event.recipients)}
            {can.route && !event.providersOnly && (
              <>
                {roles.length > 0 && (
                  <>
                    <label>{t("Roles", "Peran")}</label>
                    {check("roles", roles)}
                  </>
                )}
                <label>
                  {t("Other email addresses", "Alamat email lain")}
                  <Input
                    placeholder="team@example.org"
                    value={rule.addresses.join(",")}
                    onChange={(e) =>
                      update({
                        addresses: e.target.value
                          ? e.target.value.split(",")
                          : [],
                      })
                    }
                  />
                  <small>
                    {t(
                      "Separate addresses with commas.",
                      "Pisahkan alamat dengan koma.",
                    )}
                  </small>
                </label>
              </>
            )}
            {event.attachments.length > 0 && (
              <>
                <label>{t("Attachments", "Lampiran")}</label>
                {check("files", event.attachments)}
              </>
            )}
          </Box>
          {fields.length > 0 && (
            <Box title={t("Conditions", "Kondisi")}>
              {rule.conditions.length > 0 ? (
                <select
                  aria-label="Match"
                  value={rule.match}
                  onChange={(e) => update({ match: e.target.value })}
                >
                  <option value="all">
                    {t(
                      "Match all conditions (AND)",
                      "Semua kondisi terpenuhi (DAN)",
                    )}
                  </option>
                  <option value="any">
                    {t(
                      "Match any condition (OR)",
                      "Salah satu kondisi terpenuhi (ATAU)",
                    )}
                  </option>
                </select>
              ) : (
                <small>
                  {t(
                    "Send every time this event occurs.",
                    "Kirim setiap kali pemicu ini terjadi.",
                  )}
                </small>
              )}
              {rule.conditions.map(({ field, op, value }, i) => {
                const type = event.types[field];
                return (
                  <div className="sn-row sn-clause" key={i}>
                    <select
                      aria-label="Field"
                      value={field}
                      onChange={(e) => changeRule(i, clause(e.target.value))}
                    >
                      {pick(fields)}
                    </select>
                    <select
                      aria-label="Operator"
                      value={op}
                      onChange={(e) => changeRule(i, { op: e.target.value })}
                    >
                      {pick(operators[type], (o) =>
                        o === "contains" ? t("contains", "memuat") : o,
                      )}
                    </select>
                    {type === "boolean" ? (
                      <select
                        aria-label="Value"
                        value={String(value)}
                        onChange={(e) =>
                          changeRule(i, { value: e.target.value === "true" })
                        }
                      >
                        <option value="true">{t("Yes", "Ya")}</option>
                        <option value="false">{t("No", "Tidak")}</option>
                      </select>
                    ) : (
                      <Input
                        aria-label="Value"
                        type={type}
                        value={value}
                        onChange={(e) =>
                          changeRule(i, {
                            value:
                              type === "number"
                                ? Number(e.target.value)
                                : e.target.value,
                          })
                        }
                      />
                    )}
                    <Outline
                      aria-label={t("Remove", "Hapus")}
                      onClick={() =>
                        update({
                          conditions: rule.conditions.filter((_, j) => i !== j),
                        })
                      }
                    >
                      ×
                    </Outline>
                  </div>
                );
              })}
              <Outline
                onClick={() =>
                  update({
                    conditions: [...rule.conditions, clause(fields[0])],
                  })
                }
              >
                {t("Add condition", "Tambah kondisi")}
              </Outline>
            </Box>
          )}
        </div>
      </div>
    </>,
  );
}
registerPage("Notifications/Builder", Builder);
